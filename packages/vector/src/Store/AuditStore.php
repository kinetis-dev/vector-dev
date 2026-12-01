<?php

declare(strict_types=1);

namespace Kinetis\Vector\Store;

use DateTimeImmutable;
use DateTimeZone;
use Kinetis\Vector\Audit\AuditFilter;
use Kinetis\Vector\Database\JsonDepth;
use Kinetis\Vector\Database\VectorDatabase;
use Kinetis\QueryBuilder\Query;

/**
 * `vector_audit`: the field-level audit trail of each record. The writer records
 * what changed, `{field: {from, to}}` on an update, every value on a
 * create (each value as the record serialized it, a JSON object a
 * stdClass when read back), and who did it, impersonator included, and
 * the channel it came through (ActorContext::$origin), null for the
 * admin's own hand.
 *
 * The changes nest as deep as a JSON column of Vector's connection
 * stores (VectorDatabase::jsonDepth()), which is JsonDepth::AUDIT_LEVELS
 * more than a field's own value: a write refuses a value deeper than
 * JsonDepth::forField() before it gets here. A value a record already
 * held deeper than that (stored before Vector refused it, and now an
 * update's `from`) is recorded as TOO_DEEP instead, so the write it
 * audits, already saved, is still recorded.
 *
 * @phpstan-type AuditRow array{id: int, resource: string, recordId: string, event: string, actorId: string, impersonatorId: string|null, origin: string|null, changes: array<string, mixed>, createdAt: string}
 */
