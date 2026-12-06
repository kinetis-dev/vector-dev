<?php

declare(strict_types=1);

namespace Kinetis\VectorAi;

use Kinetis\Config\Config;
use Kinetis\Container\AppScope;
use Kinetis\Container\PackageBootstrapInterface;
use Kinetis\Vector\Audit\AuditSources;
use Kinetis\VectorAi\Auth\AiAccessInterface;
use Kinetis\VectorAi\Auth\CredentialsAuditSource;
use Kinetis\VectorAi\Auth\VectorAiAccess;
use Kinetis\VectorAi\Config\AiConfig;
use Kinetis\VectorAi\Secrets\SecretBox;
use Kinetis\VectorAi\Translation\AiMessages;
use Kinetis\VectorAi\Usage\UsageClock;
use Kinetis\Vector\Translation\ExceptionCatalogues;
use Kinetis\Vector\Translation\ViolationCatalogues;

/**
 * Wiring only, mirroring Kinetis\Vector\PackageBootstrap: binds the
 * request-neutral, immutable objects every request shares (the parsed
 * configuration, the transports built over it, the box that seals
 * provider keys and the usage clock) and the default access policy, which an application
 * replaces by binding its own AiAccessInterface on AppScope. Everything
 * request-scoped (the resolver, the credential store, the ledger) is
 * built per request by the request container. The provider-key rows of
 * the audit are shown to whoever may configure AI. An invalid VECTOR_AI_*
 * value stops the boot here, naming its key.
 */
final readonly class PackageBootstrap implements PackageBootstrapInterface
{
    #[\Override]
    public function register(AppScope $app, Config $config): void
    {
        $ai = AiConfig::fromConfig($config);
        $app->instance(AiConfig::class, $ai);
        $app->instance(AiTransports::class, AiTransports::fromConfig($ai));
        $app->instance(SecretBox::class, SecretBox::fromConfig($config));
        $app->instance(UsageClock::class, new UsageClock());

        AuditSources::register($app, Http\CredentialsController::AUDIT_RESOURCE, CredentialsAuditSource::class);
        // what it words itself, translated on Vector's routes from its catalogues under lang/
        ViolationCatalogues::register($app, AiMessages::VIOLATIONS);
        ExceptionCatalogues::register($app, AiMessages::DOMAIN, AiMessages::ERRORS, AiMessages::ERROR_CHOICES);

        if (!$app->has(AiAccessInterface::class)) {
            $app->bind(AiAccessInterface::class, VectorAiAccess::class);
        }
    }
}
