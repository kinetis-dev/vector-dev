<?php

declare(strict_types=1);

namespace Kinetis\Vector\Store;

use DateTimeImmutable;
use DateTimeZone;
use Kinetis\Persistence\Contract\SqlTransaction;
use Kinetis\Persistence\Exception\QueryException;
use Kinetis\Persistence\TransactionGuard;
use Kinetis\Vector\Database\VectorDatabase;
use Kinetis\Vector\Exception\ConflictException;
use Kinetis\QueryBuilder\Query;

/**
 * `vector_views`: saved list configurations (filters, search, sort,
 * columns, grouping, page size) per resource. A view is personal to
 * its owner or shared with every admin; its owner alone changes it. A
 * user's default view for a resource is the one the list opens with; one
 * shared view per resource can be the default for everyone else. Two
 * unique indexes hold both "one default" rules; a save clears the old
 * default and writes the new one in one transaction, and a concurrent
 * save that made another default first is answered as a conflict.
 *
 * @phpstan-type ViewRow array{id: int, resource: string, ownerId: string, name: string, shared: bool, isDefault: bool, resourceDefault: bool, state: array<string, mixed>, mine: bool}
 */
final readonly class ViewStore
{
    public const int MAX_STATE_BYTES = 16384;

    public function __construct(private VectorDatabase $db, private TransactionGuard $transactions) {}

    /** @return list<ViewRow> the owner's own views and the shared ones, by name */
    public function forResource(string $resource, string $ownerId): array
    {
        $rows = $this->query()->table('vector_views')
            ->where('resource', '=', $resource)
            ->whereGroup(static fn ($c) => $c->where('owner_id', '=', $ownerId)->orWhere('shared', '=', 1))
            ->orderBy('name', 'ASC')
            ->orderBy('id', 'ASC')
            ->get();

        return array_map(fn (array $row): array => $this->view($row, $ownerId), $rows);
    }

    /** @return ViewRow|null */
    public function find(int $id, string $ownerId): ?array
    {
        $row = $this->query()->table('vector_views')->where('id', '=', $id)->first();

        return is_array($row) ? $this->view($row, $ownerId) : null;
    }

    /** @param array<string, mixed> $state */
    public function create(string $resource, string $ownerId, string $name, bool $shared, bool $isDefault, array $state, bool $resourceDefault = false): int
    {
        $now = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s.u');

        return $this->defaulting($resource, $ownerId, $isDefault, $resourceDefault, static fn (Query $views): int => (int) $views->insertGetId([
            'resource' => $resource,
            'owner_id' => $ownerId,
            'name' => $name,
            'shared' => $shared ? 1 : 0,
            'is_default' => $isDefault ? 1 : 0,
            'resource_default' => $resourceDefault ? 1 : 0,
            'state' => json_encode($state, JSON_THROW_ON_ERROR),
            'created_at' => $now,
            'updated_at' => $now,
        ]));
    }

    /** @param array<string, mixed> $state */
    public function update(int $id, string $resource, string $ownerId, string $name, bool $shared, bool $isDefault, array $state, bool $resourceDefault = false): void
    {
        $this->defaulting($resource, $ownerId, $isDefault, $resourceDefault, static fn (Query $views): int => $views->where('id', '=', $id)->update([
            'name' => $name,
            'shared' => $shared ? 1 : 0,
            'is_default' => $isDefault ? 1 : 0,
            'resource_default' => $resourceDefault ? 1 : 0,
            'state' => json_encode($state, JSON_THROW_ON_ERROR),
            'updated_at' => (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s.u'),
        ]));
    }

    public function delete(int $id): void
    {
        $this->query()->table('vector_views')->where('id', '=', $id)->delete();
    }

    /**
     * Runs $write in one transaction after clearing the default it makes:
     * the owner's, the resource's, or neither.
     *
     * @param \Closure(Query): int $write given the views table on the transaction
     */
    private function defaulting(string $resource, string $ownerId, bool $isDefault, bool $resourceDefault, \Closure $write): int
    {
        try {
            return $this->transactions->transaction($this->db->link(), static function (SqlTransaction $transaction) use ($resource, $ownerId, $isDefault, $resourceDefault, $write): int {
                $views = static fn (): Query => (new Query($transaction))->table('vector_views');

                if ($isDefault) {
                    $views()->where('resource', '=', $resource)->where('owner_id', '=', $ownerId)->where('is_default', '=', 1)->update(['is_default' => 0]);
                }

                if ($resourceDefault) {
                    $views()->where('resource', '=', $resource)->where('resource_default', '=', 1)->update(['resource_default' => 0]);
                }

                return $write($views());
            });
        } catch (QueryException $e) {
            throw $e->isUniqueViolation() ? new ConflictException('Another default view was saved at the same time. Reload the views and choose the default again.') : $e;
        }
    }

    /**
     * @param array<string, mixed> $row
     * @return ViewRow
     */
    private function view(array $row, string $ownerId): array
    {
        $state = json_decode((string) $row['state'], true, 16, JSON_THROW_ON_ERROR);

        return [
            'id' => (int) $row['id'],
            'resource' => (string) $row['resource'],
            'ownerId' => (string) $row['owner_id'],
            'name' => (string) $row['name'],
            'shared' => (int) $row['shared'] === 1,
            // a shared view's default flag is its owner's, not everyone's
            'isDefault' => (int) $row['is_default'] === 1 && (string) $row['owner_id'] === $ownerId,
            // everyone's default, for whoever has none of their own; only a shared view can be
            'resourceDefault' => (int) $row['resource_default'] === 1 && (int) $row['shared'] === 1,
            'state' => is_array($state) ? $state : [],
            'mine' => (string) $row['owner_id'] === $ownerId,
        ];
    }

    private function query(): Query
    {
        return $this->db->query();
    }
}
