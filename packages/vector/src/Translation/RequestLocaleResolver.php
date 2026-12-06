<?php

declare(strict_types=1);

namespace Kinetis\Vector\Translation;

use Kinetis\Container\RequestScope;
use Kinetis\Http\CurrentUserInterface;
use Kinetis\I18n\Exception\InvalidLocaleException;
use Kinetis\I18n\Locale;
use Kinetis\I18n\LocaleResolverInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Vector's choice of locale for a request to its routes, as kinetis/i18n
 * asks it: the user's stored preference, then `Accept-Language`, then the
 * administrator's default, among the languages switched on
 * (LocaleResolver). VectorLocaleMiddleware binds it on the request scope
 * of each of Vector's routes, so the application's own routes keep their
 * own resolver. The user is read from the request scope when asked,
 * after authentication ran; nothing is kept between requests.
 */
final readonly class RequestLocaleResolver implements LocaleResolverInterface
{
    public function __construct(
        private RequestScope $scope,
        private LocaleResolver $locales,
    ) {}

    #[\Override]
    public function resolve(ServerRequestInterface $request): ?Locale
    {
        $user = $this->scope->isRegistered(CurrentUserInterface::class) ? $this->scope->get(CurrentUserInterface::class) : null;
        $userId = $user instanceof CurrentUserInterface ? (string) $user->id() : null;

        try {
            return new Locale($this->locales->resolve($userId, $request->getHeaderLine('Accept-Language'))['locale']);
        } catch (InvalidLocaleException) {
            return null; // a configured tag kinetis/i18n cannot read: its own negotiation answers
        }
    }
}
