<?php

declare(strict_types=1);

namespace Kinetis\Vector;

use Kinetis\Config\Config;
use Kinetis\Container\AppScope;
use Kinetis\Container\PackageBootstrapInterface;
use Kinetis\Http\Readiness\ReadinessChecks;
use Kinetis\I18n\Translator;
use Kinetis\Orm\OrmFactoryRegistry;
use Kinetis\Runtime\ProjectRoot;
use Kinetis\Vector\Audit\AuditPolicyInterface;
use Kinetis\Vector\Audit\AuditSources;
use Kinetis\Vector\Audit\ClosedAuditPolicy;
use Kinetis\Vector\Audit\ImpersonationAuditSource;
use Kinetis\Vector\Audit\QueuesAuditSource;
use Kinetis\Vector\Auth\PasswordHasherInterface;
use Kinetis\Vector\Registry\VectorRegistry;
use Kinetis\Vector\Database\Connections;
use Kinetis\Vector\Database\JsonDepth;
use Kinetis\Vector\Database\VectorDatabase;
use Kinetis\Vector\Files\VectorStorage;
use Kinetis\Vector\Http\Idempotency;
use Kinetis\Vector\Write\EntityWriter;
use Kinetis\Vector\Jobs\VectorQueue;
use Kinetis\Vector\OpenApi\OpenApiCache;
use Kinetis\Vector\Queues\QueueDashboard;
use Kinetis\Vector\Readiness\DatabaseReadinessCheck;
use Kinetis\Vector\Readiness\QueueReadinessCheck;
use Kinetis\Vector\Readiness\StorageReadinessCheck;
use Kinetis\Vector\Translation\ExceptionCatalogues;
use Kinetis\Vector\Translation\Labels;
use Kinetis\Vector\Translation\VectorErrors;
use Kinetis\Vector\Translation\VectorViolations;
use Kinetis\Vector\Translation\ViolationCatalogues;
use Kinetis\Vector\Ui\VectorUi;
use Kinetis\Vector\Widgets\WidgetCache;

/**
 * Wiring only: binds the hosted UI document, the application's login
 * and logout URLs, the deployment's shell additions, the queue dashboard,
 * the audit browser's closed default policy and its sources, the labels'
 * translator and the violation messages Vector raises, and adds the
 * readiness checks of the queue, the storage and Vector's own connection,
 * and decides whether the routes a retry must not repeat honour an
 * idempotency key. The messages
 * themselves are kinetis/i18n catalogues under `lang/`, compiled with
 * every other. Everything else Vector registers is discovered from
 * attributes.
 */
