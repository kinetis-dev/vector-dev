<?php

declare(strict_types=1);

namespace Kinetis\Vector\Translation;

use Kinetis\Container\RequestScope;
use Kinetis\Http\Attributes\AsMiddlewareGroup;
use Kinetis\I18n\CurrentLocale;
use Kinetis\I18n\LocaleResolverInterface;
use Kinetis\I18n\Middleware\LocaleMiddleware;
use Kinetis\Validation\Exception\ValidationException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * kinetis/i18n's LocaleMiddleware on Vector's routes, as a member of the
 * `vector` and `vector-shell` groups: after the application's
 * authentication (which joins at a higher priority) and before Vector's
 * access check. It binds Vector's RequestLocaleResolver on this request's
 * scope, so the request's CurrentLocale is the user's preference, else
 * the browser's choice, else the administrator's default, and lets
 * LocaleMiddleware translate the framework's validation messages. The
 * violations Vector and its add-ons raise keep their codes, which many
 * messages share, so they are translated here by the key they were built
 * from (ViolationTranslator). Everything it sets lives on this request's
 * scope.
 */
#[AsMiddlewareGroup('vector', priority: 1)]
#[AsMiddlewareGroup('vector-shell', priority: 1)]
final readonly class VectorLocaleMiddleware implements MiddlewareInterface
{
    public function __construct(
        private RequestScope $scope,
        private LocaleMiddleware $locale,
        private RequestLocaleResolver $resolver,
        private ViolationTranslator $violations,
    ) {}

    #[\Override]
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $this->scope->instance(LocaleResolverInterface::class, $this->resolver);

        try {
            return $this->locale->process($request, $handler);
        } catch (ValidationException $e) {
            $current = $this->scope->get(CurrentLocale::class);

            throw $current instanceof CurrentLocale ? $this->violations->exception($e, $current->locale) : $e;
        }
    }
}
