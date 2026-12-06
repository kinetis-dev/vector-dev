<?php

declare(strict_types=1);

namespace Kinetis\Vector\Store;

use DateTimeImmutable;
use DateTimeZone;
use Kinetis\Persistence\Contract\SqlTransaction;
use Kinetis\Persistence\TransactionGuard;
use Kinetis\Validation\Exception\ValidationException;
use Kinetis\Vector\Database\VectorDatabase;
use Kinetis\QueryBuilder\Query;
use Kinetis\Vector\Translation\VectorViolations;

/**
 * `vector_preferences`: per-user UI state the client wants back on
 * another device, column order and visibility per resource, density,
 * theme. Keys are `[a-z0-9.-]`, values JSON up to 16 KiB, at most
 * MAX_KEYS of them per account; every request reads them all. A write
 * locks the account's rows, then checks the cap and writes in the same
 * transaction, so two writes of one account run one after the other;
 * only an account with no row yet has nothing to lock.
 */
final readonly class PreferenceStore
{
    public const int MAX_VALUE_BYTES = 16384;
    public const int MAX_KEYS = 500;

    public function __construct(private VectorDatabase $db, private TransactionGuard $transactions) {}

    /** @return array<string, mixed> key => value */
    public function all(string $ownerId): array
    {
        $preferences = [];

        foreach ($this->query()->table('vector_preferences')->select('key', 'value')->where('owner_id', '=', $ownerId)->orderBy('key', 'ASC')->get() as $row) {
            $preferences[(string) $row['key']] = json_decode((string) $row['value'], true, 16, JSON_THROW_ON_ERROR);
        }

        return $preferences;
    }

    /**
     * @param array<string, mixed> $values key => value; a null value removes the key
     * @throws ValidationException when the account would hold more than MAX_KEYS keys
     */
    public function put(string $ownerId, array $values): void
    {
        $now = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s.u');
        $rows = [];
        $remove = [];

        foreach ($values as $key => $value) {
            if ($value === null) {
                $remove[] = $key;

                continue;
            }

            $rows[] = ['owner_id' => $ownerId, 'key' => $key, 'value' => json_encode($value, JSON_THROW_ON_ERROR), 'updated_at' => $now];
        }

        $this->transactions->transaction($this->db->link(), static function (SqlTransaction $transaction) use ($ownerId, $rows, $remove): void {
            $preferences = static fn (): Query => (new Query($transaction))->table('vector_preferences');
            $stored = array_column($preferences()->select('key')->where('owner_id', '=', $ownerId)->lockForUpdate()->get(), 'key');

            if (count(array_unique([...array_diff(array_map(strval(...), $stored), $remove), ...array_column($rows, 'key')])) > self::MAX_KEYS) {
                throw ValidationException::fromViolations([VectorViolations::of([], 'vector_too_many.preference_keys', ['max' => self::MAX_KEYS])]);
            }

            if ($remove !== []) {
                $preferences()->where('owner_id', '=', $ownerId)->whereIn('key', $remove)->delete();
            }

            if ($rows !== []) {
                $preferences()->upsert($rows, ['owner_id', 'key'], ['value', 'updated_at']);
            }
        });
    }

    private function query(): Query
    {
        return $this->db->query();
    }
}
