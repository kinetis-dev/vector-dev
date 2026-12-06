<?php

declare(strict_types=1);

namespace Kinetis\Vector\Translation;

use Kinetis\Container\RequestScope;
use Kinetis\Http\Attributes\AsMiddlewareGroup;
use Kinetis\I18n\CurrentLocale;
use Kinetis\I18n\LocaleResolverInterface;
use Kinetis\I18n\Middleware\LocaleMiddleware;
use Kinetis\I18n\Translator;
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
 * from (ViolationTranslator), and a refusal they word themselves is
 * thrown again in the request's language (ExceptionCatalogues).
 * Everything it sets lives on this request's scope.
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
        private ExceptionCatalogues $exceptions,
        private Translator $translator,
    ) {}

    #[\Override]
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $this->scope->instance(LocaleResolverInterface::class, $this->resolver);

        try {
            return $this->locale->process($request, $handler);
        } catch (ValidationException $e) {
            $current = $this->current();

            throw $current === null ? $e : $this->violations->exception($e, $current->locale);
        } catch (TranslatableExceptionInterface $e) {
            $current = $this->current();
            $message = $current === null ? null : $this->exceptions->translate($e->getMessage(), $current->locale, $this->translator);

            throw $message === null || $message === $e->getMessage() ? $e : $e->withMessage($message);
        }
    }

    private function current(): ?CurrentLocale
    {
        $current = $this->scope->get(CurrentLocale::class);

        return $current instanceof CurrentLocale ? $current : null;
    }
}
