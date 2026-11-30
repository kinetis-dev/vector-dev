<?php

declare(strict_types=1);

namespace App\Tests\Console;

use App\Console\DemoSeedCommand;
use App\Console\SupportSeeder;
use App\Tests\Vector\VectorTestCase;
use Kinetis\Console\CommandArguments;
use Kinetis\Container\AppScope;
use Kinetis\Container\RequestScope;
use Kinetis\Orm\EntityManager;
use Kinetis\Orm\OrmFactoryRegistry;
use Kinetis\Persistence\Contract\MysqlLink;
use Kinetis\QueryBuilder\Query;
use Kinetis\Vector\Database\VectorDatabase;
use Kinetis\Vector\Files\VectorStorage;

/**
 * `demo:seed` against the shared demo databases. Every test that seeds
 * ends on a `--fresh` seed at scale 1, the stock data set the rest of the
 * suite expects, and a refused run changes nothing.
 */
final class DemoSeedCommandTest extends VectorTestCase
{
    /** The shop's tables on MySQL, and whether each has an id column. */
    private const array SHOP = [
        'users' => true, 'categories' => true, 'tags' => true, 'products' => true, 'product_tag' => false,
        'customers' => true, 'customer_profiles' => true, 'orders' => true, 'order_lines' => true,
    ];

    /** The support desk's tables on PostgreSQL, and whether each has an id column. */
    private const array SUPPORT = [
        'support_teams' => true, 'agents' => true, 'labels' => true, 'tickets' => true, 'ticket_label' => false, 'ticket_replies' => true,
    ];

    private ?EntityManager $supportManager = null;

    public function testFreshTwiceLeavesTheSameRowsUnderTheSameIds(): void
    {
        self::assertSame(0, $this->seed('--fresh')[0]);
        $first = $this->tables();
        self::assertSame(['count' => 300, 'min' => 1, 'max' => 300], $first['tickets']);

        self::assertSame(0, $this->seed('--fresh')[0]);
        self::assertSame($first, $this->tables());
    }

    public function testTheSupportDeskIsNumberedFromOneAfterEveryFresh(): void
    {
        foreach ([1, 2] as $run) {
            self::assertSame(0, $this->seed('--fresh')[0]);

            foreach (['support_teams', 'agents', 'labels', 'tickets', 'ticket_replies'] as $table) {
                self::assertSame(1, (int) $this->support()->table($table)->min('id'), "{$table}, run {$run}");
            }
        }
    }

    public function testASecondRunWithoutFreshIsRefusedAndChangesNothing(): void
    {
        self::assertSame(0, $this->seed('--fresh')[0]);
        $seeded = $this->tables();

        self::assertSame([1, '', "The demo tables already hold data. Run with --fresh to replace it.\n"], $this->seed());
        self::assertSame($seeded, $this->tables());
    }

    public function testAScaleAboveTheCapIsRefusedBeforeAnythingIsEmptied(): void
    {
        self::assertSame(0, $this->seed('--fresh')[0]);
        $seeded = $this->tables();

        foreach (['--scale=' . (DemoSeedCommand::MAX_SCALE + 1), '--scale=0', '--scale=x'] as $scale) {
            self::assertSame([1, '', '--scale takes a whole number from 1 to ' . DemoSeedCommand::MAX_SCALE . ".\n"], $this->seed('--fresh', $scale), $scale);
        }

        self::assertSame($seeded, $this->tables());
    }

    public function testFreshEmptiesTheViewsVectorRecorded(): void
    {
        $this->vectorQuery()->table('vector_views')->insert([
            'resource' => 'products', 'owner_id' => '990002', 'name' => 'Left behind', 'shared' => 0, 'is_default' => 0, 'resource_default' => 0,
            'state' => '{}', 'created_at' => '2026-01-01 00:00:00', 'updated_at' => '2026-01-01 00:00:00',
        ]);

        self::assertSame(0, $this->seed('--fresh')[0]);
        self::assertSame(0, $this->vectorQuery()->table('vector_views')->where('owner_id', '=', '990002')->count());
    }

    protected function tearDown(): void
    {
        $this->supportManager?->close();
        $this->supportManager = null;
        parent::tearDown();
    }

    /**
     * Runs the command in a request scope of its own, as the console runs
     * it, with its two streams captured.
     *
     * @return array{int, string, string} the exit code, then what it wrote to its output and to its errors
     */
    private function seed(string ...$argv): array
    {
        $output = fopen('php://memory', 'w+');
        self::assertIsResource($output);
        $errors = fopen('php://memory', 'w+');
        self::assertIsResource($errors);
        $scope = $this->app->createRequestScope();

        try {
            $command = new DemoSeedCommand(
                self::service($scope, EntityManager::class),
                self::service($scope, SupportSeeder::class),
                self::service($scope, VectorStorage::class),
                self::service($scope, MysqlLink::class),
                self::service($scope, VectorDatabase::class),
                $output,
                $errors,
            );
            $code = $command->seed(CommandArguments::parse(array_values($argv)));
        } finally {
            $scope->dispose();
        }

        rewind($output);
        rewind($errors);

        return [$code, (string) stream_get_contents($output), (string) stream_get_contents($errors)];
    }

    /**
     * Each seeded table's row count, and its lowest and highest id.
     *
     * @return array<string, array{count: int, min?: int, max?: int}>
     */
    private function tables(): array
    {
        $link = self::service($this->app, MysqlLink::class);
        $tables = [];

        foreach (self::SHOP as $table => $hasId) {
            $tables[$table] = self::measure(static fn (): Query => (new Query($link))->table($table), $hasId);
        }

        foreach (self::SUPPORT as $table => $hasId) {
            $tables[$table] = self::measure(fn (): Query => $this->support()->table($table), $hasId);
        }

        return $tables;
    }

    /**
     * @param \Closure(): Query $table a fresh builder on the table, one per statement
     * @return array{count: int, min?: int, max?: int}
     */
    private static function measure(\Closure $table, bool $hasId): array
    {
        return ['count' => $table()->count(), ...($hasId ? ['min' => (int) $table()->min('id'), 'max' => (int) $table()->max('id')] : [])];
    }

    /** A builder on the support database, through a manager this test opens and closes. */
    private function support(): Query
    {
        $this->supportManager ??= self::service($this->app, OrmFactoryRegistry::class)->factory('support')->open();

        return $this->supportManager->builder();
    }

    /**
     * @template T of object
     * @param class-string<T> $class
     * @return T
     */
    private static function service(AppScope|RequestScope $scope, string $class): object
    {
        $service = $scope->get($class);
        self::assertInstanceOf($class, $service);

        return $service;
    }
}
