<?php

declare(strict_types=1);

namespace App\Tests\Vector;

use App\Tests\Fixtures\RecordingLogger;
use Kinetis\Config\Config;
use Kinetis\Container\AppScope;
use Kinetis\Http\Readiness\ReadinessChecks;
use Kinetis\Queue\QueueInterface;
use Kinetis\Testing\TestApplication;
use Kinetis\Vector\Readiness\DatabaseReadinessCheck;
use Kinetis\Vector\Readiness\QueueReadinessCheck;
use Kinetis\Vector\Readiness\StorageReadinessCheck;
use League\Flysystem\FilesystemOperator;
use League\Flysystem\UnableToCheckDirectoryExistence;
use Psr\Log\LoggerInterface;

/**
 * `GET /__kinetis/ready` with the checks Vector adds: the queue its jobs
 * go to, the storage its uploads live on and its own connection. Each one
 * passes against the demo's real Redis, disk and PostgreSQL; a dependency
 * that cannot answer fails the probe with the framework's 503 naming the
 * check, and its reason goes to the log, never to the client.
 */
final class ReadinessTest extends VectorTestCase
{
    private RecordingLogger $logger;

    protected function registerTestDoubles(AppScope $app, Config $config): void
    {
        parent::registerTestDoubles($app, $config);
        $this->logger = new RecordingLogger();
        $app->instance(LoggerInterface::class, $this->logger);
    }

    /** @return array<string, string> */
    protected function configOverrides(): array
    {
        // Vector's tables on the demo's own PostgreSQL connection, whatever VECTOR_TEST_DB_CONNECTION says, so its check is registered
        return [...parent::configOverrides(), 'VECTOR_DB_CONNECTION' => 'admin'];
    }

    public function testVectorRegistersItsChecks(): void
    {
        $checks = $this->app->get(ReadinessChecks::class);
        self::assertInstanceOf(ReadinessChecks::class, $checks);

        foreach ([new QueueReadinessCheck($this->app), new StorageReadinessCheck($this->app), new DatabaseReadinessCheck($this->app)] as $check) {
            try {
                $checks->add($check);
                self::fail("{$check->name()} was not registered.");
            } catch (\LogicException $e) {
                self::assertSame("A readiness check named \"{$check->name()}\" is already registered.", $e->getMessage());
            }
        }
    }

    public function testEveryDependencyAnsweringIsReady(): void
    {
        $response = $this->client->get('/__kinetis/ready')->assertStatus(200);

        self::assertSame(['status' => 'ready'], $response->json());
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
        self::assertSame([], $this->logger->at('warning'));
    }

    public function testAQueueThatCannotAnswerIsNotReady(): void
    {
        $this->assertUnready(QueueReadinessCheck::NAME, 'Redis refused the connection.', static function (AppScope $app): void {
            $app->instance(QueueInterface::class, new UnreachableQueue());
        });
    }

    public function testStorageThatCannotAnswerIsNotReady(): void
    {
        $filesystem = $this->createStub(FilesystemOperator::class);
        $filesystem->method('directoryExists')->willThrowException(UnableToCheckDirectoryExistence::forLocation('', new \RuntimeException('the disk is gone')));

        $this->assertUnready(StorageReadinessCheck::NAME, 'Unable to check existence for', static function (AppScope $app) use ($filesystem): void {
            $app->instance(QueueInterface::class, new RecordingQueue());
            $app->instance(FilesystemOperator::class, $filesystem);
        });
    }

    public function testVectorsConnectionThatCannotAnswerIsNotReady(): void
    {
        $this->assertUnready(DatabaseReadinessCheck::NAME, null, static function (AppScope $app): void {
            $app->instance(QueueInterface::class, new RecordingQueue());
        }, ['DB_ADMIN_HOST' => '127.0.0.1', 'DB_ADMIN_PORT' => '1']);
    }

    /**
     * Boots a second application with one dependency out of reach, probes
     * it, and disposes it; the test's own application stays as it was.
     *
     * @param callable(AppScope): void $doubles
     * @param array<string, string> $config
     */
    private function assertUnready(string $check, ?string $reason, callable $doubles, array $config = []): void
    {
        $logger = new RecordingLogger();
        $probed = TestApplication::boot($this->projectRoot(), [...$this->configOverrides(), ...$config], static function (AppScope $app) use ($logger, $doubles): void {
            $app->instance(LoggerInterface::class, $logger);
            $doubles($app);
        });

        try {
            $response = $probed->client()->get('/__kinetis/ready')->assertStatus(503);
        } finally {
            $probed->dispose();
        }

        self::assertSame(['status' => 'unready', 'failed' => [$check]], $response->json());
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));

        $failure = $logger->find('Readiness check "{check}" failed: {message}');
        self::assertNotNull($failure);
        self::assertSame($check, $failure['context']['check']);
        self::assertIsString($failure['context']['message']);
        self::assertNotSame('', $failure['context']['message']);

        if ($reason !== null) {
            self::assertStringContainsString($reason, $failure['context']['message']);
        }
    }
}
