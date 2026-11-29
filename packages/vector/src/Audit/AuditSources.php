<?php

declare(strict_types=1);

namespace Kinetis\Vector\Audit;

use Kinetis\Container\AppScope;

/**
 * The audit names that belong to no resource, each with the gate class
 * that decides who sees its rows. Immutable: a package bootstrap adds its
 * own with register(), which binds a copy holding it beside whatever an
 * earlier bootstrap registered, so the order packages boot in does not
 * matter. Request-neutral: names and class names only.
 */
final readonly class AuditSources
{
    /** @param array<string, class-string<AuditSourceInterface>> $sources name => gate class */
    public function __construct(private array $sources = []) {}

    /**
     * Binds on $app the sources already bound with $name added, its rows
     * shown to whoever $class lets see them.
     *
     * @param class-string<AuditSourceInterface> $class
     */
    public static function register(AppScope $app, string $name, string $class): void
    {
        $bound = $app->has(self::class) ? $app->get(self::class) : null;
        $sources = $bound instanceof self ? $bound->sources : [];
        $app->instance(self::class, new self([...$sources, $name => $class]));
    }

    /** @return array<string, class-string<AuditSourceInterface>> name => gate class */
    public function all(): array
    {
        return $this->sources;
    }
}
