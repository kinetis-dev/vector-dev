<?php

declare(strict_types=1);

namespace Kinetis\Vector\Http;

use Kinetis\Http\Attributes\Get;
use Kinetis\Http\Attributes\Middleware;
use Kinetis\Http\Attributes\RoutePrefix;
use Kinetis\Http\CurrentUserInterface;
use Kinetis\Http\Responses\JsonResponse;
use Kinetis\Http\Responses\PlainTextResponse;
use Kinetis\Container\RequestScope;
use Kinetis\Vector\Query\ResourceService;
use Kinetis\Vector\Settings\SettingsGroup;
use Kinetis\Vector\Store\PreferenceStore;
use Kinetis\Vector\Store\NotificationStore;
use Kinetis\Vector\Store\SettingsStore;
use Kinetis\I18n\CurrentLocale;
use Kinetis\Vector\Translation\Labels;
use Kinetis\Vector\Translation\LocaleResolver;
use Kinetis\Vector\Auth\ImpersonatedUserInterface;
use Kinetis\Vector\Auth\ImpersonationInterface;
use Kinetis\Vector\Auth\ActorContext;
use Kinetis\Vector\Audit\AuditPolicyInterface;
use Kinetis\Vector\Queues\Auth\QueueDashboardPolicyInterface;
use Kinetis\Vector\Queues\QueueDashboard;
use Kinetis\Vector\Ui\VectorUi;
use Kinetis\Vector\Widgets\VectorDashboard;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * The descriptor, overlaid with what this user may do and translated
 * into the language this request is answered in. Resources the user may
 * not list are absent, not marked. The ETag covers the overlay and the
 * language, so a client caches per identity and per language.
 */
