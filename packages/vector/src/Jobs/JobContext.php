<?php

declare(strict_types=1);

namespace Kinetis\Vector\Jobs;

use Kinetis\Authorization\Exception\AuthorizationException;
use Kinetis\Container\RequestScope;
use Kinetis\Http\CurrentUserInterface;
use Kinetis\Validation\Exception\ValidationException;
use Kinetis\Vector\Auth\ActorContext;
use Kinetis\Vector\Auth\ActorScope;
use Kinetis\Vector\Auth\ActorResolverInterface;
use Kinetis\Vector\Auth\VectorAccessInterface;
use Kinetis\Vector\Exception\VectorException;
use Kinetis\Vector\Store\JobStore;
use Kinetis\Vector\Store\NotificationStore;
use Psr\Log\LoggerInterface;

/**
 * What every Vector job does first: rebuild the actor on the job's own
 * request scope so the same services the controllers use (policies,
 * the writer, the reader) answer for that admin, and mark the job row
 * running. The worker gives each job a fresh scope, so registering the
 * identity here leaks into nothing else.
 */
final readonly class JobContext
{
    /** What the row says about a failure whose own message is not the admin's to read. */
    public const string UNEXPECTED = 'The job failed unexpectedly; the server log has the details.';

    public function __construct(
        private RequestScope $scope,
        private ActorResolverInterface $actors,
        private VectorAccessInterface $access,
        public JobStore $jobs,
        public NotificationStore $notifications,
        private LoggerInterface $log,
        private ActorScope $scopes,
    ) {}

    /**
     * @param string|null $impersonatorId who was impersonating the actor when the job was started: the worker's log and audit rows name them, as the request's did
     * @throws JobFailedException when the actor no longer exists or lost admin access
     */
    public function actAs(string $actorId, ?string $impersonatorId = null): CurrentUserInterface
    {
        $user = $this->actors->resolve($actorId);

        if ($user === null || !$this->access->canAccessVector($user)) {
            throw new JobFailedException("Actor {$actorId} cannot run this job: unknown, or no longer admitted to the admin.");
        }

        $this->scope->instance(CurrentUserInterface::class, $user);
        $this->scope->instance(ActorContext::class, new ActorContext($user, $impersonatorId));

        return $user;
    }

    /** A service built on the job's scope after actAs() registered the identity. */
    public function get(string $class): object
    {
        $service = $this->scope->get($class);

        return is_object($service) ? $service : throw new \LogicException("{$class} did not resolve to an object.");
    }

    /**
     * Runs $body on a request scope of its own, created as the worker
     * creates the job's, with the job's actor registered on it as actAs()
     * registered it here, and disposes of it after: what each chunk of a
     * queued action runs in (RunActionJob), so nothing a request-scoped
     * service remembered during one chunk (a cache, the settings it read,
     * how a resource looked to the admin) is what the next one sees.
     * $body is given the JobContext of that scope. ActorScope creates and
     * disposes of it: when the body failed, that failure is rethrown and a
     * disposal failure is only logged; when it did not, a disposal failure
     * is the outcome.
     *
     * @template T
     * @param \Closure(JobContext): T $body
     * @return T
     */
    public function inFreshScope(\Closure $body): mixed
    {
        $actor = $this->scope->get(ActorContext::class);

        if (!$actor instanceof ActorContext) {
            throw new \LogicException('inFreshScope() runs after actAs() registered the job\'s actor.');
        }

        return $this->scopes->run($actor, static function (RequestScope $scope) use ($body): mixed {
            $context = $scope->get(self::class);

            if (!$context instanceof self) {
                throw new \LogicException('JobContext did not resolve.');
            }

            return $body($context);
        });
    }

    /**
     * Runs a job body against its row: running → done, or failed with the
     * message, and a notification either way; a finished row stays done
     * when its notification fails, which only the log records. A row
     * that is not queued (a redelivery of a job that already ran, or was
     * already marked failed) is left alone: every Vector job runs at
     * most once. The title (what the notification calls the job) and
     * everything the body resolves, the resource and the action included,
     * are resolved after the row is claimed, so a job whose resource or
     * action is gone by the time it runs ends failed with the reason
     * rather than queued forever. A failure to record a failure is
     * logged; the job's own failure is what is rethrown.
     *
     * @param \Closure(): string $title
     */
    public function run(int $jobId, string $actorId, \Closure $title, \Closure $body): void
    {
        if (!$this->jobs->start($jobId)) {
            return;
        }

        $name = "Job {$jobId}";

        try {
            $name = $title();
            $user = $this->actAs($actorId, $this->jobs->find($jobId)['impersonatorId'] ?? null);
            /** @var array{result: array<string, mixed>, processed?: int, file?: string|null, fileName?: string|null, fileType?: string|null, notice?: string} $outcome */
            $outcome = $body($user);
            $this->jobs->finish($jobId, $outcome['result'], $outcome['processed'] ?? null, $outcome['file'] ?? null, $outcome['fileName'] ?? null, $outcome['fileType'] ?? null);
        } catch (\Throwable $e) {
            $failure = self::reportable($e);

            try {
                $this->jobs->fail($jobId, $failure);
            } catch (\Throwable $recording) {
                $this->log->error("Vector job {$jobId} failed, and its row could not be marked failed: " . $recording->getMessage(), ['exception' => $recording, 'failure' => $e]);
            }

            try {
                $this->notifications->notify($actorId, "{$name} failed", $failure, "/jobs/{$jobId}", 'error');
            } catch (\Throwable $notifying) {
                $this->log->error("Vector job {$jobId} failed, and its notification failed: " . $notifying->getMessage(), ['exception' => $notifying, 'failure' => $e]);
            }

            throw $e;
        }

        // the row is done: a notification that cannot be sent does not undo it
        try {
            $this->notifications->notify($actorId, $name, $outcome['notice'] ?? null, "/jobs/{$jobId}", 'success');
        } catch (\Throwable $e) {
            $this->log->error("Vector job {$jobId} finished, but its notification failed: " . $e->getMessage(), ['exception' => $e]);
        }
    }

    /**
     * What the job row and the notification say about a failure: a
     * message Vector or the framework wrote for the admin, verbatim; any
     * other exception (a driver's, a library's) carries connection
     * details and SQL the admin should not read, so those go to the log
     * and the row gets a generic line.
     */
    private function reportable(\Throwable $e): string
    {
        if ($e instanceof VectorException || $e instanceof ValidationException || $e instanceof AuthorizationException || $e instanceof \LengthException) {
            return $e->getMessage();
        }

        $this->log->error('A Vector job failed: ' . $e->getMessage(), ['exception' => $e]);

        return self::UNEXPECTED;
    }
}
