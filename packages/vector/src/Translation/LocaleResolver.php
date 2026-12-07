<?php

declare(strict_types=1);

namespace Kinetis\Vector\Translation;

use Kinetis\I18n\Exception\InvalidLocaleException;
use Kinetis\I18n\Locale;
use Kinetis\I18n\LocaleNegotiator;
use Kinetis\Vector\Registry\VectorRegistry;
use Kinetis\Vector\Store\PreferenceStore;
use Kinetis\Vector\Store\SettingsStore;

/**
 * The language one request is answered in, first of: the language the
 * user chose in the app bar, while the administrator has it switched on;
 * the browser's `Accept-Language` choice among the languages switched on
 * (kinetis/i18n's negotiation); the administrator's default, English
 * unless changed. Work outside a request (an MCP tool, a job) has no
 * browser, so the user's choice or the default answers. Holds no state:
 * the user and the header are arguments.
 */
final readonly class LocaleResolver
{
    public function __construct(
        private VectorRegistry $registry,
        private SettingsStore $settings,
        private PreferenceStore $preferences,
    ) {}

    /**
     * @param string $acceptLanguage the request's Accept-Language header, empty outside a request
     * @return array{locale: string, locales: list<array{code: string, name: string, dir: 'ltr'|'rtl'}>}
     */
    public function resolve(?string $userId, string $acceptLanguage = ''): array
    {
        [$available, $default] = $this->available();
        $chosen = null;

        if ($userId !== null) {
            $preference = $this->preferences->all($userId)['locale'] ?? null;
            $index = is_string($preference) ? Locales::match($preference, $available) : null;
            $chosen = $index === null ? null : $available[$index];
        }

        return ['locale' => $chosen ?? self::negotiate($acceptLanguage, $available, $default), 'locales' => array_map(Locales::describe(...), $available)];
    }

    /** @return list<array{code: string, name: string, dir: 'ltr'|'rtl'}> the languages on offer, described */
    public function offered(): array
    {
        return array_map(Locales::describe(...), $this->available()[0]);
    }

    /** @return non-empty-list<string> the languages on offer: the ones the administrator switched on */
    public function languages(): array
    {
        return $this->available()[0];
    }

    /** @return array{non-empty-list<string>, string} the enabled languages, and the default among them */
    private function available(): array
    {
        $shipped = array_keys(Locales::SHIPPED);
        $settings = isset($this->registry->settings()['languages']) ? $this->settings->values($this->registry->settingsGroup('languages')) : null;
        $enabled = $settings === null ? $shipped : array_values(array_filter($shipped, static fn (string $tag): bool => ($settings[$tag] ?? true) !== false));
        $preferred = is_string($settings['default'] ?? null) ? $settings['default'] : 'en';

        if ($enabled === []) {
            return [[$preferred], $preferred]; // nothing ticked: the default alone
        }

        // a default switched off gives way to the first language still on
        return [$enabled, in_array($preferred, $enabled, true) ? $preferred : $enabled[0]];
    }

    /**
     * The browser's choice among the enabled languages, kinetis/i18n's
     * negotiation with the administrator's default as its answer when the
     * header names none of them.
     *
     * @param non-empty-list<string> $available
     */
    private static function negotiate(string $acceptLanguage, array $available, string $default): string
    {
        if (trim($acceptLanguage) === '') {
            return $default;
        }

        try {
            $locales = array_map(static fn (string $tag): Locale => new Locale($tag), $available);
            $negotiator = new LocaleNegotiator(new Locale($default), $locales);
        } catch (InvalidLocaleException) {
            return $default; // a language tag kinetis/i18n cannot read takes no part in negotiation
        }

        $chosen = $negotiator->negotiate($acceptLanguage)->tag;
        $index = Locales::match($chosen, $available);

        return $index === null ? $default : $available[$index];
    }
}
