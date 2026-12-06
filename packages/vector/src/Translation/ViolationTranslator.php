<?php

declare(strict_types=1);

namespace Kinetis\Vector\Translation;

use Kinetis\I18n\Exception\TranslationException;
use Kinetis\I18n\Locale;
use Kinetis\I18n\Translator;
use Kinetis\Validation\Exception\ValidationException;
use Kinetis\Validation\Violation;

/**
 * Puts the violations Vector and its add-ons raise into one locale: the
 * key a message was built from (ViolationCatalogues::keyOf()) is looked
 * up in kinetis/i18n's `validation` domain, where the packages' own
 * catalogues and the project's overrides are, and formatted with the
 * violation's parameters. The code, path and parameters never change;
 * a message no registered key renders, the application's own, is kept.
 * Holds nothing a request sets.
 */
final readonly class ViolationTranslator
{
    public const string DOMAIN = 'validation';

    public function __construct(
        private Translator $translator,
        private ViolationCatalogues $catalogues,
    ) {}

    public function exception(ValidationException $exception, Locale $locale): ValidationException
    {
        $translated = array_map(fn (Violation $violation): Violation => $this->violation($violation, $locale), $exception->violations);

        return $translated === $exception->violations ? $exception : ValidationException::fromViolations($translated);
    }

    public function violation(Violation $violation, Locale $locale): Violation
    {
        $key = $this->catalogues->keyOf($violation);

        if ($key === null) {
            return $violation;
        }

        try {
            $message = $this->translator->translateOrNull($key, $violation->parameters, $locale, self::DOMAIN);
        } catch (TranslationException) {
            return $violation; // parameters the pattern cannot take: the English sentence still answers
        }

        return $message === null || $message === $violation->message ? $violation : new Violation($violation->path, $violation->code, $message, $violation->parameters);
    }
}
