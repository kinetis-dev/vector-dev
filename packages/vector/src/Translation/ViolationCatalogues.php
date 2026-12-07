<?php

declare(strict_types=1);

namespace Kinetis\Vector\Translation;

use Kinetis\Container\AppScope;
use Kinetis\Validation\Violation;

/**
 * The violation messages Vector and its add-ons raise, by kinetis/i18n
 * key: each key's wire code and English ICU pattern. A violation keeps
 * the code its clients switch on (`required`, `invalid_choice`), which
 * many messages share, so the key a message was built from is found
 * again from its code and its English rendering; see
 * ViolationTranslator. Each package registers its own map from its
 * bootstrap, in any order; the registry is rebuilt, never changed.
 */
final readonly class ViolationCatalogues
{
    /** @param array<string, array{string, string}> $messages key => [code, English pattern] */
    public function __construct(private array $messages = []) {}

    /**
     * Adds a package's messages to the registry bound on `$app`.
     *
     * @param array<string, array{string, string}> $messages key => [code, English pattern]
     */
    public static function register(AppScope $app, array $messages): void
    {
        $bound = $app->has(self::class) ? $app->get(self::class) : null;
        $app->instance(self::class, new self([...$bound instanceof self ? $bound->messages : [], ...$messages]));
    }

    /**
     * The violation for one message: the key's code, its English pattern
     * formatted with `$parameters`, and those parameters, which a
     * translation formats again in the reader's language.
     *
     * @param array<string, array{string, string}> $messages key => [code, English pattern]
     * @param list<string|int> $path
     * @param array<string, scalar|list<scalar>|null> $parameters
     */
    public static function violation(array $messages, array $path, string $key, array $parameters = []): Violation
    {
        [$code, $pattern] = $messages[$key] ?? throw new \LogicException("No violation message is keyed \"{$key}\".");

        return new Violation($path, $code, self::english($pattern, $parameters), $parameters);
    }

    /**
     * The key `$violation` was built from, when its message is the
     * English rendering of one registered under its code.
     */
    public function keyOf(Violation $violation): ?string
    {
        foreach ($this->messages as $key => [$code, $pattern]) {
            if ($code === $violation->code && self::english($pattern, $violation->parameters) === $violation->message) {
                return $key;
            }
        }

        return null;
    }

    /** @return array<string, array{string, string}> key => [code, English pattern] */
    public function all(): array
    {
        return $this->messages;
    }

    /**
     * An English pattern formatted with the arguments kinetis/i18n would
     * pass: a list joined with ", ", true, false and null spelled out.
     *
     * @param array<string, scalar|list<scalar>|null> $parameters
     */
    public static function english(string $pattern, array $parameters): string
    {
        $arguments = array_map(static fn (mixed $value): mixed => match (true) {
            is_array($value) => implode(', ', array_map(self::scalar(...), $value)),
            is_bool($value), $value === null => self::scalar($value),
            default => $value,
        }, $parameters);
        $formatted = \MessageFormatter::formatMessage('en', $pattern, $arguments);

        return $formatted === false ? $pattern : $formatted;
    }

    private static function scalar(mixed $value): string
    {
        return match (true) {
            $value === true => 'true',
            $value === false => 'false',
            is_scalar($value) => (string) $value,
            default => 'null',
        };
    }
}
