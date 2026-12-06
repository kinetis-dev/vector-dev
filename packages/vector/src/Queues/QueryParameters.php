<?php

declare(strict_types=1);

namespace Kinetis\Vector\Queues;

use Kinetis\Validation\Violation;
use Kinetis\Vector\Translation\VectorViolations;

/**
 * The query parameters the queue dashboard's filters share (the known
 * names, the single-valued strings, `queue` and `class`) each read into
 * a value or a Violation appended to the caller's list, in the order the
 * caller reads them.
 *
 * @internal for FailedJobFilter and Metrics\MetricsQuery
 */
final readonly class QueryParameters
{
    private function __construct() {}

    /** The refusals Vector words itself, by the key of their message in VectorViolations. */
    private const array REFUSALS = [
        'is not a metrics parameter; the parameters are ' => 'vector_unknown_parameter.metrics',
        'is not a filter; the filters are ' => 'vector_unknown_parameter.filter',
    ];

    /**
     * Appends an `unknown_parameter` violation for every key of $params not in $known.
     *
     * @param array<array-key, mixed> $params
     * @param list<string> $known
     * @param string $refusal the message, which the known names and a full stop end
     * @param list<Violation> $violations
     */
    public static function rejectUnknown(array $params, array $known, string $refusal, array &$violations): void
    {
        foreach (array_keys($params) as $key) {
            if (!in_array($key, $known, true)) {
                $message = self::REFUSALS[$refusal] ?? null;
                $violations[] = $message === null
                    ? new Violation([(string) $key], 'unknown_parameter', $refusal . implode(', ', $known) . '.')
                    : VectorViolations::of([(string) $key], $message, ['known' => $known]);
            }
        }
    }

    /**
     * $params[$key] as a string, or null when it is absent or empty, or not a single value.
     *
     * @param array<array-key, mixed> $params
     * @param list<Violation> $violations
     */
    public static function string(array $params, string $key, array &$violations): ?string
    {
        $value = $params[$key] ?? null;

        if ($value === null || $value === '') {
            return null;
        }

        if (!is_string($value)) {
            $violations[] = VectorViolations::of([$key], 'vector_type_mismatch.single_value');

            return null;
        }

        return $value;
    }

    /**
     * `queue`, when it names a watched queue.
     *
     * @param array<array-key, mixed> $params
     * @param list<Violation> $violations
     */
    public static function queue(array $params, QueueNames $queues, array &$violations): ?string
    {
        $queue = self::string($params, 'queue', $violations);

        if ($queue !== null && !$queues->has($queue)) {
            $violations[] = VectorViolations::of(['queue'], 'vector_invalid_choice.not_queue_dashboard_watches', ['choices' => $queues->names]);

            return null;
        }

        return $queue;
    }

    /**
     * `class`, without its leading backslash, when it is a fully-qualified class name.
     *
     * @param array<array-key, mixed> $params
     * @param list<Violation> $violations
     */
    public static function className(array $params, array &$violations): ?string
    {
        $class = self::string($params, 'class', $violations);

        if ($class === null) {
            return null;
        }

        $class = ltrim($class, '\\');

        if (strlen($class) > 255 || preg_match(FailedJobFilter::CLASS_NAME, $class) !== 1) {
            $violations[] = VectorViolations::of(['class'], 'vector_invalid_format.fully_qualified_class_name');

            return null;
        }

        return $class;
    }
}
