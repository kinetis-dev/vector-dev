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

        $defaults = static function (int $id) use ($views): array {
            $view = $views->find($id, '990001');
            self::assertIsArray($view);

            return [$view['isDefault'], $view['resourceDefault']];
        };

        self::assertSame([false, false], $defaults($first));
        self::assertSame([true, true], $defaults($second));

        $views->update($first, self::RESOURCE, '990001', 'First', true, true, [], true);
        self::assertSame([true, true], $defaults($first));
        self::assertSame([false, false], $defaults($second));
    }

    public function testASaveThatFailsKeepsTheDefaultsItWouldHaveMoved(): void
    {
        $views = $this->app->get(ViewStore::class);
        self::assertInstanceOf(ViewStore::class, $views);

        $kept = $views->create(self::RESOURCE, '990001', 'Kept', true, true, [], true);
        $other = $views->create(self::RESOURCE, '990001', 'Other', true, false, [], false);
        // the defaults are cleared first; a name the column cannot hold then fails the write itself
        $tooLong = str_repeat('n', 81);

        self::assertTrue($this->failed(static fn () => $views->create(self::RESOURCE, '990001', $tooLong, true, true, [], true)));
        self::assertTrue($this->failed(static fn () => $views->update($other, self::RESOURCE, '990001', $tooLong, true, true, [], true)));

        $view = $views->find($kept, '990001');
        self::assertIsArray($view);
        self::assertSame([true, true], [$view['isDefault'], $view['resourceDefault']]);
        self::assertCount(2, $views->forResource(self::RESOURCE, '990001'));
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

    private function failed(callable $save): bool
    {
        try {
            $save();
        } catch (QueryException) {
            return true;
        }

        return false;
    }
}
