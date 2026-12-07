<?php

declare(strict_types=1);

namespace Kinetis\Vector\Audit;

use DateTimeImmutable;
use DateTimeZone;
use Kinetis\Validation\Exception\ValidationException;
use Kinetis\Validation\Violation;
use Kinetis\Vector\Translation\VectorViolations;

/**
 * What one page of the audit browser asks for, read from a query string
 * or a tool's arguments, all optional:
 *
 * - `resource`: one or more resource slugs (or audit source names),
 *   comma-separated or a list;
 * - `event`: one or more events, such as `update` or `action:publish`;
 * - `actor`: the id of the user who made the change;
 * - `impersonated`: true for only the rows written while someone
 *   impersonated the actor;
 * - `origin`: the channel, such as `assistant`;
 * - `from`, `to`: a date (`YYYY-MM-DD`, a whole UTC day) or an ISO 8601
 *   date and time, both ends included;
 * - `record`: one record's id, with exactly one `resource`;
 * - `cursor`: the `nextCursor` of the page before.
 *
 * Anything malformed is a ValidationException naming the parameter.
 */
final readonly class AuditFilter
{
    private const string TOKEN = '/^[A-Za-z0-9][A-Za-z0-9:_.-]{0,119}$/D';

    /**
     * @param list<string> $resources
     * @param list<string> $events
     * @param string|null $from the earliest created_at, as stored
     * @param string|null $before the first created_at past the range, as stored
     */
    public function __construct(
        public array $resources = [],
        public array $events = [],
        public ?string $actor = null,
        public bool $impersonated = false,
        public ?string $origin = null,
        public ?string $from = null,
        public ?string $before = null,
        public ?string $record = null,
        public ?int $cursor = null,
    ) {}

    /** @param array<array-key, mixed> $params */
    public static function fromArray(array $params): self
    {
        $violations = [];
        $read = static function (string $name, \Closure $parse) use ($params, &$violations): mixed {
            $value = $params[$name] ?? null;

            if ($value === null || $value === '' || $value === []) {
                return null;
            }

            try {
                return $parse($value);
            } catch (\InvalidArgumentException $e) {
                $violations[] = new Violation([$name], 'invalid', $e->getMessage());

                return null;
            }
        };

        $resources = $read('resource', self::tokens(...)) ?? [];
        $record = $read('record', self::text(...));

        if ($record !== null && count($resources) !== 1) {
            $violations[] = VectorViolations::of(['record'], 'vector_requires_one_resource.record_needs_exactly_one');
        }

        $from = $read('from', static fn (mixed $v): string => self::instant($v, false));
        $before = $read('to', static fn (mixed $v): string => self::instant($v, true));

        $filter = new self(
            $resources,
            $read('event', self::tokens(...)) ?? [],
            $read('actor', self::text(...)),
            $read('impersonated', self::flag(...)) ?? false,
            $read('origin', self::text(...)),
            $from,
            $before,
            $record,
            $read('cursor', self::cursor(...)),
        );

        if ($violations !== []) {
            throw ValidationException::fromViolations($violations);
        }

        return $filter;
    }

    /** This filter, going on after the entry $cursor names. */
    public function after(?int $cursor): self
    {
        return new self($this->resources, $this->events, $this->actor, $this->impersonated, $this->origin, $this->from, $this->before, $this->record, $cursor);
    }

    /** @return list<string> */
    private static function tokens(mixed $value): array
    {
        $list = is_string($value) ? explode(',', $value) : $value;

        if (!is_array($list) || count($list) > 50) {
            throw new \InvalidArgumentException('must be a name or a list of at most 50 names.');
        }

        $names = [];

        foreach ($list as $name) {
            $name = is_string($name) ? trim($name) : null;

            if ($name === null || preg_match(self::TOKEN, $name) !== 1) {
                throw new \InvalidArgumentException('must be a name or a list of at most 50 names.');
            }

            $names[] = $name;
        }

        return array_values(array_unique($names));
    }

    private static function text(mixed $value): string
    {
        if (is_int($value)) {
            return (string) $value;
        }

        if (!is_string($value) || strlen($value) > 191 || trim($value) === '') {
            throw new \InvalidArgumentException('must be an identifier of at most 191 characters.');
        }

        return trim($value);
    }

    private static function flag(mixed $value): bool
    {
        return match ($value) {
            true, '1', 'true' => true,
            false, '0', 'false' => false,
            default => throw new \InvalidArgumentException('must be true or false.'),
        };
    }

    private static function cursor(mixed $value): int
    {
        if (is_int($value) && $value > 0) {
            return $value;
        }

        if (is_string($value) && preg_match('/^[1-9]\d{0,17}$/D', $value) === 1) {
            return (int) $value;
        }

        throw new \InvalidArgumentException('must be the nextCursor of a page.');
    }

    /**
     * $value as a stored created_at: a date's first instant, or for the
     * end of a range ($end) the first instant past it, a date's next day
     * or a moment's next microsecond; both in UTC.
     */
    private static function instant(mixed $value, bool $end): string
    {
        $utc = new DateTimeZone('UTC');
        $at = null;

        if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value) === 1) {
            $at = DateTimeImmutable::createFromFormat('!Y-m-d', $value, $utc);
            $at = $at !== false && $at->format('Y-m-d') === $value ? $at : null;
            $at = $end ? $at?->modify('+1 day') : $at;
        } elseif (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2}(\.\d{1,6})?)?(Z|[+-]\d{2}:\d{2})$/D', $value) === 1) {
            try {
                $at = new DateTimeImmutable($value)->setTimezone($utc);
                $at = $end ? $at->modify('+1 microsecond') : $at;
            } catch (\Exception) {
                $at = null;
            }
        }

        if (!$at instanceof DateTimeImmutable) {
            throw new \InvalidArgumentException('must be a date (YYYY-MM-DD) or an ISO 8601 date and time with its offset.');
        }

        return $at->format('Y-m-d H:i:s.u');
    }
}
