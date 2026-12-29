<?php

declare(strict_types=1);

namespace Kinetis\Vector\Readiness;

use Kinetis\Container\AppScope;
use Kinetis\Http\Readiness\ReadinessCheck;
use Kinetis\Vector\Files\VectorStorage;

/**
 * `vector.storage` on `GET /__kinetis/ready`: asks the filesystem file
 * and image fields store their uploads on whether its root directory
 * exists, and fails with the filesystem's own reason when it cannot
 * answer. Either answer passes: an object store reports no directory
 * where nothing has been written yet. A deployment whose configuration
 * leaves Vector without storage has nothing to reach, so the check passes
 * there; the admin names that reason on every upload field.
 *
 * kinetis/storage's local driver suspends the probe's Fiber while the
 * disk answers, and the framework's probe deadline bounds the wait.
 */
final readonly class StorageReadinessCheck implements ReadinessCheck
{
    public const string NAME = 'vector.storage';

    public function __construct(private AppScope $app) {}

    #[\Override]
    public function name(): string
    {
        return self::NAME;
    }

    #[\Override]
    public function check(): void
    {
        $storage = $this->app->get(VectorStorage::class);

        if (!$storage instanceof VectorStorage) {
            throw new \LogicException(VectorStorage::class . ' is bound to ' . get_debug_type($storage) . '.');
        }

        if (!$storage->available()) {
            return;
        }

        $storage->filesystem()->directoryExists('');
    }
}
