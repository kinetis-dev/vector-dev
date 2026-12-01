<?php

declare(strict_types=1);

namespace Kinetis\Vector\Jobs;

use Kinetis\Queue\Job;
use Kinetis\Vector\Actions\ActionResponse;
use Kinetis\Vector\Actions\ActionRunner;
use Kinetis\Vector\Query\ResourceService;
use Kinetis\Vector\Registry\ResourceDescriptor;
use Kinetis\Vector\Registry\VectorRegistry;

/**
 * A queued action: the selection is resolved to ids inside the job and
 * handled in chunks, each chunk its own ActionRequest and flush, with
 * progress written after every chunk. Each chunk, and finish(), runs on a
 * request scope of its own (JobContext::inFreshScope()), the resource read
 * anew as the admin sees it: no request-scoped cache a chunk filled
 * carries over into the next. A job runs at most once (JobContext::run()):
 * a redelivered message finds the row no longer `queued` and does
 * nothing, and a job whose worker died is reaped, never re-run. Each
 * chunk's ActionRequest carries the job's id, so a chunk's writes can be
 * keyed by it and the record; after the last, the action's finish() runs
 * once, and a `download` it answers is the job's file.
 */
final readonly class RunActionJob implements Job
{
    /**
     * @param array<string, mixed> $selection `{ids: [...]}` or `{all: {filter, q}}`
     * @param string $fields the dialog's raw values as a JSON object's text, so `{}` stays an object
     */
    public function __construct(
        public int $jobId,
        public string $resource,
        public string $action,
        public array $selection,
        public string $fields,
        public string $actorId,
    ) {}

    public function handle(JobContext $context, VectorRegistry $registry): void
    {
        $title = function () use ($registry): string {
            $descriptor = $registry->resource($this->resource);
            $compiled = $this->compiled($descriptor);

            return "{$compiled['label']} on {$descriptor->label()}";
        };

        $context->run($this->jobId, $this->actorId, $title, function () use ($context, $registry): array {
            $descriptor = $registry->resource($this->resource);
            $compiled = $this->compiled($descriptor);
            [$runner, $visible] = self::resolved($context, $descriptor);

            $ids = $runner->resolveSelection($visible, $this->selection, $compiled['standalone']);

            if ($ids === [] && !$compiled['standalone']) {
                throw new JobFailedException('The selection matches no records any more.');
            }

            $context->jobs->progress($this->jobId, 0, count($ids));
            $processed = 0;
            $affected = 0;
            $last = null;

            foreach ($compiled['standalone'] ? [[]] : array_chunk($ids, $compiled['chunkSize']) as $chunk) {
                $response = $context->inFreshScope(function (JobContext $fresh) use ($descriptor, $chunk): ActionResponse {
                    [$runner, $visible] = self::resolved($fresh, $descriptor);

                    return $runner->runNow($visible, $this->action, $chunk, $this->dialog(), $this->jobId);
                });

                if ($response->type === 'danger') {
                    throw new JobFailedException($response->message ?? 'The action declined.');
                }

                $processed += count($chunk);
                $affected += $response->affected;
                $last = $response->message;
                $context->jobs->progress($this->jobId, $processed);
            }

            $finished = $context->inFreshScope(function (JobContext $fresh) use ($descriptor): ?ActionResponse {
                [$runner, $visible] = self::resolved($fresh, $descriptor);

                return $runner->finish($visible, $this->action, $this->dialog(), $this->jobId);
            });

            if ($finished?->type === 'danger') {
                throw new JobFailedException($finished->message ?? 'The action declined.');
            }

            $last = $finished->message ?? $last;
            $result = ['affected' => $affected, 'message' => $last];

            if ($finished?->type === 'download' && $finished->contents !== null) {
                $name = $finished->filename ?? 'download';

                return ['result' => $result + ['fileName' => $name], 'processed' => $processed, 'file' => $finished->contents, 'fileName' => $name, 'fileType' => $finished->contentType, 'notice' => $last];
            }

            return ['result' => $result, 'processed' => $processed, 'notice' => $last];
        });
    }

    /**
     * The action as compiled on $descriptor.
     *
     * @return array<string, mixed>
     */
    private function compiled(ResourceDescriptor $descriptor): array
    {
        return $descriptor->action($this->action) ?? throw new JobFailedException("Unknown action {$this->action}.");
    }

    /**
     * The action runner of $context's scope, and $descriptor as the admin
     * who started the job sees it there.
     *
     * @return array{ActionRunner, ResourceDescriptor}
     */
    private static function resolved(JobContext $context, ResourceDescriptor $descriptor): array
    {
        $runner = $context->get(ActionRunner::class);

        if (!$runner instanceof ActionRunner) {
            throw new \LogicException('ActionRunner did not resolve.');
        }

        $service = $context->get(ResourceService::class);

        if (!$service instanceof ResourceService) {
            throw new \LogicException('ResourceService did not resolve.');
        }

        return [$runner, $service->visible($descriptor)];
    }

    /**
     * The dialog's raw values with every JSON object a stdClass, for
     * FieldInput to keep where an input keeps objects.
     *
     * @return array<array-key, mixed>
     */
    private function dialog(): array
    {
        try {
            $fields = json_decode($this->fields, false, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new JobFailedException("The action's dialog values are not a JSON object.");
        }

        return $fields instanceof \stdClass ? get_object_vars($fields) : throw new JobFailedException("The action's dialog values are not a JSON object.");
    }
}