final readonly class PackageBootstrap implements PackageBootstrapInterface
{
    #[\Override]
    public function register(AppScope $app, Config $config): void
    {
        $root = $app->get(ProjectRoot::class);

        if (!$root instanceof ProjectRoot) {
            throw new \LogicException('The framework binds ProjectRoot before package bootstraps run.');
        }

        $app->instance(VectorUi::class, VectorUi::fromConfig($config, $root->path));
        $registry = $app->get(VectorRegistry::class);
        $app->instance(VectorDefaults::class, VectorDefaults::fromConfig($config));
        $app->instance(WidgetCache::class, new WidgetCache());
        // The schemas every GET /vector/openapi.json shares, whoever asks: a request-neutral memo.
        $app->instance(OpenApiCache::class, new OpenApiCache());
        // Vector's own tables, on VECTOR_DB_CONNECTION or the default connection; the link is resolved on first use.
        $app->instance(VectorDatabase::class, VectorDatabase::fromConfig($app, $config));
        // How deeply a JSON value nests on each connection: built on first use, as the ORM's factories it reads are.
        $app->bind(JsonDepth::class, static function (AppScope $app): JsonDepth {
            $factories = $app->get(OrmFactoryRegistry::class);
            $vector = $app->get(VectorDatabase::class);

            return $factories instanceof OrmFactoryRegistry && $vector instanceof VectorDatabase
                ? new JsonDepth($factories, $vector)
                : throw new \LogicException(OrmFactoryRegistry::class . ' and ' . VectorDatabase::class . ' are bound to something else.');
        });
        // The dialect of each connection, and the reflection the default writer needs: request-neutral memos.
        $app->instance(Connections::class, new Connections($app, $config));
        $app->instance(EntityWriter::class, new EntityWriter());
        // Vector's background jobs: VECTOR_QUEUE on the application's queue, or on VECTOR_QUEUE_CONNECTION's backend.
        $app->instance(VectorQueue::class, VectorQueue::fromConfig($app, $config));
        // Uploaded files for file and image fields: the application's filesystem, or VECTOR_STORAGE_CONNECTION's.
        $app->instance(VectorStorage::class, VectorStorage::fromConfig($app, $config));
        // The queue dashboard: its queue names, the default view-only policy, the job metrics on Vector's own
        // connection and the failed-job reads. Whether it is shown is decided per request (QueueDashboard).
        QueueDashboard::register($app, $config);
        self::addReadinessChecks($app);
        // Idempotency keys on the create, action, batch and import routes: VECTOR_IDEMPOTENCY, checked against the cache at boot.
        Idempotency::register($app, $config);
        // The audit across resources: closed until the application's bootstrap.php binds a policy that grants it,
        // the queue dashboard's own rows shown to whoever the dashboard is there for, and impersonations to whoever may browse.
        $app->bind(AuditPolicyInterface::class, ClosedAuditPolicy::class);
        AuditSources::register($app, \Kinetis\Vector\Queues\Http\QueuesController::AUDIT_RESOURCE, QueuesAuditSource::class);
        AuditSources::register($app, \Kinetis\Vector\Http\ImpersonationController::AUDIT_RESOURCE, ImpersonationAuditSource::class);
        // A hashed password field needs the application's hasher, which its bootstrap.php binds after this runs:
        // the first unit of work checks, so a missing binding fails closed with its reason rather than storing plaintext.
        if ($registry instanceof VectorRegistry && ($hashed = self::fieldsHashedByTheApplication($registry)) !== []) {
            $app->onRequestScopeCreated(static function () use ($app, $hashed): void {
                if (!$app->has(PasswordHasherInterface::class)) {
                    throw new \LogicException(implode(', ', $hashed) . ' hashes passwords through ' . PasswordHasherInterface::class . ', but the application binds no implementation on AppScope; bind its hasher in bootstrap.php.');
                }
            });
        }

        // Labels and messages are kinetis/i18n catalogues: Vector's own `lang/`, the project's over it key by key.
        $app->bind(Labels::class, static fn (AppScope $app): Labels => new Labels(self::translator($app)));
        ViolationCatalogues::register($app, VectorViolations::MESSAGES);
        ExceptionCatalogues::register($app, VectorErrors::DOMAIN, VectorErrors::MESSAGES);
    }

    /**
     * What `GET /__kinetis/ready` asks of Vector's dependencies: the queue
     * its background jobs go to and the storage its uploads live on, and
     * Vector's own connection when VECTOR_DB_CONNECTION names one, since
     * kinetis/database-bridge already checks the default connection.
     */
    private static function addReadinessChecks(AppScope $app): void
    {
        $checks = $app->get(ReadinessChecks::class);

        if (!$checks instanceof ReadinessChecks) {
            throw new \LogicException('The framework binds ReadinessChecks before package bootstraps run.');
        }

        $checks->add(new QueueReadinessCheck($app));
        $checks->add(new StorageReadinessCheck($app));

        $database = $app->get(VectorDatabase::class);

        if ($database instanceof VectorDatabase && $database->connection !== 'default') {
            $checks->add(new DatabaseReadinessCheck($app));
        }
    }

    private static function translator(AppScope $app): Translator
    {
        $translator = $app->get(Translator::class);

        return $translator instanceof Translator ? $translator : throw new \LogicException(Translator::class . ' is bound to something else.');
    }

    /**
     * The `resource.field` names of the password fields hashed through
     * the interface the application binds; one naming its own hasher class
     * is built by the request container and is not listed.
     *
     * @return list<string>
     */
    private static function fieldsHashedByTheApplication(VectorRegistry $registry): array
    {
        $names = [];

        foreach ($registry->resources() as $slug => $descriptor) {
            foreach ($descriptor->fields() as $name => $field) {
                if (($field['props']['hasher'] ?? null) === PasswordHasherInterface::class) {
                    $names[] = "{$slug}.{$name}";
                }
            }
        }

        return $names;
    }
}
