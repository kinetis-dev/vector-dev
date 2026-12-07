<?php

declare(strict_types=1);

namespace Kinetis\Vector\Translation;

use Kinetis\Container\RequestScope;
use Kinetis\Http\CurrentUserInterface;
use Kinetis\I18n\Exception\InvalidLocaleException;
use Kinetis\I18n\Locale;
use Kinetis\I18n\LocaleNegotiator;
use Kinetis\I18n\LocaleResolverInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Vector's choice of locale for a request to its routes, as kinetis/i18n
 * asks it: the user's stored preference, then `Accept-Language`, then the
 * administrator's default, among the languages switched on
 * (LocaleResolver). VectorLocaleMiddleware binds it on the request scope
 * of each of Vector's routes, so the application's own routes keep their
 * own resolver.
 *
 * The answer is a lazy Locale: the settings and the user's preference
 * are read the first time something reads the locale (a translated
 * label, message or refusal), so a request that shows no text, a list
 * page, costs no statement for it. The user is read from the request
 * scope then, after authentication ran; nothing is kept between requests.
 */
final readonly class RequestLocaleResolver implements LocaleResolverInterface
{
    public function __construct(
        private RequestScope $scope,
        private LocaleResolver $locales,
        private LocaleNegotiator $negotiator,
    ) {}

    #[\Override]
    public function resolve(ServerRequestInterface $request): Locale
    {
        $choose = fn (): string => $this->choose($request);

        return (new \ReflectionClass(Locale::class))->newLazyGhost(static function (Locale $locale) use ($choose): void {
            $locale->__construct($choose());
        });
    }

    /** The tag the request is answered in. */
    private function choose(ServerRequestInterface $request): string
    {
        $user = $this->scope->isRegistered(CurrentUserInterface::class) ? $this->scope->get(CurrentUserInterface::class) : null;
        $userId = $user instanceof CurrentUserInterface ? (string) $user->id() : null;
        $tag = $this->locales->resolve($userId, $request->getHeaderLine('Accept-Language'))['locale'];

        try {
            return (new Locale($tag))->tag;
        } catch (InvalidLocaleException) {
            // a configured tag kinetis/i18n cannot read: its own negotiation answers
            return $this->negotiator->negotiate($request->getHeaderLine('Accept-Language'))->tag;
        }
    }
}
