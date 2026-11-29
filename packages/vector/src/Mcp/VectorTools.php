<?php

declare(strict_types=1);

namespace Kinetis\Vector\Mcp;

use Kinetis\Authorization\Exception\AuthorizationException;
use Kinetis\Http\CurrentUserInterface;
use Kinetis\Mcp\Attributes\McpResource;
use Kinetis\Mcp\Attributes\McpTool;
use Kinetis\McpProtocol\ToolResult;
use Kinetis\Validation\Constraints\GreaterThan;
use Kinetis\Validation\Constraints\LessThanOrEqual;
use Kinetis\Validation\Exception\ValidationException;
use Kinetis\Validation\ListOf;
use Kinetis\Validation\ObjectMap;
use Kinetis\Vector\Actions\ActionRunner;
use Kinetis\Vector\Audit\AuditBrowser;
use Kinetis\Vector\Audit\AuditFilter;
use Kinetis\Vector\Auth\VectorAccessInterface;
use Kinetis\Vector\Exception\InvalidListRequestException;
use Kinetis\Vector\Exception\VectorException;
use Kinetis\Vector\Query\AggregateRequest;
use Kinetis\Vector\Query\ListRequest;
use Kinetis\Vector\Query\ResourceService;
use Kinetis\Vector\Registry\VectorRegistry;
use Kinetis\Vector\Widgets\WidgetRunner;
use Kinetis\Vector\Write\JsonObjects;
use Kinetis\Vector\Write\RecordWriter;
use Kinetis\Vector\Write\ValueConverter;

/**
 * The admin API as MCP tools: the same services the controllers call,
 * the same policies, the same list grammar. Every tool injects
 * CurrentUserInterface, so over stdio (where no middleware runs) the
 * class cannot be built and every tool fails closed; over HTTP the
 * application's middleware in the `mcp` group identifies the caller,
 * and the access policy is asked here as the `vector` group would.
 */
