<?php

declare(strict_types=1);

namespace Kinetis\Vector\Http;

use Kinetis\Config\Config;
use Kinetis\Container\AppScope;
use Kinetis\Container\RequestScope;
use Kinetis\Http\Middleware\IdempotencyMiddleware;
use Kinetis\SimpleCache\AtomicAddInterface;
use Kinetis\SimpleCache\NullSimpleCache;
use Psr\Log\LoggerInterface;
use Psr\SimpleCache\CacheInterface;

/**
 * Whether Vector's create, action, batch and import routes honour an
 * `Idempotency-Key` header: `VECTOR_IDEMPOTENCY`, off unless it says
 * otherwise, read once at boot. On, each of those requests runs through
 * the framework's IdempotencyMiddleware over the application's cache,
 * which must claim a key atomically; the boot fails naming the cache
 * when it cannot, so no request ever meets a cache that would let a
 * retry run twice. The boot fails the same way when
 * `IDEMPOTENCY_TTL_SECONDS`, `IDEMPOTENCY_LOCK_SECONDS` or
 * `IDEMPOTENCY_MAX_RESPONSE_BYTES` is below 1.
 *
 * One instance per worker, bound on AppScope. It holds the cache, the
 * configuration and the logger the middleware is built from, never
 * anything of a request.
 */
final readonly class Idempotency
{
    private function __construct(
        private (AtomicAddInterface&CacheInterface)|null $cache,
        private ?Config $config,
        private ?LoggerInterface $logger,
    ) {}

    /**
     * Binds the instance VECTOR_IDEMPOTENCY asks for. On, the binding is
     * eager: built at the end of boot, after the application's
     * bootstrap.php has bound its cache, so a cache that cannot claim a
     * key atomically stops the boot.
     */
    public static function register(AppScope $app, Config $config): void
    {
        if (!$config->bool('VECTOR_IDEMPOTENCY', false)) {
            $app->instance(self::class, new self(null, null, null));

            return;
        }

        $app->bind(self::class, static fn (AppScope $app): self => self::fromApplication($app), eager: true);
    }

    /**
     * @throws \LogicException when the application's cache cannot claim a key atomically
     * @throws \InvalidArgumentException when one of the middleware's settings is below 1
     */
    private static function fromApplication(AppScope $app): self
    {
        $cache = $app->get(CacheInterface::class);
        $config = $app->get(Config::class);
        $logger = $app->get(LoggerInterface::class);

        if ($cache instanceof NullSimpleCache || !$cache instanceof AtomicAddInterface || !$cache instanceof CacheInterface) {
            throw new \LogicException(
                'VECTOR_IDEMPOTENCY is on, but the application\'s cache (' . get_debug_type($cache) . ') cannot claim a key atomically, '
                . 'so a retried request could run twice. Bind a CacheInterface implementing ' . AtomicAddInterface::class
                . ': kinetis/cache-redis provides one once REDIS_HOST or REDIS_URL is set. Or set VECTOR_IDEMPOTENCY=false.',
            );
        }

        if (!$config instanceof Config || !$logger instanceof LoggerInterface) {
            throw new \LogicException(Config::class . ' and ' . LoggerInterface::class . ' are bound to something else.');
        }

        self::positive($config, 'IDEMPOTENCY_TTL_SECONDS', 86400);
        self::positive($config, 'IDEMPOTENCY_LOCK_SECONDS', 60);
        self::positive($config, 'IDEMPOTENCY_MAX_RESPONSE_BYTES', 1048576);

        return new self($cache, $config, $logger);
    }

    /**
     * The check the framework's middleware makes of each of its settings
     * when it is built for a request, made once at boot instead, so a
     * value below 1 stops the boot rather than failing every keyed request.
     *
     * @throws \InvalidArgumentException when the value is below 1
     */
    private static function positive(Config $config, string $key, int $default): void
    {
        $value = $config->int($key, $default);

        if ($value < 1) {
            throw new \InvalidArgumentException("VECTOR_IDEMPOTENCY is on, but {$key} must be a positive integer, got {$value}.");
        }
    }

    public function enabled(): bool
    {
        return $this->cache !== null;
    }

    /** The framework's middleware for one request, or null when VECTOR_IDEMPOTENCY is off. */
    public function middleware(RequestScope $scope): ?IdempotencyMiddleware
    {
        if ($this->cache === null || $this->config === null || $this->logger === null) {
            return null;
        }

        return new IdempotencyMiddleware($this->cache, $scope, $this->config, $this->logger);
    }
}
