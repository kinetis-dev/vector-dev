<?php

declare(strict_types=1);

namespace App\Tests\Vector;

use Kinetis\Persistence\Exception\QueryException;
use Kinetis\Vector\Store\ViewStore;

/**
 * The two "one default" rules of saved views are the database's: one
 * default per user and resource, one shared default per resource. A
 * save moves the flag; a second row claiming it is refused outright.
 */
final class SavedViewDefaultsTest extends VectorTestCase
{
    private const string RESOURCE = 'test-view-defaults';

    protected function tearDown(): void
    {
        $this->vectorQuery()->table('vector_views')->where('resource', '=', self::RESOURCE)->delete();
        parent::tearDown();
    }

    public function testTheDatabaseRefusesASecondDefaultOfOneOwner(): void
    {
        $this->insert('990001', isDefault: true);
        // another owner's default, and a view that is no default, are fine
        $this->insert('990002', isDefault: true);
        $this->insert('990001', isDefault: false);

        self::assertTrue($this->refused(fn () => $this->insert('990001', isDefault: true)));
    }

    public function testTheDatabaseRefusesASecondSharedDefaultOfOneResource(): void
    {
        $this->insert('990001', resourceDefault: true);

        self::assertTrue($this->refused(fn () => $this->insert('990002', resourceDefault: true)));
    }

    public function testASaveMovesTheDefaultsItMakes(): void
    {
        $views = $this->app->get(ViewStore::class);
        self::assertInstanceOf(ViewStore::class, $views);

        $first = $views->create(self::RESOURCE, '990001', 'First', true, true, [], true);
        $second = $views->create(self::RESOURCE, '990001', 'Second', true, true, [], true);

        self::assertFalse($views->find($first, '990001')['isDefault'] ?? null);
        self::assertFalse($views->find($first, '990001')['resourceDefault'] ?? null);
        self::assertTrue($views->find($second, '990001')['isDefault'] ?? null);
        self::assertTrue($views->find($second, '990001')['resourceDefault'] ?? null);

        $views->update($first, self::RESOURCE, '990001', 'First', true, true, [], true);
        self::assertTrue($views->find($first, '990001')['isDefault'] ?? null);
        self::assertFalse($views->find($second, '990001')['isDefault'] ?? null);
        self::assertFalse($views->find($second, '990001')['resourceDefault'] ?? null);
    }

    private function insert(string $owner, bool $isDefault = false, bool $resourceDefault = false): void
    {
        $this->vectorQuery()->table('vector_views')->insert([
            'resource' => self::RESOURCE,
            'owner_id' => $owner,
            'name' => 'A view',
            'shared' => 1,
            'is_default' => $isDefault ? 1 : 0,
            'resource_default' => $resourceDefault ? 1 : 0,
            'state' => '{}',
            'created_at' => '2026-12-01 00:00:00.000000',
            'updated_at' => '2026-12-01 00:00:00.000000',
        ]);
    }

    private function refused(callable $insert): bool
    {
        try {
            $insert();
        } catch (QueryException $e) {
            return $e->isUniqueViolation();
        }

        return false;
    }
}