final readonly class AuditStore
{
    /** What a recorded value nested deeper than Vector's connection stores is recorded as instead. */
    public const array TOO_DEEP = ['truncated' => 'too_deep'];

    public function __construct(private VectorDatabase $db) {}

    /** Whether a recorded value, read back as trail() reads it, is TOO_DEEP in place of the value. */
    public static function truncated(mixed $value): bool
    {
        return ($value instanceof \stdClass ? get_object_vars($value) : $value) === self::TOO_DEEP;
    }

    /**
     * @param list<string> $recordIds
     * @param array<string, mixed> $changes
     */
    public function record(string $resource, array $recordIds, string $event, array $changes, string $actorId, ?string $impersonatorId, ?string $origin = null): void
    {
        $rows = [];
        $now = JobStore::now();
        $encoded = $this->encode($event, $changes);

        foreach ($recordIds as $id) {
            $rows[] = [
                'resource' => $resource,
                'record_id' => $id,
                'actor_id' => $actorId,
                'impersonator_id' => $impersonatorId,
                'event' => $event,
                'changes' => $encoded,
                'created_at' => $now,
                'origin' => $origin,
            ];
        }

        if ($rows !== []) {
            $this->query()->table('vector_audit')->insert($rows);
        }
    }

    /**
     * $changes as JSON text no deeper than Vector's connection stores,
     * each value too deep for it TOO_DEEP: within the entry's object on a
     * create, within an update's `{from, to}` otherwise.
     *
     * @param array<string, mixed> $changes
     */
    private function encode(string $event, array $changes): string
    {
        $depth = $this->db->jsonDepth();

        try {
            return json_encode($changes, JSON_THROW_ON_ERROR, $depth);
        } catch (\JsonException $e) {
            if ($e->getCode() !== JSON_ERROR_DEPTH) {
                throw $e;
            }
        }

        $fits = static fn (mixed $value, int $wrapping): mixed => JsonDepth::levels($value) + $wrapping > $depth ? self::TOO_DEEP : $value;

        foreach ($changes as $name => $change) {
            $changes[$name] = $event !== 'create' && is_array($change)
                ? array_map(static fn (mixed $value): mixed => $fits($value, JsonDepth::AUDIT_LEVELS), $change)
                : $fits($change, 1);
        }

        return json_encode($changes, JSON_THROW_ON_ERROR, $depth);
    }

    /**
     * A record's latest $limit entries, newest first, and whether older
     * ones exist, which the audit page pages through.
     *
     * @return array{entries: list<AuditRow>, hasMore: bool}
     */
    public function trail(string $resource, string $recordId, int $limit = 100): array
    {
        $rows = $this->query()->table('vector_audit')
            ->where('resource', '=', $resource)
            ->where('record_id', '=', $recordId)
            ->orderBy('id', 'DESC')
            ->limit($limit + 1)
            ->get();

        return ['entries' => array_map($this->entry(...), array_slice($rows, 0, $limit)), 'hasMore' => count($rows) > $limit];
    }

    /**
     * Up to $limit entries of the $resources named, newest first, that
     * $filter matches: the audit browser's read, one statement on the
     * `(resource, event, id)` or `created_at` index. $resources is what
     * the viewer may see; the filter's own resource list is the caller's
     * to intersect with it, and an empty list reads nothing.
     *
     * @param list<string> $resources
     * @return list<AuditRow>
     */
    public function browse(array $resources, AuditFilter $filter, int $limit): array
    {
        if ($resources === []) {
            return [];
        }

        $query = $this->query()->table('vector_audit')->whereIn('resource', $resources);

        if ($filter->events !== []) {
            $query->whereIn('event', $filter->events);
        }

        foreach (['record_id' => $filter->record, 'actor_id' => $filter->actor, 'origin' => $filter->origin] as $column => $value) {
            if ($value !== null) {
                $query->where($column, '=', $value);
            }
        }

        if ($filter->impersonated) {
            $query->where('impersonator_id', '!=', null);
        }

        if ($filter->from !== null) {
            $query->where('created_at', '>=', $filter->from);
        }

        if ($filter->before !== null) {
            $query->where('created_at', '<', $filter->before);
        }

        if ($filter->cursor !== null) {
            $query->where('id', '<', $filter->cursor);
        }

        return array_map($this->entry(...), $query->orderBy('id', 'DESC')->limit($limit)->get());
    }

    /**
     * Deletes up to $batch of the oldest entries recorded before $before
     * (a stored created_at), in two short statements, and answers how
     * many went: `vector:audit:prune` calls it until fewer than $batch
     * go, so no statement holds its locks for long. Entries recorded at
     * the same moment go lowest id first, the order they were written in.
     */
    public function pruneBatch(string $before, int $batch): int
    {
        $ids = array_map(
            static fn (array $row): int => (int) $row['id'],
            $this->query()->table('vector_audit')->select('id')->where('created_at', '<', $before)->orderBy('created_at', 'ASC')->orderBy('id', 'ASC')->limit($batch)->get(),
        );

        return $ids === [] ? 0 : $this->query()->table('vector_audit')->whereIn('id', $ids)->delete();
    }

    /** @return AuditRow|null one entry of one record's trail */
    public function find(string $resource, string $recordId, int $entryId): ?array
    {
        $row = $this->query()->table('vector_audit')
            ->where('id', '=', $entryId)
            ->where('resource', '=', $resource)
            ->where('record_id', '=', $recordId)
            ->first();

        return is_array($row) ? $this->entry($row) : null;
    }

    /**
     * One row as an entry. The changes are read with every JSON object a
     * stdClass, so a value recorded as `{}` or `{"a": {}}` reads back as
     * the object it was, and a list as a list; only the entry's own
     * shape is arrays: field => value on a create, field => `{from, to}`
     * otherwise. The column holds at most the connection's JSON depth,
     * and json_decode() at a depth reads one level fewer, so the read
     * allows one more, and whatever the column holds reads back.
     *
     * @param array<string, mixed> $row
     * @return AuditRow
     */
    private function entry(array $row): array
    {
        $tree = json_decode((string) $row['changes'], false, $this->db->jsonDepth() + 1, JSON_THROW_ON_ERROR);
        $changes = [];

        foreach ($tree instanceof \stdClass ? get_object_vars($tree) : [] as $name => $change) {
            $changes[(string) $name] = $row['event'] !== 'create' && $change instanceof \stdClass ? get_object_vars($change) : $change;
        }

        return [
            'id' => (int) $row['id'],
            'resource' => (string) $row['resource'],
            'recordId' => (string) $row['record_id'],
            'event' => (string) $row['event'],
            'actorId' => (string) $row['actor_id'],
            'impersonatorId' => $row['impersonator_id'] === null ? null : (string) $row['impersonator_id'],
            // absent where the column has not been added yet
            'origin' => $row['origin'] === null ? null : (string) $row['origin'],
            'changes' => $changes,
            'createdAt' => (new DateTimeImmutable((string) $row['created_at'], new DateTimeZone('UTC')))->format('Y-m-d\TH:i:s.v\Z'),
        ];
    }

    private function query(): Query
    {
        return $this->db->query();
    }
}
