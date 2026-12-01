<?php

declare(strict_types=1);

namespace App\Auth;

use Kinetis\Http\CurrentUserInterface;
use Kinetis\Persistence\Contract\MysqlLink;
use Kinetis\QueryBuilder\Query;
use Kinetis\Vector\Auth\ActorResolverInterface;

/** Rebuilds a DemoActor from the users table for a background job. Bound on AppScope; holds the link only. */
final readonly class DemoActorResolver implements ActorResolverInterface
{
    public function __construct(private MysqlLink $db) {}

    #[\Override]
    public function resolve(string $actorId): ?CurrentUserInterface
    {
        if (preg_match('/^[1-9][0-9]{0,17}$/D', $actorId) !== 1) {
            return null;
        }

        $row = (new Query($this->db))->table('users')->select('id', 'name', 'is_admin')->where('id', '=', (int) $actorId)->first();

        return is_array($row) ? new DemoActor((int) $row['id'], (string) $row['name'], (int) $row['is_admin'] === 1) : null;
    }
}
