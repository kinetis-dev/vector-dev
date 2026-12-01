<?php

declare(strict_types=1);

namespace Kinetis\Vector\Audit;

use Kinetis\Container\RequestScope;
use Kinetis\Vector\Auth\ActorContext;
use Kinetis\Vector\Exception\ForbiddenOperationException;
use Kinetis\Vector\Http\VisibleResources;
use Kinetis\Vector\Query\ResourceService;
use Kinetis\Vector\Registry\ResourceDescriptor;
use Kinetis\Vector\Store\AuditStore;
use Kinetis\Vector\VectorResource;

/**
 * The audit across resources, as one viewer may see it: what GET
 * /vector/audit answers and the `vector_audit` MCP tool reads, so the
 * gate, the record check and the redaction are decided here once.
 *
 * - The gate: AuditPolicyInterface::view(), off unless the application
 *   grants it. Refused, page() throws and available() is false.
 * - Resources: only rows of resources this viewer may list are read
 *   (in the statement itself), so naming another resource in the filter
 *   finds nothing rather than an error that would tell it exists.
 * - Records: on each page, one check per resource of the records its
 *   rows name (ResourceService::sighted()): a row of a record kept from
 *   this viewer (out of the resource's scope(), or refused by its
 *   policy's `view`) is dropped; a row of a record that no longer exists
 *   is kept, with `linked` false. A gone record can no longer be checked
 *   against scope(), so when its resource overrides scope() the row is
 *   kept without its values (changes empty): who, what event, when and
 *   which record id, never another tenant's field values.
 * - Fields: each entry's changes keep only the fields this viewer sees
 *   on that resource, and never a password field (changes()), the rule
 *   a record's own audit follows too.
 * - Rows of no resource (a feature's own, such as the queue dashboard's
 *   `vector-queues`) are shown only where the AuditSourceInterface
 *   registered for that name in AuditSources lets this viewer see them,
 *   as they were recorded (`linked` false); under a name nothing is
 *   registered for, never.
 *
 * Paging runs on `id`, newest first, PER_PAGE entries a page. When the
 * record check drops rows, up to EXTRA_FETCHES more reads fill the page;
 * a page can still come back short, and its `nextCursor` then goes on
 * after the last row read. `nextCursor` is null once nothing is left.
 * Built per request: the viewer is this request's.
 */
