<?php

declare(strict_types=1);

namespace Kinetis\Vector\Http;

use Kinetis\Container\RequestScope;
use Kinetis\Http\Attributes\Delete;
use Kinetis\Http\Attributes\Middleware;
use Kinetis\Http\Attributes\Post;
use Kinetis\Http\Attributes\RoutePrefix;
use Kinetis\Http\CurrentUserInterface;
use Kinetis\Vector\Auth\ImpersonatedUserInterface;
use Kinetis\Vector\Auth\ImpersonationInterface;
use Kinetis\Vector\Exception\ForbiddenOperationException;
use Kinetis\Vector\Exception\RecordNotFoundException;
use Kinetis\Vector\Store\AuditStore;

/**
 * Acting as another admin. Vector decides who may (the application's
 * ImpersonationInterface), records the start and the stop in the audit
 * (`vector-impersonation`, the impersonated user as the record) before
 * the credential changes, so no impersonation goes unrecorded, and
 * hands the credential change back to the client; the application
 * performs it.
 */
#[RoutePrefix('/vector')]
#[Middleware('@vector')]
final readonly class ImpersonationController
{
    public const string AUDIT_RESOURCE = 'vector-impersonation';

    public function __construct(
        private RequestScope $scope,
        private CurrentUserInterface $user,
        private AuditStore $audit,
    ) {}

    /** @return array<string, mixed> */
    #[Post('/impersonate/{userId}')]
    public function start(string $userId): array
    {
        $service = $this->service();

        if ($this->user instanceof ImpersonatedUserInterface && $this->user->impersonatorId() !== null) {
            throw new ForbiddenOperationException('Stop the current impersonation first.');
        }

        if (!$service->canImpersonate($this->user)) {
            throw new ForbiddenOperationException('This account may not impersonate.');
        }

        if ((string) $this->user->id() === $userId) {
            throw new ForbiddenOperationException('You are already yourself.');
        }

        $target = $service->describe($userId) ?? throw RecordNotFoundException::of('users', $userId);
        $this->audit->record(self::AUDIT_RESOURCE, [$userId], 'impersonate:start', [], (string) $this->user->id(), null);
        $result = $service->start($this->user, $userId);

        return [...$result, 'target' => $target, 'impersonator' => $this->user->id()];
    }

    /** @return array<string, mixed> */
    #[Delete('/impersonate')]
    public function stop(): array
    {
        $impersonator = $this->user instanceof ImpersonatedUserInterface ? $this->user->impersonatorId() : null;

        if ($impersonator === null) {
            throw new ForbiddenOperationException('Nobody is being impersonated.');
        }

        $service = $this->service();
        $this->audit->record(self::AUDIT_RESOURCE, [(string) $this->user->id()], 'impersonate:stop', [], (string) $impersonator, null);

        return $service->stop($this->user);
    }

    private function service(): ImpersonationInterface
    {
        if (!$this->scope->has(ImpersonationInterface::class)) {
            throw new ForbiddenOperationException('This application does not support impersonation.');
        }

        $service = $this->scope->get(ImpersonationInterface::class);

        return $service instanceof ImpersonationInterface ? $service : throw new \LogicException('ImpersonationInterface did not resolve.');
    }
}
