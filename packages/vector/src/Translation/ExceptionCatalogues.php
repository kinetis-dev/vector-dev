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
 * registry is rebuilt, never changed, and the order of registration
 * never decides which pattern reads a message.
 */
final readonly class ExceptionCatalogues
{
    /**
     * @param array<string, array<string, string>> $patterns domain => key => English pattern
     * @param array<string, array<string, array<string, list<string>>>> $choices domain => key => argument => the only values it takes
     */
    public function __construct(
        private array $patterns = [],
        private array $choices = [],
    ) {}

    /**
     * @param array<string, string> $patterns key => English pattern, in `$domain`
     * @param array<string, array<string, list<string>>> $choices key => argument => the only values
     *     the package ever gives it, so the pattern reads no other sentence
     */
    public static function register(AppScope $app, string $domain, array $patterns, array $choices = []): void
    {
        $bound = $app->has(self::class) ? $app->get(self::class) : null;
        $all = $bound instanceof self ? $bound->patterns : [];
        $allChoices = $bound instanceof self ? $bound->choices : [];
        $all[$domain] = [...$all[$domain] ?? [], ...$patterns];
        $allChoices[$domain] = [...$allChoices[$domain] ?? [], ...$choices];
        $app->instance(self::class, new self($all, $allChoices));
    }

    /**
     * The message in `$locale`, or null when no registered pattern reads
     * it, no catalogue translates it, or the most specific patterns that
     * read it (the most literal text) are more than one. A shorter
     * pattern whose arguments would swallow a longer one's words never
     * wins over it, whichever package registered first.
     *
     * An argument that is itself a refusal a pattern reads (the reason
     * after "not configured: ") is translated the same way first, one
     * level deep: its own arguments are kept as they are. An argument no
     * pattern reads is kept.
     */
    public function translate(string $message, Locale $locale, Translator $translator): ?string
    {
        $best = $this->best($message);

        if ($best === null) {
            return null;
        }

        [$domain, $key, $arguments] = $best;

        foreach ($arguments as $name => $value) {
            $nested = $this->best($value);

            if ($nested !== null) {
                $arguments[$name] = self::format($translator, $nested, $locale) ?? $value;
            }
        }

        return self::format($translator, [$domain, $key, $arguments], $locale);
    }

    /** @return array<string, array<string, string>> domain => key => English pattern */
    public function all(): array
    {
        return $this->patterns;
    }

    /** @return array<string, list<string>> argument => the only values it takes, for `$domain`'s `$key` */
    public function choices(string $domain, string $key): array
    {
        return $this->choices[$domain][$key] ?? [];
    }

    /**
     * The arguments `$message` gives `$pattern`'s `{name}` placeholders,
     * or null when it is not that pattern's English. A pattern with any
     * other ICU syntax (a plural, a select, a quoted brace) reads nothing.
     * An argument named in `$choices` reads only one of its values.
     *
     * @param array<string, list<string>> $choices
     * @return array<string, string>|null
     */
    public static function read(string $pattern, string $message, array $choices = []): ?array
    {
        $parts = self::parts($pattern);

        if ($parts === null) {
            return null;
        }

        $regex = '';
        $seen = [];

        foreach ($parts as $i => $part) {
            if ($i % 2 === 1) {
                $values = isset($choices[$part]) ? implode('|', array_map(static fn (string $value): string => preg_quote($value, '/'), $choices[$part])) : '.+?';
                $regex .= isset($seen[$part]) ? "(?P={$part})" : "(?P<{$part}>{$values})";
                $seen[$part] = true;
            } else {
                $regex .= preg_quote($part, '/');
            }
        }

        if (preg_match("/^{$regex}$/su", $message, $match) !== 1) {
            return null;
        }

        return array_filter($match, static fn (int|string $name): bool => is_string($name), ARRAY_FILTER_USE_KEY);
    }

    /**
     * The domain, key and arguments of the most specific pattern that
     * reads `$message`, or null when none reads it or the most specific
     * are more than one.
     *
     * @return array{string, string, array<string, string>}|null
     */
    private function best(string $message): ?array
    {
        $best = null;
        $bestScore = -1;
        $tied = false;

        foreach ($this->patterns as $domain => $patterns) {
            foreach ($patterns as $key => $pattern) {
                $arguments = self::read($pattern, $message, $this->choices[$domain][$key] ?? []);

                if ($arguments === null) {
                    continue;
                }

                $score = self::literalLength($pattern);

                if ($score > $bestScore) {
                    [$best, $bestScore, $tied] = [[$domain, $key, $arguments], $score, false];
                } elseif ($score === $bestScore) {
                    $tied = true;
                }
            }
        }

        return $tied ? null : $best;
    }

    /** @param array{string, string, array<string, string>} $found the domain, key and arguments best() read */
    private static function format(Translator $translator, array $found, Locale $locale): ?string
    {
        try {
            return $translator->translateOrNull($found[1], $found[2], $locale, $found[0]);
        } catch (TranslationException) {
            return null;
        }
    }

    /**
     * The pattern's literal text and argument names, alternating (text at
     * even offsets, unescaped), or null when it has other ICU syntax.
     *
     * @return list<string>|null
     */
    private static function parts(string $pattern): ?array
    {
        $parts = preg_split('/\{([A-Za-z0-9_]+)\}/', $pattern, -1, PREG_SPLIT_DELIM_CAPTURE);

        if ($parts === false) {
            return null;
        }

        foreach ($parts as $i => $part) {
            if ($i % 2 === 0) {
                if (str_contains($part, '{') || str_contains($part, '}')) {
                    return null;
                }

                $parts[$i] = str_replace("''", "'", $part);
            }
        }

        return $parts;
    }

    /** How much of the pattern is literal text: the more, the more specific. */
    private static function literalLength(string $pattern): int
    {
        $length = 0;

        foreach (self::parts($pattern) ?? [] as $i => $part) {
            if ($i % 2 === 0) {
                $length += mb_strlen($part);
            }
        }

        return $length;
    }
}
