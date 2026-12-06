<?php

declare(strict_types=1);

namespace Kinetis\Vector\Translation;

use Kinetis\Container\AppScope;
use Kinetis\I18n\Exception\TranslationException;
use Kinetis\I18n\Locale;
use Kinetis\I18n\Translator;

/**
 * The refusals Vector and its add-ons word themselves, by kinetis/i18n
 * domain and key: the English ICU pattern of each, whose `{name}`
 * arguments a message is read back into, so the same refusal is worded
 * again in another language from what the English one said. A message
 * no pattern reads (the application's own, a policy's reason) is kept.
 * Each package registers its own from its bootstrap, in any order; the
 * registry is rebuilt, never changed.
 */
final readonly class ExceptionCatalogues
{
    /** @param array<string, array<string, string>> $patterns domain => key => English pattern */
    public function __construct(private array $patterns = []) {}

    /** @param array<string, string> $patterns key => English pattern, in `$domain` */
    public static function register(AppScope $app, string $domain, array $patterns): void
    {
        $bound = $app->has(self::class) ? $app->get(self::class) : null;
        $all = $bound instanceof self ? $bound->patterns : [];
        $all[$domain] = [...$all[$domain] ?? [], ...$patterns];
        $app->instance(self::class, new self($all));
    }

    /** The message in `$locale`, or null when no registered pattern reads it or no catalogue translates it. */
    public function translate(string $message, Locale $locale, Translator $translator): ?string
    {
        foreach ($this->patterns as $domain => $patterns) {
            foreach ($patterns as $key => $pattern) {
                $arguments = self::read($pattern, $message);

                if ($arguments === null) {
                    continue;
                }

                try {
                    return $translator->translateOrNull($key, $arguments, $locale, $domain);
                } catch (TranslationException) {
                    return null;
                }
            }
        }

        return null;
    }

    /** @return array<string, array<string, string>> domain => key => English pattern */
    public function all(): array
    {
        return $this->patterns;
    }

    /**
     * The arguments `$message` gives `$pattern`'s `{name}` placeholders,
     * or null when it is not that pattern's English. A pattern with any
     * other ICU syntax (a plural, a select, a quoted brace) reads nothing.
     *
     * @return array<string, string>|null
     */
    public static function read(string $pattern, string $message): ?array
    {
        $parts = preg_split('/\{([A-Za-z0-9_]+)\}/', $pattern, -1, PREG_SPLIT_DELIM_CAPTURE);

        if ($parts === false) {
            return null;
        }

        $regex = '';
        $seen = [];

        foreach ($parts as $i => $part) {
            if ($i % 2 === 1) {
                $regex .= isset($seen[$part]) ? "(?P={$part})" : "(?P<{$part}>.+?)";
                $seen[$part] = true;
            } elseif (str_contains($part, '{') || str_contains($part, '}')) {
                return null;
            } else {
                $regex .= preg_quote(str_replace("''", "'", $part), '/');
            }
        }

        if (preg_match("/^{$regex}$/su", $message, $match) !== 1) {
            return null;
        }

        return array_filter($match, static fn (int|string $name): bool => is_string($name), ARRAY_FILTER_USE_KEY);
    }
}