#[RoutePrefix('/vector')]
#[Middleware('@vector')]
final readonly class SchemaController
{
    public function __construct(
        private ResourceService $service,
        private CurrentUserInterface $user,
        private SettingsStore $settings,
        private PreferenceStore $preferences,
        private RequestScope $scope,
        private NotificationStore $notifications,
        private \Kinetis\Vector\VectorDefaults $defaults,
        private LocaleResolver $locales,
        private CurrentLocale $locale,
        private Labels $labels,
        private VisibleResources $visible,
        private VectorUi $ui,
    ) {}

    #[Get('/schema')]
    public function schema(ServerRequestInterface $request): ResponseInterface
    {
        $resources = [];
        $menu = [];

        foreach ($this->visible->all() as $slug => ['descriptor' => $descriptor, 'permissions' => $permissions]) {
            $resources[$slug] = $this->visible->overlay($descriptor, $permissions);
            $menu[$descriptor->toArray()['group'] ?? 'Resources'][] = $slug;
        }

        ksort($menu, SORT_STRING);

        $registry = $this->service->registry();
        $groups = [];

        foreach ($registry->settings() as $name => $group) {
            $instance = $this->scope->get($group->groupClass());

            if ($instance instanceof SettingsGroup && $instance->canManage($this->user)) {
                $groups[] = ['name' => $name, 'label' => $group->label(), 'icon' => $group->toArray()['icon']];
            }
        }

        $dashboards = [];

        foreach ($registry->dashboards() as $name => $dashboard) {
            $instance = $this->scope->get($dashboard['class']);

            if ($instance instanceof VectorDashboard && $instance->canView($this->user)) {
                $dashboards[] = ['name' => $name, 'label' => $dashboard['label'], 'icon' => $dashboard['icon']];
            }
        }

        $document = [
            'version' => $registry->toArray()['version'],
            'resources' => (object) $resources,
            'menu' => array_map(
                static fn (string $group, array $slugs): array => ['label' => $group, 'resources' => $slugs],
                array_keys($menu),
                array_values($menu),
            ),
            'settings' => $groups,
            'dashboards' => $dashboards,
            'capabilities' => [
                // the audit across resources (/vector/audit): the application's AuditPolicyInterface letting this user view
                'audit' => $this->auditPolicy()->view($this->actor()),
                'impersonation' => $this->scope->has(ImpersonationInterface::class) && $this->impersonation()?->canImpersonate($this->user) === true,
                'queue' => $this->vectorQueue()->available(),
                // the queue dashboard (/vector/queues): a queue configured and the policy letting this user view;
                // failed jobs on top of that where kinetis/queue-failed-jobs is installed and wired; the job metrics on
                // top of it unless VECTOR_QUEUE_METRICS turns them off
                ...$this->queueDashboard(),
                // XLSX is written in the queue worker only
                'exportFormats' => array_values(array_filter($this->defaults->exportFormats, fn (string $format): bool => $format === 'csv' || $this->vectorQueue()->available())),
                'uploads' => ($storage = $this->scope->get(\Kinetis\Vector\Files\VectorStorage::class)) instanceof \Kinetis\Vector\Files\VectorStorage && $storage->available(),
                // what each installed #[ShellContributor] offers this user, under its own name
                ...$this->contributed($registry->contributors()),
            ],
            'branding' => isset($registry->settings()['branding']) ? $this->settings->values($registry->settingsGroup('branding')) : null,
            // the language this answer is in, and the ones this user may switch to
            'i18n' => $i18n = ['locale' => $this->locale->locale->tag, 'locales' => $this->locales->offered()],
            // a money value is in its currency's minor units: these codes are not hundredths
            'minorUnits' => \Kinetis\Vector\Fields\Currency::MINOR_UNITS,
            // the @kinetis/vector-ui release this kinetis/vector pins: the dashboard warns when it runs another
            'ui' => ['expected' => $this->ui->expectedUiVersion],
        ];

        return $this->cached($request, $this->labels->document($document, $i18n['locale']), $i18n['locale']);
    }

    #[Get('/schema/{resource}')]
    public function resource(string $resource, ServerRequestInterface $request): ResponseInterface
    {
        $descriptor = $this->service->resource($resource);
        $permissions = $this->service->permissions($descriptor);

        if ($permissions['viewAny'] !== true) {
            throw new \Kinetis\Vector\Exception\ForbiddenOperationException('This account may not view this resource.');
        }

        $locale = $this->locale->locale->tag;

        return $this->cached($request, $this->labels->document($this->visible->overlay($descriptor, $permissions), $locale), $locale);
    }

    /** @return array<string, mixed> */
    #[Get('/me')]
    public function me(): array
    {
        $impersonator = $this->user instanceof ImpersonatedUserInterface ? $this->user->impersonatorId() : null;

        return [
            'id' => $this->user->id(),
            'name' => $this->user instanceof VectorShellUserInterface ? $this->user->displayName() : null,
            'preferences' => $this->preferences->all((string) $this->user->id()),
            'impersonator' => $impersonator,
            'unreadNotifications' => $this->notifications->inbox((string) $this->user->id(), true, 1)['unread'],
        ];
    }

    /**
     * `queues`, `failedJobs` and `queueMetrics`, as the queue dashboard's
     * own routes decide them: nothing is built or opened to answer.
     *
     * @return array{queues: bool, failedJobs: bool, queueMetrics: bool}
     */
    private function queueDashboard(): array
    {
        $dashboard = $this->scope->get(QueueDashboard::class);
        $policy = $this->scope->get(QueueDashboardPolicyInterface::class);
        $actor = $this->scope->get(ActorContext::class);

        if (!$dashboard instanceof QueueDashboard || !$policy instanceof QueueDashboardPolicyInterface || !$actor instanceof ActorContext) {
            throw new \LogicException('The queue dashboard is not wired.');
        }

        $queues = $dashboard->available($policy, $actor);

        return [
            'queues' => $queues,
            'failedJobs' => $queues && $dashboard->failedJobsWired(),
            'queueMetrics' => $queues && $dashboard->metricsEnabled(),
        ];
    }

    /**
     * Each contributor's answer for this user, resolved from the request
     * scope so it may depend on request-scoped services.
     *
     * @param array<string, class-string<ShellContributorInterface>> $contributors
     * @return array<string, object>
     */
    private function contributed(array $contributors): array
    {
        $capabilities = [];

        foreach ($contributors as $name => $class) {
            $contributor = $this->scope->get($class);

            if (!$contributor instanceof ShellContributorInterface) {
                throw new \LogicException("{$class} does not implement " . ShellContributorInterface::class . '.');
            }

            // always a JSON object, an empty one too: the key's presence says the package is installed
            $capabilities[$name] = (object) $contributor->capabilities($this->user);
        }

        return $capabilities;
    }

    private function auditPolicy(): AuditPolicyInterface
    {
        $policy = $this->scope->get(AuditPolicyInterface::class);

        return $policy instanceof AuditPolicyInterface ? $policy : throw new \LogicException('AuditPolicyInterface is not bound.');
    }

    private function actor(): ActorContext
    {
        $actor = $this->scope->get(ActorContext::class);

        return $actor instanceof ActorContext ? $actor : throw new \LogicException('ActorContext is not bound.');
    }

    private function vectorQueue(): \Kinetis\Vector\Jobs\VectorQueue
    {
        $queue = $this->scope->get(\Kinetis\Vector\Jobs\VectorQueue::class);

        return $queue instanceof \Kinetis\Vector\Jobs\VectorQueue ? $queue : throw new \LogicException('VectorQueue is not bound.');
    }

    private function impersonation(): ?ImpersonationInterface
    {
        $service = $this->scope->get(ImpersonationInterface::class);

        return $service instanceof ImpersonationInterface ? $service : null;
    }

    /** @param array<string, mixed> $document */
    private function cached(ServerRequestInterface $request, array $document, string $locale): ResponseInterface
    {
        $json = json_encode($document, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $etag = '"' . hash('xxh128', $json . '|' . $this->user->id() . '|' . $locale) . '"';

        if (in_array($etag, array_map('trim', explode(',', $request->getHeaderLine('If-None-Match'))), true)) {
            // the 304's headers replace the stored answer's: the same caching, never the middleware's no-store
            return PlainTextResponse::create('', 304, ['ETag' => $etag, 'Cache-Control' => 'private, no-cache']);
        }

        return JsonResponse::create($document, 200, ['ETag' => $etag, 'Cache-Control' => 'private, no-cache']);
    }
}
