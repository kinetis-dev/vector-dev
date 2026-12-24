<?php

declare(strict_types=1);

namespace App\Http\Diagnostics;

use Amp\File\Driver\EioFilesystemDriver;
use Amp\File\Driver\ParallelFilesystemDriver;
use Amp\File\Driver\UvFilesystemDriver;
use Kinetis\HttpServer\HttpServer;
use Kinetis\Http\Attributes\Get;
use Kinetis\Http\Attributes\Hidden;
use Kinetis\Http\Responses\JsonResponse;
use Kinetis\Persistence\Contract\MysqlLink;
use Kinetis\Runtime\AppEnvironment;
use Kinetis\Vector\Database\VectorDatabase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Revolt\EventLoop;
use Revolt\EventLoop\Driver;

/**
 * What runtime served this request: the PHP build (SAPI, thread safety),
 * the server (kinetis-serve, when its process answered), the boot that
 * answered and how many requests that boot has served (more than one
 * under a persistent server), the database clients DB_DRIVER=auto built
 * (native or PDO), the event loop (the class Revolt\EventLoop resolves
 * to, which kinetis/eventloop-revolt-bridge makes the extension's, and
 * its driver and backend), the filesystem driver kinetis/storage's local
 * disk runs on, and OPcache and its JIT.
 * Development only. Under any other APP_ENV, RuntimeGate answers every
 * method on this path with the Kernel's own 404 for an unmatched path
 * before routing runs, so this controller is never constructed and its
 * database dependencies are never resolved there. The check below is a
 * fallback for a deployment that restricts middleware discovery.
 */
#[Hidden]
final readonly class RuntimeController
{
    public function __construct(
        private AppEnvironment $environment,
        private RuntimeProbe $probe,
        private MysqlLink $db,
        private VectorDatabase $vector,
    ) {}

    #[Get(RuntimeGate::PATH)]
    public function runtime(ServerRequestInterface $request): ResponseInterface
    {
        if ($this->environment !== AppEnvironment::Development) {
            return RuntimeGate::notFound($request->getUri()->getPath());
        }

        $loop = EventLoop::getDriver();

        return JsonResponse::create([
            'php' => ['version' => PHP_VERSION, 'sapi' => PHP_SAPI, 'threadSafe' => ZEND_THREAD_SAFE],
            // bin/kinetis-serve loads HttpServer before it forks, so only its server processes have it
            'server' => class_exists(HttpServer::class, false) ? 'kinetis-serve' : null,
            'pid' => getmypid(),
            'boot' => ['id' => $this->probe->bootId, 'requestsServed' => $this->probe->served()],
            'database' => [
                'default' => $this->db::class,
                $this->vector->connection => $this->vector->link()::class,
            ],
            'eventLoop' => [
                'class' => new \ReflectionClass(EventLoop::class)->getName(),
                'driver' => $loop::class,
                'backend' => method_exists($loop, 'getBackend') ? $loop->getBackend() : null,
            ],
            'filesystem' => [
                'eio' => extension_loaded('eio'),
                'driver' => self::filesystemDriver($loop),
            ],
            'opcache' => self::opcache(),
        ], 200, ['Cache-Control' => 'no-store']);
    }

    /**
     * The driver Amp\File\createDefaultDriver(), which kinetis/storage
     * builds its local disk on and kinetis-serve reads static files
     * through, chooses in this process: its checks, in its order. One is
     * not built to find out, since dropping an eio driver waits for every
     * eio request pending in the process.
     *
     * @return class-string
     */
    private static function filesystemDriver(Driver $loop): string
    {
        if (UvFilesystemDriver::isSupported($loop)) {
            return UvFilesystemDriver::class;
        }

        return EioFilesystemDriver::isSupported() ? EioFilesystemDriver::class : ParallelFilesystemDriver::class;
    }

    /**
     * Whether OPcache caches this process's scripts and the JIT runs:
     * what this server runs with, not what another SAPI's ini says.
     *
     * @return array{enabled: bool, jit: bool}
     */
    private static function opcache(): array
    {
        $status = function_exists('opcache_get_status') ? opcache_get_status(false) : false;

        if (!is_array($status)) {
            return ['enabled' => false, 'jit' => false];
        }

        $jit = $status['jit'] ?? null;

        return [
            'enabled' => ($status['opcache_enabled'] ?? false) === true,
            'jit' => is_array($jit) && ($jit['on'] ?? false) === true,
        ];
    }
}
