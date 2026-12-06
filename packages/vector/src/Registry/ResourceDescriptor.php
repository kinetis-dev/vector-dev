<?php

declare(strict_types=1);

namespace Kinetis\Vector\Registry;

use Kinetis\Vector\VectorResource;

/**
 * Typed, read-only access to one compiled resource. Holds the array the
 * compiler produced and nothing else.
 */
final readonly class ResourceDescriptor
{
    /** @var array<string, array<string, mixed>> field name => compiled field */
    private array $fields;

    /** @param array<string, mixed> $data */
    public function __construct(private array $data)
    {
        $fields = [];

        foreach ($data['fields'] as $field) {
            $fields[$field['name']] = $field;
        }

        $this->fields = $fields;
    }

    /**
     * The application's default currency (VECTOR_CURRENCY) given to each
     * currency field that has no default of its own and allows it.
     */
    public function withDefaultCurrency(?string $currency): self
    {
        if ($currency === null) {
            return $this;
        }

        $data = $this->data;
        $changed = false;

        foreach ($data['fields'] as $index => $field) {
            if ($field['type'] === 'currency' && $field['hasDefault'] !== true && in_array($currency, array_column($field['options'], 'value'), true)) {
                $data['fields'][$index]['default'] = $currency;
                $data['fields'][$index]['hasDefault'] = true;
                $changed = true;
            }
        }

        return $changed ? new self($data) : $this;
    }

    /**
     * This resource as a user who may not see $hidden sees it: those
     * fields leave the field list and every plan that names them (list
     * and show columns, sort, grouping, search, summaries), so nothing
     * downstream can read, filter or write them. The primary key cannot
     * be hidden. A hidden title falls back to the primary key, and a
     * hidden field a new entity requires makes creation impossible for
     * this user.
     *
     * @param list<string> $hidden
     */
    public function withoutFields(array $hidden): self
    {
        $hidden = array_values(array_diff(array_intersect($hidden, array_keys($this->fields)), [$this->primaryKeyField()]));

        if ($hidden === []) {
            return $this;
        }

        // a field computed from, conditional on or depending on a hidden field would show or bypass it: it goes too
        $hidden = $this->withDependents($hidden);
        // and a hidden flag group's flags with it, `group.key` in a sort or a column list
        // (an embedded value's column is a field of its own, named by its path)
        $gone = static fn (string $name): bool => in_array($name, $hidden, true) || in_array(explode('.', $name, 2)[0], $hidden, true);

        $keep = static fn (array $names): array => array_values(array_diff($names, $hidden));
        $data = $this->data;
        $data['fields'] = array_values(array_filter($data['fields'], static fn (array $field): bool => !in_array($field['name'], $hidden, true)));
        $data['columns'] = array_filter($data['columns'], static fn (string $name): bool => !$gone($name), ARRAY_FILTER_USE_KEY);
        $data['searchColumns'] = array_diff_key($data['searchColumns'], array_flip($hidden));
        $data['searchRelations'] = array_diff_key($data['searchRelations'] ?? [], array_flip($hidden));

        // MySQL matches only the exact column list of an index: without one of its fields, the rest fall back to LIKE
        if (isset($data['fullText']) && array_intersect_key($data['fullText']['columns'], array_flip($hidden)) !== []) {
            $data['searchColumns'] += array_diff_key($data['fullText']['columns'], array_flip($hidden));
            unset($data['fullText']);
        }

        $data['summaryPlan'] = array_diff_key($data['summaryPlan'], array_flip($hidden));
        $data['table_view']['columns'] = $keep($data['table_view']['columns']);
        $data['table_view']['extra'] = $keep($data['table_view']['extra']);
        $data['table_view']['search'] = $keep($data['table_view']['search']);
        $data['table_view']['groupable'] = $keep($data['table_view']['groupable']);
        $data['table_view']['summaries'] = $keep($data['table_view']['summaries']);
        $data['table_view']['defaultSort'] = array_values(array_filter($data['table_view']['defaultSort'], static fn (array $sort): bool => !$gone($sort['field'])));
        $data['show_view']['fields'] = $keep($data['show_view']['fields']);
        $data['show_view']['extra'] = $keep($data['show_view']['extra']);

        // the layout loses the hidden fields, and a section or tab they leave empty
        if (($data['layout'] ?? null) !== null) {
            $visible = static fn (string $name): bool => !in_array($name, $hidden, true);
            $data['layout'] = [
                'form' => LayoutCompiler::prune($data['layout']['form'], $visible),
                'show' => LayoutCompiler::prune($data['layout']['show'], $visible),
            ];
        }
        $data['globallySearchable'] = $data['globallySearchable'] && ($data['searchColumns'] !== [] || $data['searchRelations'] !== [] || isset($data['fullText']));
        $data['searchResult'] = array_map(static fn (?string $field): ?string => in_array($field, $hidden, true) ? null : $field, $data['searchResult']);

        if (in_array($data['titleField'], $hidden, true)) {
            $data['titleField'] = $this->primaryKeyField();
        }

        $data = ListModeCompiler::without($data, $hidden, $data['titleField']);

        $data['creation'] = self::creationWithout($data, [...$hidden, ...$this->flagsOf($hidden)]);

        return new self($data);
    }

    /**
     * The properties the columns-mode flag groups and the date ranges among $names write.
     *
     * @param list<string> $names
     * @return list<string>
     */
    private function flagsOf(array $names): array
    {
        $flags = [];

        foreach ($names as $name) {
            $flags = [...$flags, ...ResourceCompiler::writtenProperties($this->fields[$name])];
        }

        return $flags;
    }

    /**
     * The hidden fields plus every field that reads one of them: computed
     * from it, shown, required or disabled by a condition on it, or a
     * belongsTo whose choices depend on it. A condition on a field the
     * user cannot see would evaluate against nothing: a value dropped,
     * a required check skipped, a locked field left editable. Repeated
     * until nothing more goes, as a dependent may itself be read.
     *
     * @param list<string> $hidden
     * @return list<string>
     */
    private function withDependents(array $hidden): array
    {
        do {
            $before = count($hidden);

            foreach ($this->fields as $name => $field) {
                if (!in_array($name, $hidden, true) && array_intersect(self::reads($field), $hidden) !== []) {
                    $hidden[] = $name;
                }
            }
        } while (count($hidden) > $before);

        return $hidden;
    }

    /**
     * The fields $field reads besides its own value.
     *
     * @param array<string, mixed> $field
     * @return list<string>
     */
    private static function reads(array $field): array
    {
        $reads = $field['computed']['from'] ?? [];

        foreach ($field['conditions'] ?? [] as $conditions) {
            foreach ($conditions as $condition) {
                $reads[] = $condition['field'];
            }
        }

        if (isset($field['relation']['dependsOn']['field'])) {
            $reads[] = $field['relation']['dependsOn']['field'];
        }

        return $reads;
    }

    /**
     * Creation as a user who may not see $hidden: impossible once a hidden
     * field is one a new entity requires.
     *
     * @param array<string, mixed> $data
     * @param list<string> $hidden
     * @return array{possible: bool, reason: string|null}
     */
    private static function creationWithout(array $data, array $hidden): array
    {
        if ($data['creation']['possible'] !== true) {
            return $data['creation'];
        }

        foreach ($hidden as $name) {
            $property = $data['entityProperties'][$name] ?? null;
            $required = $property !== null && in_array($property['kind'], ['column', 'belongsTo'], true) && $property['nullable'] !== true && $property['hasDefault'] !== true
                && !in_array($name, $data['timestamps'], true);

            if ($required) {
                return ['possible' => false, 'reason' => "creating a record needs the \"{$name}\" field, which this account cannot see"];
            }
        }

        return $data['creation'];
    }

    public function slug(): string
    {
        return $this->data['slug'];
    }

    /** @return class-string */
    public function entityClass(): string
    {
        return $this->data['entity'];
    }

    /**
     * Every property of the entity, administered or not.
     *
     * An embedded value's columns are listed by their path
     * (`price.amount`), with the `embedded` value they belong to; a
     * property the entity declares readonly is marked `readonly`.
     *
     * @return array<string, array{kind: string, nullable: bool, hasDefault: bool, type: string|null, owned?: bool, embedded?: string, readonly?: bool}>
     */
    public function entityProperties(): array
    {
        return $this->data['entityProperties'];
    }

    /**
     * The entity's #[Embedded] values, outermost first, each by its path:
     * its #[Embeddable] class, whether it may be null, and whether the
     * entity property holding it (the outermost one's) is readonly.
     *
     * @return list<array{name: string, class: class-string, nullable: bool, readonly: bool}>
     */
    public function embeddeds(): array
    {
        return $this->data['embeddeds'] ?? [];
    }

    /** @return array{possible: bool, reason: string|null} */
    public function creation(): array
    {
        return $this->data['creation'];
    }

    /**
     * Whether a record can be changed once created, and why not: an
     * entity whose every mapped property is readonly (a readonly class
     * among them) has no update, bulk edit or inline edit to offer.
     *
     * @return array{possible: bool, reason: string|null}
     */
    public function updating(): array
    {
        return $this->data['updating'] ?? ['possible' => true, 'reason' => null];
    }

    /** @return array{created: string|null, updated: string|null} */
    public function timestamps(): array
    {
        return $this->data['timestamps'];
    }

    /** The optimistic-lock column, read with every record as `_version`. */
    public function versionColumn(): ?string
    {
        return $this->data['versionColumn'] ?? null;
    }

    public function versionField(): ?string
    {
        return $this->data['version'];
    }

    /**
     * The owned inverse relationships a delete must load first.
     *
     * @return list<string>
     */
    public function ownedRelations(): array
    {
        return $this->data['ownedRelations'];
    }

    /** @return array{field: string, column: string}|null */
    public function softDelete(): ?array
    {
        return $this->data['softDelete'];
    }

    /** @return array<string, string> field name => column, for every field search matches with LIKE */
    public function searchColumns(): array
    {
        return $this->data['searchColumns'];
    }

    /**
     * The searchable belongsTo fields: search matches the related
     * record's title through the foreign key column.
     *
     * @return array<string, array{column: string, resource: string}> field name => foreign key column and target slug
     */
    public function searchRelations(): array
    {
        return $this->data['searchRelations'] ?? [];
    }

    /** @return array{columns: array<string, string>, config: string}|null the columns search matches through the full-text index */
    public function fullText(): ?array
    {
        return $this->data['fullText'] ?? null;
    }

    /** Whether `q` applies: the resource has a searchable field, a searchable relation or a full-text index. */
    public function searchable(): bool
    {
        return $this->searchColumns() !== [] || $this->searchRelations() !== [] || $this->fullText() !== null;
    }

    /** @return array<string, array{function: string, column: string}> */
    public function summaryPlan(): array
    {
        return $this->data['summaryPlan'];
    }

    /** @return list<string> */
    public function groupable(): array
    {
        return $this->data['table_view']['groupable'];
    }

    /** @return array{filter: array<string, mixed>, color: string, label: string|null}|null the menu badge */
    public function badge(): ?array
    {
        return $this->data['badge'];
    }

    /** @return array{subtitle: string|null, image: string|null} the fields a global search result shows */
    public function searchResult(): array
    {
        return $this->data['searchResult'];
    }

    public function globallySearchable(): bool
    {
        return $this->data['globallySearchable'];
    }

    public function exportLimit(): int
    {
        return $this->data['table_view']['exportLimit'];
    }

    public function exportQueueLimit(): int
    {
        return $this->data['table_view']['exportQueueLimit'];
    }

    public function bulkLimit(): int
    {
        return $this->data['table_view']['bulkLimit'];
    }

    /**
     * How the form and the show page group the fields, or null when the
     * resource declared no sections, tabs or spans.
     *
     * @return array{form: list<array<string, mixed>>, show: list<array<string, mixed>>}|null
     */
    public function layout(): ?array
    {
        return $this->data['layout'] ?? null;
    }

    public function replicable(): bool
    {
        return $this->data['replicable'] ?? true;
    }

    /** @return list<array<string, mixed>> */
    public function actions(): array
    {
        return $this->data['actions'];
    }

    /** @return array<string, mixed>|null */
    public function action(string $name): ?array
    {
        foreach ($this->data['actions'] as $action) {
            if ($action['name'] === $name) {
                return $action;
            }
        }

        return null;
    }

    /** @return list<array<string, mixed>> */
    public function widgets(): array
    {
        return $this->data['widgets'];
    }

    /** @return array<string, mixed>|null */
    public function widget(string $name): ?array
    {
        foreach ($this->data['widgets'] as $widget) {
            if ($widget['name'] === $name) {
                return $widget;
            }
        }

        return null;
    }

    public function labelSingular(): string
    {
        return $this->data['labelSingular'];
    }

    /** The connection the entity lives on, as its #[Entity] names it: `default` unless another. */
    public function connection(): string
    {
        return $this->data['connection'];
    }

    /** @return class-string<VectorResource> */
    public function resourceClass(): string
    {
        return $this->data['class'];
    }

    public function label(): string
    {
        return $this->data['label'];
    }

    public function table(): string
    {
        return $this->data['table'];
    }

    public function primaryKeyField(): string
    {
        return $this->data['primaryKey']['field'];
    }

    public function primaryKeyColumn(): string
    {
        return $this->data['primaryKey']['column'];
    }

    public function primaryKeyType(): string
    {
        return $this->data['primaryKey']['type'];
    }

    /**
     * The converter of an identifier the entity holds as a value object,
     * whose key is the column value toDatabase() writes; null otherwise.
     *
     * @return class-string<\Kinetis\Orm\Converter<object>>|null
     */
    public function primaryKeyConverter(): ?string
    {
        return $this->data['primaryKey']['converter'] ?? null;
    }

    public function titleField(): string
    {
        return $this->data['titleField'];
    }

    public function titleColumn(): string
    {
        return $this->data['columns'][$this->data['titleField']];
    }

    /**
     * The computed fields among $names, with the resource method computing each.
     *
     * @param list<string> $names
     * @return array<string, string> field name => method
     */
    public function computedMethods(array $names): array
    {
        $methods = [];

        foreach ($names as $name) {
            $method = $this->fields[$name]['computed']['method'] ?? null;

            if (is_string($method)) {
                $methods[$name] = $method;
            }
        }

        return $methods;
    }

    /** @return array<string, array<string, mixed>> */
    public function fields(): array
    {
        return $this->fields;
    }

    /** @return array<string, mixed>|null */
    public function field(string $name): ?array
    {
        return $this->fields[$name] ?? null;
    }

    /**
     * A flag of a columns-mode flag group, `group.key`, as the boolean
     * field a filter or a sort reads; null for any other name.
     *
     * @return array<string, mixed>|null
     */
    public function flag(string $name): ?array
    {
        return ResourceCompiler::flagOf($this->fields, $name);
    }

    /** @return array<string, string> field name => column, for every column-mapped field */
    public function columns(): array
    {
        return $this->data['columns'];
    }

    /**
     * The fields a list serializes: the displayed columns plus the ones
     * their display depends on.
     *
     * @return list<string>
     */
    public function indexFields(): array
    {
        /** @var list<string> */
        return [...$this->data['table_view']['columns'], ...$this->data['table_view']['extra']];
    }

    /** @return list<string> */
    public function showFields(): array
    {
        /** @var list<string> */
        return [...$this->data['show_view']['fields'], ...$this->data['show_view']['extra']];
    }

    /** @return list<array{field: string, order: 'asc'|'desc'}> */
    public function defaultSort(): array
    {
        return $this->data['table_view']['defaultSort'];
    }

    public function perPage(): int
    {
        return $this->data['table_view']['perPage'];
    }

    public function maxPerPage(): int
    {
        return $this->data['table_view']['maxPerPage'];
    }

    /** Whether an offset page skips the COUNT: `total` and `lastPage` null, `hasMore` instead. */
    public function withoutCount(): bool
    {
        return $this->data['table_view']['withoutCount'] ?? false;
    }

    /** Whether the admin pages the list by cursor rather than by page number. */
    public function cursorPaging(): bool
    {
        return $this->data['table_view']['cursorPaging'] ?? false;
    }

    /**
     * The resource's metadata bag, as #[Resource(meta: ...)] declared it;
     * Vector never reads it.
     *
     * @return array<string, mixed>
     */
    public function meta(): array
    {
        return $this->data['meta'] ?? [];
    }

    /**
     * How the admin may show this resource's list: always the table, and
     * the calendar and the board the resource declares.
     *
     * @return list<string>
     */
    public function listModes(): array
    {
        return array_keys(array_filter(['table' => true, 'calendar' => ($this->data['calendar'] ?? null) !== null, 'board' => ($this->data['board'] ?? null) !== null]));
    }

    /** @return class-string<\Kinetis\Vector\Auth\ResourcePolicyInterface>|null */
    public function policy(): ?string
    {
        return $this->data['policy'];
    }

    /**
     * The descriptor as published to clients: the compiled array without the class names.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $public = $this->data;
        unset($public['class'], $public['entity'], $public['connection'], $public['columns'], $public['versionColumn'], $public['policy'], $public['entityProperties'], $public['timestamps'], $public['ownedRelations'], $public['searchColumns'], $public['searchRelations'], $public['fullText'], $public['summaryPlan'], $public['embeddeds'], $public['updating']);
        $public['primaryKey'] = ['field' => $public['primaryKey']['field'], 'type' => $public['primaryKey']['type']];
        $public['softDelete'] = $public['softDelete'] === null ? null : ['field' => $public['softDelete']['field']];
        $public['actions'] = array_map(static function (array $action): array {
            unset($action['class']);
            $action['fields'] = array_map(self::publicField(...), $action['fields']);

            return $action;
        }, $public['actions']);
        $public['widgets'] = array_map(static function (array $widget): array {
            unset($widget['class']);

            return $widget;
        }, $public['widgets']);
        $public['table'] = $public['table_view'] + ['withoutCount' => false, 'cursorPaging' => false];
        $public['show'] = $public['show_view'];
        unset($public['table_view'], $public['show_view']);
        $public['fields'] = array_map(self::publicField(...), $public['fields']);
        $public['layout'] ??= null;
        $public['replicable'] ??= true;
        $public['calendar'] ??= null;
        $public['board'] ??= null;

        return $public;
    }

    /**
     * A compiled field without its internals: no column, no enum class,
     * no flag columns, no JSON property shape, no converter class. (A
     * write-once field is published by its views alone.)
     *
     * @param array<string, mixed> $field
     * @return array<string, mixed>
     */
    public static function publicField(array $field): array
    {
        unset($field['column'], $field['enum'], $field['flags'], $field['jsonObjects'], $field['rangeColumns'], $field['converter'], $field['writeOnce']);

        if (isset($field['computed'])) {
            unset($field['computed']['method']);
        }

        if (isset($field['props']['hasher'])) {
            // the hasher is the server's; the form only learns that an empty value keeps the stored one
            unset($field['props']['hasher']);
            $field['props']['hashed'] = true;
        }

        if (isset($field['richtext'])) {
            unset($field['richtext']['textField'], $field['textColumn'], $field['searchColumn']);
        }

        if (isset($field['relation'])) {
            unset($field['relation']['targetTable'], $field['relation']['targetKey'], $field['relation']['foreignKey'], $field['relation']['joinTable'], $field['relation']['joinColumn'], $field['relation']['inverseJoinColumn']);

            unset($field['relation']['carry']);

            if (isset($field['relation']['dependsOn'])) {
                unset($field['relation']['dependsOn']['column']);
            }

            unset($field['relation']['property']);
        }

        if (isset($field['repeater'])) {
            unset($field['repeater']['orderColumn']);

            if (isset($field['repeater']['rowFields'])) {
                $field['repeater']['rowFields'] = array_map(self::publicField(...), $field['repeater']['rowFields']);
            }
        }

        return $field;
    }
}
