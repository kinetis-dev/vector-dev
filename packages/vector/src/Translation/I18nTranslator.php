<?php

declare(strict_types=1);

namespace Kinetis\Vector\Translation;

use Kinetis\I18n\Exception\InvalidLocaleException;
use Kinetis\I18n\Exception\TranslationException;
use Kinetis\I18n\Locale;
use Kinetis\I18n\Translator;

/**
 * What Vector binds as TranslatorInterface: the deprecated interface
 * answered from kinetis/i18n's catalogues, the `vector` domain, so code
 * that still injects it reads the same messages Labels shows. The
 * deprecated VECTOR_TRANSLATIONS_DIR, when set, is asked first, as it
 * overrode every other message before.
 *
 * @deprecated since kinetis/vector 1.2: inject Kinetis\I18n\Translator,
 *     or Kinetis\I18n\CurrentLocale in a request, and translate in the
 *     `vector` domain. Kept until 2.0 with TranslatorInterface.
 */
final readonly class I18nTranslator implements TranslatorInterface
{
    public function __construct(
        private Translator $translator,
        public ?TranslatorInterface $legacy = null,
    ) {}

    #[\Override]
    public function translate(string $key, string $locale, array $parameters = []): ?string
    {
        $legacy = $this->legacy?->translate($key, $locale, $parameters);

        if ($legacy !== null) {
            return $legacy;
        }

        try {
            return $this->translator->translateOrNull($key, $parameters, new Locale($locale), Labels::DOMAIN);
        } catch (InvalidLocaleException | TranslationException) {
            return null;
        }
    }
}