final readonly class AuditBrowser
{
    public const int PER_PAGE = 50;

    public const int EXTRA_FETCHES = 3;

    /** Field types an audit entry never shows, whatever the viewer may see. */
    private const array NEVER = ['password'];

    public function __construct(
        private AuditPolicyInterface $policy,
        private ActorContext $actor,
        private ResourceService $resources,
        private VisibleResources $visible,
        private AuditStore $store,
        private ActorLabels $labels,
        private AuditSources $sources,
        private RequestScope $scope,
    ) {}

    /** Whether this viewer may browse the audit at all. */
    public function available(): bool
    {
        return $this->policy->view($this->actor);
    }

    /**
     * One page of entries newest first, each with `actorName` and
     * `impersonatorName` and whether its record can be linked to.
     *
     * @return array{data: list<array<string, mixed>>, nextCursor: int|null}
     * @throws ForbiddenOperationException when this viewer may not browse the audit
     */
    public function page(AuditFilter $filter, int $limit = self::PER_PAGE): array
    {
        if (!$this->available()) {
            throw new ForbiddenOperationException('This account may not browse the audit.');
        }

        $seen = $this->seen();
        $names = array_keys($seen);
        $names = $filter->resources === [] ? $names : array_values(array_intersect($filter->resources, $names));
        $rows = [];
        $cursor = $filter->cursor;
        $more = $names !== [];
        // whether each resource narrows its rows with scope(), answered once a page
        $scoped = [];

        for ($read = 0; $more && $read <= self::EXTRA_FETCHES && count($rows) < $limit; $read++) {
            $wanted = $limit - count($rows);
            $batch = $this->store->browse($names, $filter->after($cursor), $wanted);
            $more = count($batch) === $wanted;
            $cursor = $batch === [] ? $cursor : $batch[array_key_last($batch)]['id'];
            $rows = [...$rows, ...$this->shown($batch, $seen, $scoped)];
        }

        return ['data' => $this->labels->label($rows), 'nextCursor' => $more ? $cursor : null];
    }

    /**
     * An entry's changes as a viewer of $visible (the resource as they
     * see it) may be shown them: only its fields, never a password.
     *
     * @param array<string, mixed> $changes
     * @return array<string, mixed>
     */
    public static function changes(ResourceDescriptor $visible, array $changes): array
    {
        $fields = array_filter($visible->fields(), static fn (array $field): bool => !in_array($field['type'] ?? null, self::NEVER, true));

        return array_intersect_key($changes, $fields);
    }

    /**
     * Every name whose rows this viewer may see: each resource they may
     * list, as they see it, and each audit source that lets them, null.
     *
     * @return array<string, ResourceDescriptor|null>
     */
    private function seen(): array
    {
        $seen = array_map(static fn (array $entry): ResourceDescriptor => $entry['descriptor'], $this->visible->all());

        foreach ($this->sources->all() as $name => $class) {
            if (array_key_exists($name, $seen) || $this->resources->registry()->has($name)) {
                continue;
            }

            $source = $this->scope->get($class);

            if ($source instanceof AuditSourceInterface && $source->visible($this->actor)) {
                $seen[$name] = null;
            }
        }

        return $seen;
    }

    /**
     * The rows of $batch this viewer may be shown, redacted, in order.
     *
     * @param list<array{id: int, resource: string, recordId: string, changes: array<string, mixed>}&array<string, mixed>> $batch
     * @param array<string, ResourceDescriptor|null> $seen
     * @param array<string, bool> $scoped whether a resource overrides scope(), filled as asked
     * @return list<array<string, mixed>>
     */
    private function shown(array $batch, array $seen, array &$scoped): array
    {
        $ids = [];

        foreach ($batch as $row) {
            $ids[$row['resource']][] = $row['recordId'];
        }

        $sighted = [];

        foreach ($ids as $name => $recordIds) {
            $descriptor = $seen[$name] ?? null;
            $sighted[$name] = $descriptor === null ? null : $this->resources->sighted($descriptor, $recordIds);
        }

        $shown = [];

        foreach ($batch as $row) {
            if (!array_key_exists($row['resource'], $seen)) {
                continue;
            }

            $descriptor = $seen[$row['resource']];
            $check = $sighted[$row['resource']] ?? null;

            if ($descriptor === null || $check === null) {
                // an audit source's own row, as recorded
                $shown[] = [...$row, 'linked' => false];

                continue;
            }

            $kept = self::checked($row, $descriptor, $check, $scoped);

            if ($kept !== null) {
                $shown[] = $kept;
            }
        }

        return $shown;
    }

    /**
     * $row as shown once its record is checked: redacted and linked while
     * the record is visible, unlinked once it is gone, null when the
     * viewer may not see it.
     *
     * @param array{id: int, resource: string, recordId: string, changes: array<string, mixed>}&array<string, mixed> $row
     * @param array{visible: list<string>, gone: list<string>} $check
     * @param array<string, bool> $scoped whether a resource overrides scope(), filled as asked
     * @return array<string, mixed>|null
     */
    private static function checked(array $row, ResourceDescriptor $descriptor, array $check, array &$scoped): ?array
    {
        if (in_array($row['recordId'], $check['visible'], true)) {
            $row['changes'] = self::changes($descriptor, $row['changes']);

            return [...$row, 'linked' => true];
        }

        if (!in_array($row['recordId'], $check['gone'], true)) {
            return null;
        }

        $scoped[$row['resource']] ??= self::overridesScope($descriptor);

        // a scoped resource's gone record may have been another tenant's: its values stay out
        $row['changes'] = $scoped[$row['resource']] ? [] : self::changes($descriptor, $row['changes']);

        return [...$row, 'linked' => false];
    }

    /**
     * Whether $resource narrows its rows by viewer (its class declares its
     * own scope()). A gone record can no longer be checked against that
     * scope, so a scoped resource's gone entries are shown without values.
     */
    private static function overridesScope(ResourceDescriptor $resource): bool
    {
        return new \ReflectionMethod($resource->resourceClass(), 'scope')->getDeclaringClass()->getName() !== VectorResource::class;
    }
}
