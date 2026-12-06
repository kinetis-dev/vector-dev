<?php

declare(strict_types=1);

namespace Kinetis\Vector\Translation;

/**
 * Turns a label the descriptor holds into the viewer's language. Every
 * label a resource, field, action, widget, dashboard or settings group
 * declares is looked up as a key (its English text, or a key such as
 * `shop.products`) and shown as it is when there is no translation.
 * The application binds its own implementation to use its framework's
 * translator; Vector binds I18nTranslator otherwise.
 *
 * @deprecated since kinetis/vector 1.2: labels and messages come from
 *     kinetis/i18n's catalogues, the `vector` domain. Inject
 *     Kinetis\I18n\Translator, or Kinetis\I18n\CurrentLocale in a
 *     request, instead. An implementation the application binds is still
 *     asked first for every label until 2.0.
 */
interface TranslatorInterface
{
    /**
     * The message for `$key` in `$locale` (a language tag such as `de` or
     * `pt-BR`), with `{name}` placeholders replaced, or null when there is none.
     *
     * @param array<string, scalar> $parameters
     */
    public function translate(string $key, string $locale, array $parameters = []): ?string;
}