final readonly class VectorTools
{
    public function __construct(
        private CurrentUserInterface $user,
        private VectorAccessInterface $access,
        private VectorRegistry $registry,
        private ResourceService $reader,
        private RecordWriter $writer,
        private ActionRunner $actions,
        private WidgetRunner $widgets,
        private ValueConverter $converter,
        private \Kinetis\Vector\Translation\LocaleResolver $locales,
        private \Kinetis\Vector\Translation\Labels $labels,
        private AuditBrowser $audit,
    ) {}

    /** @return array<string, mixed>|ToolResult */
    #[McpTool(name: 'vector_resources', description: 'List the admin resources this caller may see: slug, label and group. Call vector_describe with a slug for its fields, filters and actions')]
    public function resources(): array|ToolResult
    {
        return $this->guarded(function (): array {
            $locale = $this->locales->resolve((string) $this->user->id())['locale'];
            $resources = [];

            foreach ($this->reader->resources() as $slug => $descriptor) {
                if ($this->reader->permissions($descriptor)['viewAny']) {
                    $public = $descriptor->toArray();
                    $resources[] = ['slug' => $slug, 'label' => $public['label'], 'group' => $public['group'] ?? null];
                }
            }

            // an index to pick from: one resource's detail is vector_describe's
            return ['resources' => $this->labels->document($resources, $locale)];
        });
    }

    /** @return array<string, mixed>|ToolResult */
    #[McpTool(name: 'vector_describe', description: 'Describe one resource for reading and writing its records: each field with its type, whether a create must send it (required), whether create or update may write it (writable), its rules, choices, relation and the filter operators vector_query accepts; the actions with their dialog fields; and what this caller may do')]
    public function describe(string $resource): array|ToolResult
    {
        return $this->guarded(function () use ($resource): array {
            $descriptor = $this->reader->resource($resource);
            $permissions = $this->reader->permissions($descriptor);
            $permissions['viewAny'] || throw new AuthorizationException('This account may not view this resource.');

            // in the language this user chose in the admin, like the schema resource
            return $this->labels->document(ResourceDescription::of($descriptor, $permissions), $this->locales->resolve((string) $this->user->id())['locale']);
        });
    }

    /**
     * @param array<string, mixed> $filter field => value, or field => {op: value}
     * @param list<string> $fields the fields each row carries, besides its id; empty for every field the list shows
     * @return array<string, mixed>|ToolResult
     */
    #[McpTool(name: 'vector_query', description: 'List records of a resource with the admin list grammar: filter {field: value | {op: value}, or: [filter, ...], and: [filter, ...]}, q, sort "-field,other", page, perPage. fields ["a", "b"] makes each row carry only those fields plus its id (name a money field\'s currency field too); without it a row carries every field the list shows. A page carries total and lastPage, or, for a resource vector_describe marks withoutCount, null for both and hasMore. To total, count, average or rank records, use vector_aggregate instead of reading every page')]
    public function query(
        string $resource,
        #[ObjectMap] array $filter = [],
        string $q = '',
        string $sort = '',
        #[GreaterThan(0)] int $page = 1,
        #[GreaterThan(0), LessThanOrEqual(200)] int $perPage = 25,
        #[ListOf('string')] array $fields = [],
    ): array|ToolResult {
        return $this->guarded(function () use ($resource, $filter, $q, $sort, $page, $perPage, $fields): array {
            $descriptor = $this->reader->resource($resource);
            $projection = self::projection($fields, $descriptor->slug());
            $params = ['page' => $page, 'perPage' => $perPage, 'filter' => self::stringify($filter), 'q' => $q, 'sort' => $sort];

            if ($projection !== null) {
                // the list reads and serializes only these, and refuses one it does not publish
                $params['columns'] = implode(',', $projection);
            }

            $answer = $this->reader->list($descriptor, ListRequest::fromQueryParams($params, $descriptor, $this->converter, $descriptor->maxPerPage()));

            return $projection === null ? $answer : self::projected($answer, [$descriptor->primaryKeyField(), ...$projection]);
        });
    }

    /**
     * @param array<string, mixed> $filter field => value, or field => {op: value}: vector_query's grammar
     * @param list<array<string, mixed>> $groupBy
     * @param list<array<string, mixed>> $metrics
     * @return array<string, mixed>|ToolResult
     */
    #[McpTool(name: 'vector_aggregate', description: 'Totals, counts, averages, minimums and maximums of a resource\'s records, computed by the database over every record the filter and q match (vector_query\'s grammar), optionally grouped. groupBy: 0 to 3 of {field, bucket?}: a choice, boolean, text or number field, a belongsTo (its key is {id, label}), or a date/datetime with bucket day|week|month|quarter|year (its key is the bucket\'s first day, YYYY-MM-DD, UTC). metrics: 1 to 6 of {fn: count|sum|avg|min|max, field?}: count takes no field, sum and avg a number or money field, min and max a number, money or date field; a metric\'s key is "count" or fn_field, such as sum_totalCents. sort: one metric key or group field, "-" first for descending (default: the first metric, descending). limit: groups returned, 1 to 100 (default 25); groupCount counts them all. Money is in minor units; a money field priced per record in a currency field is grouped by that currency too, so amounts in different currencies are never added together')]
    public function aggregate(
        string $resource,
        #[ListOf(AggregateMetric::class)] array $metrics,
        #[ListOf(AggregateGroup::class)] array $groupBy = [],
        #[ObjectMap] array $filter = [],
        string $q = '',
        string $sort = '',
        #[GreaterThan(0), LessThanOrEqual(AggregateRequest::MAX_LIMIT)] int $limit = AggregateRequest::DEFAULT_LIMIT,
    ): array|ToolResult {
        return $this->guarded(function () use ($resource, $metrics, $groupBy, $filter, $q, $sort, $limit): array {
            $descriptor = $this->reader->resource($resource);
            $this->reader->authorizeViewAny($descriptor);
            // the rows a list of this filter and q would show: the same grammar, read the same way
            $request = ListRequest::fromSelection(['filter' => self::stringify($filter), 'q' => $q], $descriptor, $this->converter);

            return $this->reader->aggregate($descriptor, $request, AggregateRequest::fromArguments($groupBy, $metrics, $sort, $limit, $descriptor));
        });
    }

    /** @return array<string, mixed>|ToolResult */
    #[McpTool(name: 'vector_get', description: 'Read one record of a resource by id, with its permissions')]
    public function get(string $resource, string $id): array|ToolResult
    {
        return $this->guarded(function () use ($resource, $id): array {
            $descriptor = $this->reader->resource($resource);
            $record = $this->reader->show($descriptor, $id);

            return ['data' => $record, 'permissions' => $this->reader->recordPermissions($descriptor, $record)];
        });
    }

    /**
     * @param array<string, mixed> $values field => value
     * @return array<string, mixed>|ToolResult
     */
    #[McpTool(name: 'vector_create', description: 'Create a record from values {field: value}, validated like the admin form')]
    public function create(string $resource, #[ObjectMap(keepObjects: true)] array $values): array|ToolResult
    {
        return $this->guarded(function () use ($resource, $values): array {
            $descriptor = $this->reader->resource($resource);

            return ['data' => $this->writer->create($descriptor, JsonObjects::keep($descriptor->fields(), $values, $this->reader->repeaterRowFields($descriptor)))];
        });
    }

    /**
     * @param array<string, mixed> $values field => value, only the fields to change
     * @return array<string, mixed>|ToolResult
     */
    #[McpTool(name: 'vector_update', description: 'Update the fields in values {field: value} of a record; pass the version you read to refuse a stale write')]
    public function update(string $resource, string $id, #[ObjectMap(keepObjects: true)] array $values, string $version = ''): array|ToolResult
    {
        return $this->guarded(function () use ($resource, $id, $values, $version): array {
            $descriptor = $this->reader->resource($resource);

            return ['data' => $this->writer->update($descriptor, $id, JsonObjects::keep($descriptor->fields(), $values, $this->reader->repeaterRowFields($descriptor)), $version === '' ? null : $version)];
        });
    }

    /** @return array<string, mixed>|ToolResult */
    #[McpTool(name: 'vector_delete', description: 'Delete a record: into the trash on a soft-deleting resource unless force is true')]
    public function delete(string $resource, string $id, bool $force = false): array|ToolResult
    {
        return $this->guarded(function () use ($resource, $id, $force): array {
            $this->writer->delete($this->reader->resource($resource), $id, $force);

            return ['deleted' => $id];
        });
    }

    /**
     * @param list<string> $ids
     * @param array<string, mixed> $values the action dialog's field => value, JSON objects as stdClass;
     *                                     FieldInput keeps them for a Json or KeyValue input only
     * @return array<string, mixed>|ToolResult
     */
    #[McpTool(name: 'vector_run_action', description: 'Run a resource action on record ids (empty for a standalone action) with its dialog values {field: value}')]
    public function runAction(string $resource, string $action, #[\Kinetis\Validation\ListOf('string')] array $ids = [], #[ObjectMap(keepObjects: true)] array $values = []): array|ToolResult
    {
        return $this->guarded(function () use ($resource, $action, $ids, $values): array {
            $response = $this->actions->run($this->reader->resource($resource), $action, ['ids' => $ids, 'fields' => $values]);

            if ($response->type === 'download') {
                // a file is bytes, and a tool result is JSON text: base64 carries a workbook as well as a CSV
                return ['type' => 'download', 'filename' => $response->filename, 'contentType' => $response->contentType, 'encoding' => 'base64', 'contents' => base64_encode((string) $response->contents)];
            }

            return $response->toArray();
        });
    }

    /** @return array<string, mixed>|ToolResult */
    #[McpTool(name: 'vector_widget', description: 'Compute a dashboard widget (dashboard + widget) or a resource widget (resource + widget) for a range such as 30d')]
    public function widget(string $widget, string $dashboard = '', string $resource = '', string $range = ''): array|ToolResult
    {
        $range = $range === '' ? null : $range;
        $dashboard = $dashboard === '' ? 'main' : $dashboard;

        return $this->guarded(fn (): array => $resource !== ''
            ? $this->resourceWidget($widget, $resource, $range)
            : $this->dashboardWidget($widget, $dashboard, $range));
    }

    /**
     * The audit across resources, read only: GET /vector/audit's page, with
     * the same gate, record check and redaction (AuditBrowser).
     *
     * @return array<string, mixed>|ToolResult
     */
    #[McpTool(name: 'vector_audit', description: 'Read the audit, newest first: who changed what and when, across the resources this caller may list. Read only. Filters, all optional: resource (a slug), record (a record id, with resource), event (create, update, delete, restore, forceDelete, revert, attach, detach or action:<name>; several comma-separated), actor (a user id), impersonated (true for changes made while impersonating), origin (the channel, such as assistant), from and to (YYYY-MM-DD or an ISO 8601 date and time, both included). Each entry carries its resource, recordId, event, changes ({field: {from, to}}, or every value on a create), actorId, actorName, impersonatorId, impersonatorName, origin, createdAt and linked (false once the record no longer exists). Pass a page\'s nextCursor as cursor for the next; null means there is no more')]
    public function audit(
        string $resource = '',
        string $record = '',
        string $event = '',
        string $actor = '',
        bool $impersonated = false,
        string $origin = '',
        string $from = '',
        string $to = '',
        string $cursor = '',
        #[GreaterThan(0), LessThanOrEqual(AuditBrowser::PER_PAGE)] int $limit = AuditBrowser::PER_PAGE,
    ): array|ToolResult {
        return $this->guarded(function () use ($resource, $record, $event, $actor, $impersonated, $origin, $from, $to, $cursor, $limit): array {
            // refused before the filters are read, as the endpoint refuses
            $this->audit->available() || throw new AuthorizationException('This account may not browse the audit.');
            $filter = AuditFilter::fromArray(compact('resource', 'record', 'event', 'actor', 'impersonated', 'origin', 'from', 'to', 'cursor'));

            return $this->audit->page($filter, $limit);
        });
    }

    /** @return array<string, mixed> */
    private function resourceWidget(string $widget, string $resource, ?string $range): array
    {
        $descriptor = $this->reader->resource($resource);
        $this->reader->permissions($descriptor)['viewAny'] || throw new AuthorizationException('This account may not view this resource.');
        $compiled = $descriptor->widget($widget) ?? throw WidgetRunner::notFound($widget);

        return ['data' => $this->widgets->run($compiled, $range, "resources/{$resource}")];
    }

    /** @return array<string, mixed> */
    private function dashboardWidget(string $widget, string $dashboard, ?string $range): array
    {
        $page = $this->registry->dashboard($dashboard);

        if (!$this->widgets->dashboardVisible($page)) {
            throw new AuthorizationException('This dashboard is not available to this account.');
        }

        foreach ($page['widgets'] as $compiled) {
            if ($compiled['name'] === $widget) {
                return ['data' => $this->widgets->run($compiled, $range, "dashboards/{$page['name']}")];
            }
        }

        throw WidgetRunner::notFound($widget);
    }

    /** @return array<string, mixed> */
    #[McpResource(uri: 'vector://schema', name: 'vector-schema', description: 'The admin descriptor: every resource, field, action and dashboard', mimeType: 'application/json')]
    public function schema(): array
    {
        if (!$this->access->canAccessVector($this->user)) {
            return ['error' => 'This account has no access to the admin.'];
        }

        $resources = [];

        foreach ($this->reader->resources() as $slug => $descriptor) {
            if ($this->reader->permissions($descriptor)['viewAny']) {
                $resources[$slug] = $descriptor->toArray();
                // only the actions this user may run, as GET /vector/schema publishes them
                $runnable = $this->reader->visibleActions($descriptor, null);
                $resources[$slug]['actions'] = array_values(array_filter($resources[$slug]['actions'], static fn (array $a): bool => in_array($a['name'], $runnable, true)));
            }
        }

        // in the language this user chose in the admin, else the default
        $locale = $this->locales->resolve((string) $this->user->id())['locale'];

        $dashboards = array_keys(array_filter($this->registry->dashboards(), $this->widgets->dashboardVisible(...)));

        return ['version' => $this->registry->toArray()['version'], 'locale' => $locale, 'resources' => $this->labels->document($resources, $locale), 'dashboards' => $dashboards];
    }

    /**
     * Runs a tool body under the access policy, turning every refusal
     * Vector or the framework expresses into a tool error the agent can
     * read, and nothing else.
     *
     * @param \Closure(): array<string, mixed> $body
     * @return array<string, mixed>|ToolResult
     */
    private function guarded(\Closure $body): array|ToolResult
    {
        if (!$this->access->canAccessVector($this->user)) {
            return ToolResult::error('This account has no access to the admin.');
        }

        try {
            return $body();
        } catch (AuthorizationException $e) {
            return ToolResult::error($e->getMessage());
        } catch (VectorException $e) {
            return ToolResult::error($e->getMessage());
        } catch (ValidationException $e) {
            return ToolResult::error(json_encode(['errors' => array_map(static fn (\Kinetis\Validation\Violation $v): array => ['path' => $v->path, 'code' => $v->code, 'message' => $v->message], $e->violations)], JSON_THROW_ON_ERROR));
        }
    }

    /**
     * The field names a projection asks for, once each, or null for none.
     *
     * @param array<array-key, mixed> $fields
     * @return list<string>|null
     */
    private static function projection(array $fields, string $slug): ?array
    {
        $names = [];

        foreach ($fields as $name) {
            if (!is_string($name) || trim($name) === '' || str_contains($name, ',')) {
                throw new InvalidListRequestException("fields must name fields of {$slug}.");
            }

            $names[] = trim($name);
        }

        return $names === [] ? null : array_values(array_unique($names));
    }

    /**
     * A page whose rows carry only $keep, and the markers a row always
     * carries (`_version`, `_trashed`): what a list adds for a field's
     * display (a computed value's sources, a money field's currency) goes.
     *
     * @param array<string, mixed> $page
     * @param list<string> $keep
     * @return array<string, mixed>
     */
    private static function projected(array $page, array $keep): array
    {
        $kept = array_flip([...$keep, '_version', '_trashed']);
        $rows = is_array($page['data'] ?? null) ? $page['data'] : [];
        $page['data'] = array_map(static fn (mixed $row): mixed => is_array($row) ? array_intersect_key($row, $kept) : $row, $rows);

        return $page;
    }

    /**
     * Filter values as the list grammar reads them from a query string: text.
     *
     * @param array<string, mixed> $filter
     * @return array<string, mixed>
     */
    private static function stringify(array $filter): array
    {
        $out = [];

        foreach ($filter as $field => $spec) {
            if (in_array($field, ['or', 'and'], true) && is_array($spec)) {
                $out[$field] = array_map(static fn (mixed $child): array => self::stringify(is_array($child) ? $child : []), array_values($spec));
            } elseif (is_array($spec)) {
                $out[$field] = self::stringifyOperators($spec);
            } else {
                $out[$field] = is_scalar($spec) ? (string) $spec : '';
            }
        }

        return $out;
    }

    /**
     * One field's `{op: value}`, each value as text; a list joined with commas.
     *
     * @param array<array-key, mixed> $spec
     * @return array<array-key, string>
     */
    private static function stringifyOperators(array $spec): array
    {
        $ops = [];

        foreach ($spec as $op => $value) {
            $ops[$op] = is_array($value) ? implode(',', array_map(self::text(...), $value)) : self::text($value);
        }

        return $ops;
    }

    private static function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
