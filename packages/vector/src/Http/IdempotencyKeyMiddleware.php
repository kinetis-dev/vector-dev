<?php

declare(strict_types=1);

namespace Kinetis\Vector\Http;

use Kinetis\Container\RequestScope;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Route middleware on the requests a retry must not repeat: creating a
 * record, running an action, a batch operation and starting an import.
 * With VECTOR_IDEMPOTENCY on, the framework's IdempotencyMiddleware runs
 * the request ({@see Idempotency}); off, the request goes straight to the
 * controller. It runs inside the `vector` group, after the application's
 * authentication registered the user each key belongs to.
 */
final readonly class IdempotencyKeyMiddleware implements MiddlewareInterface
{
    public function __construct(
        private Idempotency $idempotency,
        private RequestScope $scope,
    ) {}

    #[\Override]
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $middleware = $this->idempotency->middleware($this->scope);

        return $middleware === null ? $handler->handle($request) : $middleware->process($request, $handler);
    }
}
