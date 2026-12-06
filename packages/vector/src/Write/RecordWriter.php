<?php

declare(strict_types=1);

namespace Kinetis\Vector\Write;

use DateTimeImmutable;
use DateTimeZone;
use Kinetis\Authorization\AuthorizationResponse;
use Kinetis\Authorization\Gate;
use Kinetis\Container\RequestScope;
use Kinetis\Http\CurrentUserInterface;
use Kinetis\Orm\EntityManager;
use Kinetis\Orm\EntityManagerRegistry;
use Kinetis\Orm\Exception\OptimisticLockException;
use Kinetis\Persistence\Exception\QueryException;
use Kinetis\Validation\Exception\ValidationException;
use Kinetis\Validation\Violation;
use Kinetis\Vector\Exception\ConflictException;
use Kinetis\Vector\Exception\ForbiddenOperationException;
use Kinetis\Vector\Exception\RecordNotFoundException;
use Kinetis\Vector\Auth\ActorContext;
use Kinetis\Vector\Database\JsonDepth;
use Kinetis\Vector\Database\VectorDatabase;
use Kinetis\Vector\Query\ResourceService;
use Kinetis\Vector\Registry\ResourceCompiler;
use Kinetis\Vector\Registry\ResourceDescriptor;
use Kinetis\Vector\Store\AuditStore;
use Kinetis\Vector\VectorResource;

/**
 * The write side: validate, authorize, build or load the entity, apply
 * the resource's hooks, flush once, log the event, and answer with the
 * record as the read side serializes it. Request-scoped through the
 * managers it opens, one per connection an entity lives on.
 */
final readonly class RecordWriter
{
    public function __construct(
        private EntityManagerRegistry $managers,
        private RequestScope $scope,
        private Gate $gate,
        private CurrentUserInterface $user,
        private RecordInput $input,
        private EntityWriter $writer,
        private ResourceService $reader,
        private AuditStore $audit,
        private VectorDatabase $vector,
        private ValueConverter $converter,
        private ActorContext $actor,
        private JsonDepth $depth,
    ) {}

    /**
     * @param array<array-key, mixed> $payload
     * @return array<string, mixed> the created record
     */
    public function create(ResourceDescriptor $resource, array $payload): array
    {
        $this->gate->authorize($this->user, $this->policy($resource)->create(...));
        $creation = $resource->creation();

        if ($creation['possible'] !== true) {
            throw new ForbiddenOperationException("This resource cannot create records: {$creation['reason']}");
        }

        [$fields, $rowsOf] = self::takeRepeaters($resource, $payload, 'create');
        [$values, $violations] = $this->validateOwn($resource, $fields, false, []);
        [$plans, $rowViolations] = $this->planRepeaters($resource, $rowsOf, null);

        foreach ($resource->fields() as $name => $field) {
            if (ResourceCompiler::isChildRepeater($field) && $field['repeater']['min'] > 0 && !array_key_exists($name, $rowsOf) && in_array('create', $field['views'], true)) {
                $rowViolations[] = new Violation([$name], 'required', "must hold at least {$field['repeater']['min']} rows.");
            }
        }

        if ($violations !== [] || $rowViolations !== []) {
            throw ValidationException::fromViolations([...$violations, ...$rowViolations]);
        }

        $this->authorizeRepeaters($plans);
        $context = new WriteContext($resource, $this->user, $this->manager($resource), $payload);
        $instance = $this->resource($resource);
        $entity = $instance->create($values, $context) ?? $this->writer->instantiate($resource, $values);

        foreach (array_filter($resource->timestamps()) as $property) {
            $this->writer->stamp($resource, $entity, $property);
        }

        // the rows first, so the parent's own hook sees the aggregate it is about to write
        $plans = $this->applyRepeaters($resource, $plans, $entity);
        $instance->beforeCreate($entity, $context);
        $this->manager($resource)->persist($entity);
        $this->flushWithRows($resource, $plans);
        $instance->afterCreate($entity, $context);
        $this->finishRepeaters($plans);

        $id = $this->writer->key($resource, $entity);
        // read back before anything is logged: a failed read leaves neither the log nor the audit entry
        $record = $this->reader->written($resource, $id);
        $this->log($resource, 'create', [$id]);
        $this->audit->record($resource->slug(), [(string) $id], 'create', self::auditable($resource, $record), (string) $this->user->id(), $this->impersonator(), $this->actor->origin);

        return $record;
    }

    /**
     * @param array<array-key, mixed> $payload
     * @return array<string, mixed> the updated record
     */
    public function update(ResourceDescriptor $resource, string $id, array $payload, ?string $expectedVersion): array
    {
        return $this->write($resource, $id, $payload, $expectedVersion, 'update');
    }

    /**
     * Puts back what one audit entry changed: each field the entry
     * changed that this user may see and edit gets its `from` value,
     * through update()'s own authorization, validation and hooks, audited
     * as a `revert`. A field changed again since then fails the whole
     * revert with a conflict rather than overwriting the later change.
     *
     * @return array<string, mixed> the reverted record
     */
    public function revert(ResourceDescriptor $resource, string $id, int $entryId): array
    {
        $current = $this->reader->show($resource, $id);
        $entry = $this->audit->find($resource->slug(), $id, $entryId)
            ?? throw new RecordNotFoundException("No audit entry {$entryId} for this {$resource->labelSingular()}.");

        if (!in_array($entry['event'], ['update', 'revert'], true)) {
            throw ValidationException::fromViolations([new Violation(['entry'], 'not_revertable', "is a {$entry['event']}; only an update can be reverted.")]);
        }

        $payload = [];
        $changedSince = [];
        $truncated = null;
        $depth = $this->depth->stored($resource);

        foreach ($entry['changes'] as $name => $change) {
            $field = $resource->field($name);

            if ($field === null || !is_array($change) || $field['readonly'] === true || !in_array('update', $field['views'], true)
                || in_array($field['type'], ['id', 'hasOne', 'hasMany', 'manyToMany', 'password'], true) || ResourceCompiler::isChildRepeater($field)) {
                continue;
            }

            if (self::comparable(self::ends($field, $current[$name] ?? null), $depth) !== self::comparable(self::ends($field, $change['to'] ?? null), $depth)) {
                $changedSince[] = $field['label'];

                continue;
            }

            // the earlier value was too deep to record: there is nothing to put back, and the marker is no value
            if (AuditStore::truncated($change['from'] ?? null)) {
                $truncated ??= $field['label'];

                continue;
            }

            // the stored value as a REST body hands it over: objects kept only where the field keeps them
            $from = $change['from'] ?? null;
            $from = ValueConverter::keepsObjects($field) ? $from : JsonObjects::arrays($from);
            $payload[$name] = $field['type'] === 'belongsTo' && is_array($from) ? ($from['id'] ?? null) : $from;
        }

        if ($changedSince !== []) {
            throw ConflictException::changedSince($resource->slug(), $changedSince);
        }

        if ($truncated !== null) {
            throw ValidationException::fromViolations([new Violation(['entry'], 'not_revertable', "recorded no earlier value of {$truncated}: it nested too deeply to store.")]);
        }

        if ($payload === []) {
            throw ValidationException::fromViolations([new Violation(['entry'], 'not_revertable', 'changed no field you can edit.')]);
        }

        // at the version it was compared at: a write racing the revert is a conflict too
        return $this->write($resource, $id, $payload, isset($current['_version']) && is_int($current['_version']) ? (string) $current['_version'] : null, 'revert');
    }

    /**
     * @param array<array-key, mixed> $payload
     * @return array<string, mixed> the updated record
     */
    private function write(ResourceDescriptor $resource, string $id, array $payload, ?string $expectedVersion, string $event): array
    {
        // the record is read first: an unknown id is not found before a readonly one is refused
        $current = $this->reader->show($resource, $id);
        self::changeable($resource);
        $policy = $this->policy($resource);
        $this->gate->authorize($this->user, static fn (CurrentUserInterface $u): bool|AuthorizationResponse => $policy->update($u, $current));

        [$fields, $rowsOf] = self::takeRepeaters($resource, $payload, 'update');
        [$values, $violations] = $this->validateOwn($resource, $fields, true, $current);

        if ($violations !== [] && $rowsOf === []) {
            throw ValidationException::fromViolations($violations);
        }

        $with = array_keys(array_filter($values, static fn (mixed $v, string $name) => ($resource->field($name)['type'] ?? null) === 'manyToMany', ARRAY_FILTER_USE_BOTH));
        $entity = $this->load($resource, $id, [...$with, ...array_map(static fn (string $name): string => self::rowsProperty($resource, $name), array_keys($rowsOf))]);
        [$plans, $rowViolations] = $this->planRepeaters($resource, $rowsOf, $entity);

        if ($violations !== [] || $rowViolations !== []) {
            throw ValidationException::fromViolations([...$violations, ...$rowViolations]);
        }

        $version = $expectedVersion ?? (isset($payload['version']) && is_scalar($payload['version']) ? (string) $payload['version'] : null);

        if ($resource->versionField() !== null && $version !== null && (string) $this->writer->read($entity, $resource->versionField()) !== $version) {
            throw ConflictException::stale($resource->slug());
        }

        $this->authorizeMembership($resource, $entity, $current, $values);
        $this->authorizeRepeaters($plans);
        $context = new WriteContext($resource, $this->user, $this->manager($resource), $payload);
        $instance = $this->resource($resource);

        if (!$instance->apply($entity, $values, $context)) {
            $this->writer->assign($resource, $entity, $values);
        }

        $plans = $this->applyRepeaters($resource, $plans, $entity);

        if (($updated = $resource->timestamps()['updated']) !== null) {
            $this->writer->stamp($resource, $entity, $updated);
        }

        $instance->beforeUpdate($entity, $context);
        $this->flushWithRows($resource, $plans);
        $instance->afterUpdate($entity, $context);
        $this->finishRepeaters($plans);
        $record = $this->reader->written($resource, $id);
        $this->log($resource, 'update', [$id]);
        $changes = self::diff(self::auditable($resource, $current), self::auditable($resource, $record));

        if ($changes !== []) {
            $this->audit->record($resource->slug(), [$id], $event, $changes, (string) $this->user->id(), $this->impersonator(), $this->actor->origin);
        }

        return $record;
    }

    /**
     * The record's own fields validated, the violations collected rather
     * than thrown, so a repeater's rows can be reported with them.
     *
     * @param array<array-key, mixed> $payload
     * @param array<string, mixed> $current
     * @return array{0: array<string, mixed>, 1: list<Violation>}
     */
    private function validateOwn(ResourceDescriptor $resource, array $payload, bool $partial, array $current): array
    {
        try {
            return [$this->input->validate($resource, $payload, $partial, $current), []];
        } catch (ValidationException $e) {
            return [[], $e->violations];
        }
    }

    /** The entity property a relationship-mode repeater's rows live in. */
    private static function rowsProperty(ResourceDescriptor $resource, string $name): string
    {
        $property = $resource->fields()[$name]['relation']['property'] ?? $name;

        return is_string($property) ? $property : $name;
    }

    /**
     * The child repeater rows a payload sends, taken out of it: the
     * record's own input validates without them. A JSON repeater's rows
     * are a value of the record and stay.
     *
     * @param array<array-key, mixed> $payload
     * @return array{0: array<array-key, mixed>, 1: array<string, mixed>} the payload without them, and field => the rows sent
     */
    private static function takeRepeaters(ResourceDescriptor $resource, array $payload, string $view): array
    {
        $rows = [];

        foreach ($resource->fields() as $name => $field) {
            if (ResourceCompiler::isChildRepeater($field) && in_array($view, $field['views'], true) && array_key_exists($name, $payload)) {
                $rows[$name] = $payload[$name];
                unset($payload[$name]);
            }
        }

        return [$payload, $rows];
    }

    /**
     * Validates each repeater's rows as the child resource validates a
     * record (a row with an `id` as an update of that child of this
     * record, one without as a create) and pairs every row with what it
     * writes. `$owner` is the loaded parent (null when creating): the rows
     * its collection holds now, of which the ones not sent are removed.
     * A child the child resource's scope hides from this user is not a
     * row of the form: the save never names, changes, reorders or removes
     * it.
     *
     * @param array<string, mixed> $rowsOf field => the rows sent
     * @return array{0: list<array<string, mixed>>, 1: list<Violation>} a plan per field, and every violation under its field and row
     */
    private function planRepeaters(ResourceDescriptor $resource, array $rowsOf, ?object $owner): array
    {
        $plans = [];
        $violations = [];

        foreach ($rowsOf as $name => $rows) {
            [$plan, $found] = $this->planRepeater($resource, $name, $rows, $owner);
            array_push($violations, ...$found);

            if ($plan !== null) {
                $plans[] = $plan;
            }
        }

        return [$plans, $violations];
    }

    /**
     * One repeater's rows, planned: none when they are not a list of the
     * size the repeater allows, and otherwise the plan, with the
     * violations of the rows that fail.
     *
     * @return array{0: array<string, mixed>|null, 1: list<Violation>} the field's plan, and every violation under its field and row
     */
    private function planRepeater(ResourceDescriptor $resource, string $name, mixed $rows, ?object $owner): array
    {
        $field = $resource->fields()[$name];
        $repeater = $field['repeater'];

        if (!is_array($rows) || !array_is_list($rows)) {
            return [null, [new Violation([$name], 'type_mismatch', 'must be a list of rows.')]];
        }

        if (count($rows) < $repeater['min'] || count($rows) > $repeater['max']) {
            return [null, [new Violation([$name], 'count_out_of_range', "must hold {$repeater['min']} to {$repeater['max']} rows.", ['min' => $repeater['min'], 'max' => $repeater['max']])]];
        }

        $child = $this->reader->resource($field['relation']['resource']);
        // a row writes the repeater's fields and nothing else; the parent it belongs to least of all
        $form = $child->withoutFields(array_values(array_diff(array_keys($child->fields()), $repeater['fields'])));
        $existing = [];

        $property = self::rowsProperty($resource, $name);

        foreach (($owner === null ? null : $this->writer->read($owner, $property)) ?? [] as $entity) {
            $existing[$this->writer->key($child, $entity)] = $entity;
        }

        // more stored than the repeater edits: refused before any of them is loaded as a record
        if (count($existing) > $repeater['max']) {
            return [null, [new Violation([$name], 'count_out_of_range', "holds more than {$repeater['max']} rows, the most this repeater edits.", ['min' => $repeater['min'], 'max' => $repeater['max']])]];
        }

        $currentOf = $this->reader->records($child, array_map(strval(...), array_keys($existing)));
        // the children the scope hides: the client never saw them, so leaving them out is no removal
        $hidden = array_values(array_diff_key($existing, $currentOf));
        $existing = array_intersect_key($existing, $currentOf);
        $violations = [];
        $planned = [];
        $kept = [];

        foreach ($rows as $index => $row) {
            [$item, $found] = $this->planRow($form, $name, $index, $row, $existing, $currentOf, $kept);
            array_push($violations, ...$found);

            if ($item !== null) {
                $planned[] = $item;
            }
        }

        array_push($violations, ...self::duplicateRows($form, $name, $rows));

        $removed = [];

        foreach ($existing as $id => $entity) {
            if (!isset($kept[(string) $id])) {
                $removed[] = ['id' => (string) $id, 'entity' => $entity, 'current' => $currentOf[(string) $id] ?? []];
            }
        }

        return [['field' => $name, 'property' => $property, 'child' => $child, 'inverse' => $field['relation']['inverse'], 'order' => $repeater['orderBy'] ?? null, 'rows' => $planned, 'removed' => $removed, 'hidden' => $hidden], $violations];
    }

    /**
     * Two rows sending the same value for a child field marked unique():
     * the later one is refused at its row, before anything is written.
     *
     * @param list<mixed> $rows the rows as sent
     * @return list<Violation>
     */
    private static function duplicateRows(ResourceDescriptor $form, string $name, array $rows): array
    {
        $violations = [];

        foreach ($form->fields() as $column => $field) {
            if (($field['unique'] ?? false) !== true) {
                continue;
            }

            $seen = [];

            foreach ($rows as $index => $row) {
                $key = is_array($row) ? self::rowKey($row[$column] ?? null) : null;

                if ($key === null) {
                    continue;
                }

                if (isset($seen[$key])) {
                    $violations[] = new Violation([$name, $index, $column], 'unique', 'is already used by another row.');
                }

                $seen[$key] = true;
            }
        }

        return $violations;
    }

    /** A row's value as the text it compares by: a relation's id, a scalar's text, or null for anything else. */
    private static function rowKey(mixed $value): ?string
    {
        if (is_array($value)) {
            $value = $value['id'] ?? null;
        }

        return is_scalar($value) && $value !== '' ? (string) $value : null;
    }

    /**
     * One row of a repeater validated as the child's update (it names a
     * row of this record by `id`) or create (it names none).
     *
     * @param array<array-key, mixed> $existing child id => the child entity the owner holds now, of those the scope shows
     * @param array<string, array<string, mixed>> $currentOf child id => that child, serialized
     * @param array<array-key, true> $kept the ids rows already named
     * @param-out array<array-key, true> $kept
     * @return array{0: array<string, mixed>|null, 1: list<Violation>} what the row writes, or its violations under its field and row
     */
    private function planRow(ResourceDescriptor $form, string $name, int $index, mixed $row, array $existing, array $currentOf, array &$kept): array
    {
        $notAnObject = [null, [new Violation([$name, $index], 'type_mismatch', 'must be an object of field values.')]];

        if (!is_array($row)) {
            return $notAnObject;
        }

        if ($row !== [] && array_is_list($row)) {
            return $notAnObject;
        }

        $id = is_int($row['id'] ?? null) || (is_string($row['id'] ?? null) && $row['id'] !== '') ? (string) $row['id'] : null;
        unset($row['id']);

        if ($id !== null && (!isset($existing[$id]) || isset($kept[$id]))) {
            return [null, [new Violation([$name, $index, 'id'], 'unknown_row', 'is not a row of this record.')]];
        }

        $current = $id === null ? [] : $currentOf[$id] ?? [];

        try {
            $values = $this->input->validate($form, $row, $id !== null, $current);
        } catch (ValidationException $e) {
            return [null, array_map(static fn (Violation $v): Violation => $v->under($name, $index), $e->violations)];
        }

        if ($id !== null) {
            $kept[$id] = true;
        }

        return [['id' => $id, 'entity' => $id === null ? null : $existing[$id], 'values' => $values, 'current' => $current], []];
    }

    /**
     * Each row is the child resource's own create, update or delete, and
     * its policy decides it.
     *
     * @param list<array<string, mixed>> $plans
     */
    private function authorizeRepeaters(array $plans): void
    {
        foreach ($plans as $plan) {
            $policy = $this->policy($plan['child']);

            foreach ($plan['rows'] as $row) {
                $current = $row['current'];

                if ($row['entity'] === null) {
                    $this->gate->authorize($this->user, $policy->create(...));
                } else {
                    $this->gate->authorize($this->user, static fn (CurrentUserInterface $u): bool|AuthorizationResponse => $policy->update($u, $current));
                }
            }

            foreach ($plan['removed'] as $row) {
                $current = $row['current'];
                $this->gate->authorize($this->user, static fn (CurrentUserInterface $u): bool|AuthorizationResponse => $policy->delete($u, $current));
            }
        }
    }

    /**
     * Writes the planned rows into the owner's collections: children
     * changed in place, new ones built pointing at the owner, and the rest
     * left out, which the flush deletes. The children the scope hides stay
     * in the collection as they are, so the flush keeps them, and keep
     * their own position. A repeater ordered by a child property writes
     * each row's index into it. Each child's resource hooks run as they
     * would for a record of its own.
     *
     * @param list<array<string, mixed>> $plans
     * @return list<array<string, mixed>> the plans, every row holding its entity and context
     */
    private function applyRepeaters(ResourceDescriptor $resource, array $plans, object $owner): array
    {
        foreach ($plans as $p => $plan) {
            $child = $plan['child'];
            $instance = $this->resource($child);
            $collection = [];

            foreach ($plan['rows'] as $r => $row) {
                $context = new WriteContext($child, $this->user, $this->manager($child), $row['values']);
                $entity = $row['entity'];
                $position = $plan['order'] === null ? [] : [$plan['order'] => $r];

                if ($entity === null) {
                    $entity = $this->createRow($child, $instance, [...$row['values'], $plan['inverse'] => $owner], $context, $position);
                } else {
                    $this->applyUpdate($child, $instance, $entity, $row['values'], $context, $position);
                }

                $plans[$p]['rows'][$r]['entity'] = $entity;
                $plans[$p]['rows'][$r]['context'] = $context;
                $collection[] = $entity;
            }

            foreach ($plan['removed'] as $row) {
                $instance->beforeDelete($row['entity'], new WriteContext($child, $this->user, $this->manager($child), []));
            }

            $this->writer->assign($resource, $owner, [$plan['property'] => [...$collection, ...$plan['hidden']]]);
        }

        return $plans;
    }

    /**
     * A new child built from a repeater row, positioned, stamped, through
     * its resource's create hooks.
     *
     * @param array<string, mixed> $values the row's values, its inverse relation pointing at the owner
     * @param array<string, int> $position the order property => the row's index, when the repeater orders its rows
     */
    private function createRow(ResourceDescriptor $child, VectorResource $instance, array $values, WriteContext $context, array $position): object
    {
        $entity = $instance->create($values, $context) ?? $this->writer->instantiate($child, [...$values, ...$position]);
        $this->writer->assign($child, $entity, $position);

        foreach (array_filter($child->timestamps()) as $property) {
            $this->writer->stamp($child, $entity, $property);
        }

        $instance->beforeCreate($entity, $context);

        return $entity;
    }

    /**
     * Validated values written to a loaded entity, by the resource's own
     * apply(), or assigned, stamped, through its before-update hook.
     *
     * @param array<string, mixed> $values
     * @param array<string, int> $position a repeater row's order property => its index
     */
    private function applyUpdate(ResourceDescriptor $resource, VectorResource $instance, object $entity, array $values, WriteContext $context, array $position = []): void
    {
        if (!$instance->apply($entity, $values, $context)) {
            $this->writer->assign($resource, $entity, $values);
        }

        $this->writer->assign($resource, $entity, $position);

        if (($updated = $resource->timestamps()['updated']) !== null) {
            $this->writer->stamp($resource, $entity, $updated);
        }

        $instance->beforeUpdate($entity, $context);
    }

    /**
     * After the flush: each child's after-hooks, and its own log and
     * audit entries, as if it had been written on its own.
     *
     * @param list<array<string, mixed>> $plans
     */
    private function finishRepeaters(array $plans): void
    {
        foreach ($plans as $plan) {
            [$created, $updated] = $this->afterRows($plan);
            $this->recordRows($plan, $created, $updated);
        }
    }

    /**
     * One plan's after-hooks, row by row, then the removed rows'.
     *
     * @param array<string, mixed> $plan
     * @return array{0: list<string>, 1: array<array-key, mixed>} the ids created, and id => the record before, of those updated
     */
    private function afterRows(array $plan): array
    {
        $child = $plan['child'];
        $instance = $this->resource($child);
        $created = [];
        $updated = [];

        foreach ($plan['rows'] as $row) {
            $id = $this->writer->key($child, $row['entity']);

            if ($row['id'] === null) {
                $instance->afterCreate($row['entity'], $row['context']);
                $created[] = $id;
            } else {
                $instance->afterUpdate($row['entity'], $row['context']);
                $updated[$id] = $row['current'];
            }
        }

        foreach ($plan['removed'] as $row) {
            $instance->afterDelete($row['entity'], new WriteContext($child, $this->user, $this->manager($child), []));
        }

        return [$created, $updated];
    }

    /**
     * One plan's audit entries, created, updated and removed rows apart,
     * and its log entries.
     *
     * @param array<string, mixed> $plan
     * @param list<string> $created
     * @param array<array-key, mixed> $updated id => the record before
     */
    private function recordRows(array $plan, array $created, array $updated): void
    {
        $child = $plan['child'];
        $after = $this->reader->records($child, [...$created, ...array_map(strval(...), array_keys($updated))], scoped: false);
        $actor = (string) $this->user->id();

        foreach ($created as $id) {
            $this->audit->record($child->slug(), [$id], 'create', self::auditable($child, $after[$id] ?? []), $actor, $this->impersonator(), $this->actor->origin);
        }

        foreach ($updated as $id => $before) {
            $changes = self::diff(self::auditable($child, $before), self::auditable($child, $after[(string) $id] ?? $before));

            if ($changes !== []) {
                $this->audit->record($child->slug(), [(string) $id], 'update', $changes, $actor, $this->impersonator(), $this->actor->origin);
            }
        }

        $removed = array_column($plan['removed'], 'id');

        if ($removed !== []) {
            $this->audit->record($child->slug(), $removed, 'delete', [], $actor, $this->impersonator(), $this->actor->origin);
        }

        foreach (['create' => $created, 'update' => array_keys($updated), 'delete' => $removed] as $action => $ids) {
            if ($ids !== []) {
                $this->log($child, $action, $ids);
            }
        }
    }

    /**
     * Deletes one record: a soft-deleting resource has its marker
     * stamped, any other its row removed. `$force` removes the row of a
     * soft-deleting resource for good.
     */
    public function delete(ResourceDescriptor $resource, string $id, bool $force = false): void
    {
        $this->batch($resource, [$id], $force ? 'forceDelete' : 'delete');
    }

    /**
     * @param list<string> $ids
     * @return int how many were deleted
     */
    public function deleteMany(ResourceDescriptor $resource, array $ids): int
    {
        return $this->batch($resource, $ids, 'delete');
    }

    /**
     * The same values written to several records at once: validated once
     * as a partial update, then authorized, applied and hooked per record
     * exactly as update() does, and flushed in one transaction, so a
     * refusal or a conflict on any record changes none. Every record gets
     * its own audit entry with its own diff.
     *
     * @param list<string> $ids
     * @param array<string, mixed> $payload
     * @return int the number of records written
     */
    public function updateMany(ResourceDescriptor $resource, array $ids, array $payload): int
    {
        self::changeable($resource);
        $ids = array_values(array_unique($ids));

        if (count($ids) > $resource->bulkLimit()) {
            throw new ForbiddenOperationException("At most {$resource->bulkLimit()} records can be handled at once.");
        }

        if ($payload === []) {
            throw ValidationException::fromViolations([new Violation(['fields'], 'required', 'must name at least one field to change.')]);
        }

        $policy = $this->policy($resource);
        $context = new WriteContext($resource, $this->user, $this->manager($resource), ['ids' => $ids, 'fields' => $payload]);
        $instance = $this->resource($resource);
        $before = [];
        $entities = [];
        $valuesOf = [];

        // validated per record: a field's conditions read that record's own values
        foreach ($this->reader->showMany($resource, $ids) as $i => $current) {
            $this->gate->authorize($this->user, static fn (CurrentUserInterface $u): bool|AuthorizationResponse => $policy->update($u, $current));
            $before[$ids[$i]] = $current;
            $valuesOf[$ids[$i]] = $this->input->validate($resource, $payload, true, $current);
        }

        foreach ($this->loadMany($resource, $ids, self::manyToManyIn($resource, $payload)) as $id => $entity) {
            $this->authorizeMembership($resource, $entity, $before[$id], $valuesOf[$id]);
            $entities[$id] = $entity;
        }

        foreach ($entities as $id => $entity) {
            $values = $valuesOf[$id];

            if (!$instance->apply($entity, $values, $context)) {
                $this->writer->assign($resource, $entity, $values);
            }

            if (($updated = $resource->timestamps()['updated']) !== null) {
                $this->writer->stamp($resource, $entity, $updated);
            }

            $instance->beforeUpdate($entity, $context);
        }

        $this->flush($resource);

        foreach ($entities as $entity) {
            $instance->afterUpdate($entity, $context);
        }

        if ($entities === []) {
            return 0;
        }

        $after = $this->reader->records($resource, array_keys($entities), scoped: false);
        $this->log($resource, 'update', array_keys($entities));

        foreach ($before as $id => $current) {
            $changes = self::diff(self::auditable($resource, $current), self::auditable($resource, $after[(string) $id] ?? $current));

            if ($changes !== []) {
                $this->audit->record($resource->slug(), [(string) $id], 'update', $changes, (string) $this->user->id(), $this->impersonator(), $this->actor->origin);
            }
        }

        return count($entities);
    }

    /**
     * A changeset from the list: different values for different records,
     * each checked against the version it was read at, authorized,
     * validated and hooked as update() does, all flushed in one
     * transaction. A violation's path is `changes/{index}/{field}`, and a
     * stale record fails the whole changeset with a conflict.
     *
     * @param list<array{id: int|string, version?: int|string|null, values: array<string, mixed>}> $changes
     * @return list<array<string, mixed>> the records after the write, in the changeset's order
     */
    public function applyChanges(ResourceDescriptor $resource, array $changes): array
    {
        self::changeable($resource);

        if ($changes === [] || count($changes) > $resource->bulkLimit()) {
            throw ValidationException::fromViolations([new Violation(['changes'], 'type_mismatch', "must hold 1 to {$resource->bulkLimit()} changes.")]);
        }

        $policy = $this->policy($resource);
        $instance = $this->resource($resource);
        $violations = [];
        $prepared = [];

        $ids = array_map(static fn (array $change): string => (string) $change['id'], $changes);
        $currents = $this->reader->showMany($resource, $ids);
        $entities = $this->loadMany($resource, array_values(array_unique($ids)), self::manyToManyIn($resource, array_merge(...array_column($changes, 'values'))));

        foreach ($changes as $index => $change) {
            [$item, $found] = $this->prepareChange($resource, $policy, $index, $change, $currents[$index], $entities[$ids[$index]]);
            array_push($violations, ...$found);

            if ($item !== null) {
                $prepared[$index] = $item;
            }
        }

        if ($violations !== []) {
            throw ValidationException::fromViolations($violations);
        }

        foreach ($prepared as $index => $item) {
            try {
                $this->applyUpdate($resource, $instance, $item['entity'], $item['values'], $item['context']);
            } catch (ValidationException $e) {
                // an embedded value left without a column it requires: reported under its change, as validation is
                array_push($violations, ...array_map(static fn (Violation $v): Violation => $v->under('changes', $index), $e->violations));
            }
        }

        if ($violations !== []) {
            throw ValidationException::fromViolations($violations);
        }

        $this->flushChanges($resource, $changes);

        foreach ($prepared as $item) {
            $instance->afterUpdate($item['entity'], $item['context']);
        }

        $ids = array_column($prepared, 'id');
        $after = $this->reader->records($resource, $ids, scoped: false);
        $this->log($resource, 'update', $ids);
        $records = [];

        foreach ($prepared as $item) {
            $record = $after[$item['id']] ?? $item['before'];
            $changes = self::diff(self::auditable($resource, $item['before']), self::auditable($resource, $record));

            if ($changes !== []) {
                $this->audit->record($resource->slug(), [$item['id']], 'update', $changes, (string) $this->user->id(), $this->impersonator(), $this->actor->origin);
            }

            $records[] = $record;
        }

        return $records;
    }

    /**
     * One change of a changeset, its record read and its entity loaded
     * with the others: authorized, validated, checked against the
     * version it was read at, its membership changes authorized.
     *
     * @param array{id: int|string, version?: int|string|null, values: array<string, mixed>} $change
     * @param array<string, mixed> $current
     * @return array{0: array{id: string, entity: object, values: array<string, mixed>, before: array<string, mixed>, context: WriteContext}|null, 1: list<Violation>} what the change writes, or its violations under `changes/{index}`
     */
    private function prepareChange(ResourceDescriptor $resource, \Kinetis\Vector\Auth\ResourcePolicyInterface $policy, int $index, array $change, array $current, object $entity): array
    {
        $id = (string) $change['id'];
        $this->gate->authorize($this->user, static fn (CurrentUserInterface $u): bool|AuthorizationResponse => $policy->update($u, $current));

        try {
            $values = $this->input->validate($resource, $change['values'], true, $current);
        } catch (ValidationException $e) {
            return [null, array_map(static fn (Violation $v): Violation => $v->under('changes', $index), $e->violations)];
        }

        $version = $change['version'] ?? null;

        if ($resource->versionField() !== null && $version !== null && (string) $this->writer->read($entity, $resource->versionField()) !== (string) $version) {
            throw ConflictException::stale($resource->slug());
        }

        $this->authorizeMembership($resource, $entity, $current, $values);

        return [['id' => $id, 'entity' => $entity, 'values' => $values, 'before' => $current, 'context' => new WriteContext($resource, $this->user, $this->manager($resource), $change['values'])], []];
    }

    /**
     * The changeset's one flush. The database names the column, never the
     * row: a violation on a field only one change writes is that change's.
     *
     * @param list<array{id: int|string, version?: int|string|null, values: array<string, mixed>}> $changes
     */
    private function flushChanges(ResourceDescriptor $resource, array $changes): void
    {
        try {
            $this->flush($resource);
        } catch (ValidationException $e) {
            $violations = [];

            foreach ($e->violations as $violation) {
                $field = $violation->path[0] ?? null;
                $writers = array_keys(array_filter($changes, static fn (array $change): bool => is_string($field) && array_key_exists($field, $change['values'])));
                $violations[] = count($writers) === 1 ? $violation->under('changes', $writers[0]) : $violation;
            }

            throw ValidationException::fromViolations($violations);
        }
    }

    /**
     * Adds records to one many-to-many relation of a record. Each added
     * record needs the policy's attach(); ids already present are
     * skipped. The owner's update hooks run, the log and the audit record
     * the change.
     *
     * @param list<int|string> $ids
     * @return array<string, mixed> the owner, serialized after the write
     */
    public function attach(ResourceDescriptor $resource, string $id, string $relation, array $ids): array
    {
        return $this->changeMembership($resource, $id, $relation, $ids, 'attach');
    }

    /**
     * Removes records from one many-to-many relation of a record. Each
     * removed record needs the policy's detach(); ids not present are
     * skipped.
     *
     * @param list<int|string> $ids
     * @return array<string, mixed> the owner, serialized after the write
     */
    public function detach(ResourceDescriptor $resource, string $id, string $relation, array $ids): array
    {
        return $this->changeMembership($resource, $id, $relation, $ids, 'detach');
    }

    /**
     * @param list<int|string> $ids
     * @param 'attach'|'detach' $verb
     * @return array<string, mixed>
     */
    private function changeMembership(ResourceDescriptor $resource, string $id, string $relation, array $ids, string $verb): array
    {
        $field = $resource->field($relation);

        if (($field['type'] ?? null) !== 'manyToMany' || !in_array('update', $field['views'], true) || $field['readonly'] === true) {
            throw ValidationException::fromViolations([new Violation([$relation], 'unexpected_field', 'is not a many-to-many field this resource edits.')]);
        }

        if ($ids === [] || count($ids) > $resource->bulkLimit()) {
            throw ValidationException::fromViolations([new Violation(['ids'], 'type_mismatch', "must be a list of 1 to {$resource->bulkLimit()} identifiers.")]);
        }

        $current = $this->reader->show($resource, $id);
        self::changeable($resource);
        $entity = $this->load($resource, $id, [$relation]);
        $target = $this->reader->resource($field['relation']['resource']);
        try {
            $named = $this->converter->convert($field, $ids);
        } catch (InputViolation $e) {
            throw ValidationException::fromViolations([$e->violation->under('ids')]);
        }

        /** @var list<object> $named */
        $existing = $this->writer->read($entity, $relation);
        $existing = self::listOf($existing);
        $idOf = fn (object $e): string => $this->writer->key($target, $e);
        $present = array_map($idOf, $existing);
        $list = $verb === 'attach'
            ? [...$existing, ...array_values(array_filter($named, static fn (object $e) => !in_array($idOf($e), $present, true)))]
            : array_values(array_filter($existing, static fn (object $e) => !in_array($idOf($e), array_map($idOf, $named), true)));

        if (count($list) === count($existing)) {
            return $current; // nothing to add or remove
        }

        $values = [$relation => $list];
        $this->authorizeMembership($resource, $entity, $current, $values);
        $context = new WriteContext($resource, $this->user, $this->manager($resource), [$relation => $ids, 'operation' => $verb]);
        $instance = $this->resource($resource);
        $this->writer->assign($resource, $entity, $values);

        if (($updated = $resource->timestamps()['updated']) !== null) {
            $this->writer->stamp($resource, $entity, $updated);
        }

        $instance->beforeUpdate($entity, $context);
        $this->flush($resource);
        $instance->afterUpdate($entity, $context);
        $this->log($resource, "{$verb}:{$relation}", [$id]);
        $record = $this->reader->show($resource, $id);
        $this->audit->record($resource->slug(), [$id], $verb, [$relation => ['from' => $present, 'to' => array_map($idOf, $list)]], (string) $this->user->id(), $this->impersonator(), $this->actor->origin);

        return $record;
    }

    /**
     * One bulk operation over identifiers: delete, restore or
     * forceDelete. Every record is authorized before anything changes,
     * the whole batch is one flush, and the log carries every id.
     *
     * @param list<string> $ids
     * @param 'delete'|'restore'|'forceDelete' $operation
     * @return int how many records changed
     */
    public function batch(ResourceDescriptor $resource, array $ids, string $operation): int
    {
        $soft = $resource->softDelete();

        if ($soft === null && $operation !== 'delete') {
            throw new ForbiddenOperationException("{$resource->slug()} does not soft-delete; only delete applies.");
        }

        $policy = $this->policy($resource);
        $decide = match ($operation) {
            'delete' => $policy->delete(...),
            'restore' => $policy->restore(...),
            'forceDelete' => $policy->forceDelete(...),
        };
        $removes = $soft === null || $operation === 'forceDelete';
        $soft ??= ['field' => '', 'column' => ''];
        $ids = array_values(array_unique($ids));

        if (count($ids) > $resource->bulkLimit()) {
            throw new ForbiddenOperationException("At most {$resource->bulkLimit()} records can be handled at once.");
        }

        $entities = $this->batchTargets($resource, $ids, $operation, $decide, $removes);
        $context = new WriteContext($resource, $this->user, $this->manager($resource), ['ids' => $ids, 'operation' => $operation]);
        $instance = $this->resource($resource);

        foreach ($entities as $entity) {
            $this->batchWrite($resource, $instance, $entity, $context, $operation, $removes, $soft['field']);
        }

        $this->flush($resource);

        foreach ($entities as $entity) {
            if ($operation !== 'restore') {
                $instance->afterDelete($entity, $context);
            }
        }

        if ($entities !== []) {
            $this->log($resource, $operation, array_keys($entities));
            $this->audit->record($resource->slug(), array_map(strval(...), array_keys($entities)), $operation, [], (string) $this->user->id(), $this->impersonator(), $this->actor->origin);
        }

        return count($entities);
    }

    /**
     * The records a batch changes, each authorized before anything does:
     * a restore leaves out one not in the trash, a delete one already in it.
     *
     * @param list<string> $ids
     * @param 'delete'|'restore'|'forceDelete' $operation
     * @param \Closure(CurrentUserInterface, array<string, mixed>): (bool|AuthorizationResponse) $decide
     * @param bool $removes whether the rows are removed, their owned relations loaded to go with them
     * @return array<string, object>
     */
    private function batchTargets(ResourceDescriptor $resource, array $ids, string $operation, \Closure $decide, bool $removes): array
    {
        $targets = [];

        foreach ($this->reader->showMany($resource, $ids) as $i => $current) {
            $this->gate->authorize($this->user, static fn (CurrentUserInterface $u): bool|AuthorizationResponse => $decide($u, $current));

            if ($operation === 'restore' && ($current['_trashed'] ?? false) !== true) {
                continue; // nothing to restore
            }

            if ($operation === 'delete' && ($current['_trashed'] ?? false) === true) {
                continue; // already in the trash
            }

            $targets[] = $ids[$i];
        }

        return $this->loadMany($resource, $targets, $removes ? $resource->ownedRelations() : []);
    }

    /**
     * One record of a batch, before the flush: its row removed, its
     * soft-delete marker stamped, or the marker cleared.
     *
     * @param 'delete'|'restore'|'forceDelete' $operation
     */
    private function batchWrite(ResourceDescriptor $resource, VectorResource $instance, object $entity, WriteContext $context, string $operation, bool $removes, string $softField): void
    {
        if ($removes) {
            $instance->beforeDelete($entity, $context);
            $this->manager($resource)->remove($entity);

            return;
        }

        if ($operation === 'delete') {
            $instance->beforeDelete($entity, $context);
            $this->writer->stamp($resource, $entity, $softField);
        } else {
            $this->writer->assign($resource, $entity, [$softField => null]);
        }

        if (($updated = $resource->timestamps()['updated']) !== null) {
            $this->writer->stamp($resource, $entity, $updated);
        }
    }

    /**
     * A many-to-many field written in full is a set of attaches and
     * detaches: each added record needs the policy's attach(), each
     * removed one its detach(), before anything is assigned.
     *
     * @param array<string, mixed> $current the record as serialized before the write
     * @param array<string, mixed> $values validated values, related entities for relation fields
     */
    private function authorizeMembership(ResourceDescriptor $resource, object $entity, array $current, array $values): void
    {
        $policy = $this->policy($resource);

        foreach ($values as $name => $related) {
            $field = $resource->field($name);

            if (($field['type'] ?? null) !== 'manyToMany' || !is_array($related)) {
                continue;
            }

            $target = $this->reader->resource($field['relation']['resource']);
            $idsOf = fn (mixed $entities): array => array_map(fn (object $e): string => $this->writer->key($target, $e), self::listOf($entities));
            $before = $idsOf($this->writer->read($entity, $name));
            $after = $idsOf($related);
            $added = array_values(array_diff($after, $before));
            $removed = array_values(array_diff($before, $after));

            if ($added === [] && $removed === []) {
                continue;
            }

            $records = $this->reader->records($target, [...$added, ...$removed]);

            $changes = [
                ...array_map(static fn (string $id): array => [$id, 'attach'], $added),
                ...array_map(static fn (string $id): array => [$id, 'detach'], $removed),
            ];

            foreach ($changes as [$id, $verb]) {
                $record = $records[(string) $id] ?? [$target->primaryKeyField() => $id];
                $this->gate->authorize(
                    $this->user,
                    static fn (CurrentUserInterface $u): bool|AuthorizationResponse => $verb === 'attach'
                        ? $policy->attach($u, $current, $name, $record)
                        : $policy->detach($u, $current, $name, $record),
                );
            }
        }
    }

    /** @param list<string> $with */
    private function load(ResourceDescriptor $resource, string $id, array $with): object
    {
        $query = $this->manager($resource)->repository($resource->entityClass())->query()
            ->where($resource->primaryKeyField(), '=', $resource->primaryKeyType() === 'int' ? (int) $id : $id);

        if ($with !== []) {
            $query->with(...$with);
        }

        return $query->first() ?? throw RecordNotFoundException::of($resource->slug(), $id);
    }

    /**
     * One flush; a unique-key conflict becomes a 422 on the field whose
     * index refused it, a stale versioned row a 409.
     */
    private function flush(ResourceDescriptor $resource): void
    {
        try {
            $this->manager($resource)->flush();
        } catch (OptimisticLockException) {
            throw ConflictException::stale($resource->slug());
        } catch (QueryException $e) {
            throw self::refusal($resource, $e);
        }
    }

    /**
     * The flush of a record written with its repeater rows: the record
     * and every row in one transaction. A unique key a child row collides
     * with is reported at that row, `lines.2.sku`, when the database names
     * the child's table and the duplicated value singles the row out.
     *
     * @param list<array<string, mixed>> $plans
     */
    private function flushWithRows(ResourceDescriptor $resource, array $plans): void
    {
        try {
            $this->manager($resource)->flush();
        } catch (OptimisticLockException) {
            throw ConflictException::stale($resource->slug());
        } catch (QueryException $e) {
            throw ($e->isUniqueViolation() ? self::rowRefusal($plans, $e->getMessage()) : null) ?? self::refusal($resource, $e);
        }
    }

    /**
     * A unique violation of a child row, under its repeater and row, or
     * null when the key the database names is none of the rows' tables'.
     * Only the key's name is read, never the duplicated value, and a table
     * matches it as a whole: MySQL's `table.index`, or an index or a
     * constraint named after its table (`order_lines_sku_key`), the longest
     * such table winning, so `lines` never claims `order_lines`.
     *
     * @param list<array<string, mixed>> $plans
     */
    private static function rowRefusal(array $plans, string $message): ?ValidationException
    {
        if (preg_match("/.*for key '([^']*)'/s", $message, $m) !== 1 && preg_match('/unique constraint "([^"]*)"/', $message, $m) !== 1) {
            return null;
        }

        $key = $m[1];
        $match = null;

        foreach ($plans as $plan) {
            /** @var ResourceDescriptor $child */
            $child = $plan['child'];
            $table = $child->table();
            $names = str_contains($key, '.') ? substr($key, 0, (int) strrpos($key, '.')) === $table : ($key === $table || str_starts_with($key, "{$table}_"));

            if ($names && ($match === null || strlen($table) > strlen($match['child']->table()))) {
                $match = $plan;
            }
        }

        if ($match === null) {
            return null;
        }

        /** @var ResourceDescriptor $child */
        $child = $match['child'];
        $column = self::uniqueField($child, $message);

        if ($column === null) {
            return ValidationException::fromViolations([new Violation([$match['field']], 'unique', 'has a row that conflicts with an existing record.')]);
        }

        $index = self::rowHolding($match['rows'], $column, self::duplicateValues($message, $child->columns()[$column] ?? $column));
        $path = $index === null ? [$match['field'], $column] : [$match['field'], $index, $column];

        return ValidationException::fromViolations([new Violation($path, 'unique', 'is already taken.')]);
    }

    /**
     * What the duplicated key holds for $column: PostgreSQL lists each
     * column with its value (`Key (code, order_id)=(5, 12)`), so that
     * column's own value when the two lists line up; MySQL gives the whole
     * key's text (`Duplicate entry '5-12'`), its parts joined by `-`.
     *
     * @return array{exact: string|null, joined: string|null}
     */
    private static function duplicateValues(string $message, string $column): array
    {
        if (preg_match('/Key \(([^)]*)\)=\((.*)\) already exists/s', $message, $m) === 1) {
            $columns = array_map(static fn (string $c): string => trim($c, ' "'), explode(',', $m[1]));
            $values = count($columns) === 1 ? [$m[2]] : explode(', ', $m[2]);
            $at = array_search($column, $columns, true);

            return ['exact' => count($values) === count($columns) && is_int($at) ? $values[$at] : null, 'joined' => null];
        }

        return ['exact' => null, 'joined' => preg_match("/Duplicate entry '(.*)' for key/s", $message, $m) === 1 ? $m[1] : null];
    }

    /**
     * The last planned row whose value for $column the duplicated key
     * holds: that column's own value when the database named it, or else
     * the whole key's text, or one `-`-separated part of a composite key
     * (`12-5`) when no row holds the whole text.
     *
     * @param list<array<string, mixed>> $rows
     * @param array{exact: string|null, joined: string|null} $duplicate
     */
    private static function rowHolding(array $rows, string $column, array $duplicate): ?int
    {
        $whole = null;
        $part = null;

        foreach ($rows as $index => $row) {
            $value = $row['values'][$column] ?? null;
            $text = match (true) {
                $value instanceof \BackedEnum => (string) $value->value,
                is_scalar($value) => (string) $value,
                default => null,
            };

            if ($text === null || $text === '') {
                continue;
            }

            if ($text === ($duplicate['exact'] ?? $duplicate['joined'])) {
                $whole = $index;
            } elseif ($duplicate['joined'] !== null && str_contains("-{$duplicate['joined']}-", "-{$text}-")) {
                $part = $index;
            }
        }

        return $whole ?? $part;
    }

    /**
     * What a refused write is reported as: a 422 for a value its column
     * cannot hold or a unique key it collides with, and the query's own
     * exception for anything else.
     */
    private static function refusal(ResourceDescriptor $resource, QueryException $e): QueryException|ValidationException
    {
        // a value its column cannot hold: too long (22001) or out of range (22003)
        if (in_array($e->getSqlState(), ['22001', '22003'], true)) {
            $long = $e->getSqlState() === '22001';
            $field = preg_match("/column '([^']+)'/", $e->getMessage(), $m) === 1 ? array_search($m[1], $resource->columns(), true) : false;

            return ValidationException::fromViolations([new Violation(
                $field === false ? [] : [(string) $field],
                $long ? 'too_long' : 'out_of_range',
                $long ? 'is longer than the database column allows.' : 'is outside the range the database column allows.',
            )]);
        }

        if (!$e->isUniqueViolation()) {
            return $e;
        }

        $field = self::uniqueField($resource, $e->getMessage());

        if ($field !== null) {
            return ValidationException::fromViolations([new Violation([$field], 'unique', 'is already taken.')]);
        }

        return ValidationException::fromViolations([new Violation([], 'unique', 'conflicts with an existing record.')]);
    }

    /**
     * The field whose unique index refused a write: PostgreSQL names the
     * column (`Key (sku)=(…) already exists`), MySQL the index
     * (`for key 'products.products_sku_unique'`), which by convention
     * contains it. Longer column names are tried first so `slug` never
     * claims `category_slug`.
     */
    private static function uniqueField(ResourceDescriptor $resource, string $message): ?string
    {
        $columns = $resource->columns();

        if (preg_match('/Key \(([^)]+)\)=/', $message, $m) === 1) {
            $field = array_search(trim(explode(',', $m[1])[0], ' "'), $columns, true);

            if (is_string($field)) {
                return $field;
            }
        }

        // MySQL's message carries the duplicate value too (`Duplicate entry 'name' for key '…'`):
        // only the index name is searched, so a submitted value never names another field
        if (preg_match("/.*for key '([^']*)'/s", $message, $m) === 1) {
            $message = $m[1];
        }

        uasort($columns, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));

        foreach ($columns as $field => $column) {
            if (preg_match('/(?<![a-z0-9])' . preg_quote($column, '/') . '(?![a-z0-9])/i', $message) === 1) {
                return $field;
            }
        }

        return null;
    }

    /** The request's manager for the connection $resource's entity lives on. */
    /**
     * Refuses every change to a record of a resource whose entity maps
     * only readonly properties: the ORM writes them once, on create.
     */
    private static function changeable(ResourceDescriptor $resource): void
    {
        $updating = $resource->updating();

        if ($updating['possible'] !== true) {
            throw new ForbiddenOperationException("This resource's records cannot be changed once created: {$updating['reason']}.");
        }
    }

    private function manager(ResourceDescriptor $resource): EntityManager
    {
        return $this->managers->managerFor($resource->entityClass());
    }

    private function resource(ResourceDescriptor $resource): VectorResource
    {
        $instance = $this->scope->get($resource->resourceClass());

        return $instance instanceof VectorResource ? $instance : throw new \LogicException("{$resource->resourceClass()} is not a VectorResource.");
    }

    private function policy(ResourceDescriptor $resource): \Kinetis\Vector\Auth\ResourcePolicyInterface
    {
        return $this->reader->policy($resource);
    }

    /**
     * The manyToMany fields $values names: the collections a write of
     * them loads with the entity.
     *
     * @param array<string, mixed> $values
     * @return list<string>
     */
    private static function manyToManyIn(ResourceDescriptor $resource, array $values): array
    {
        return array_values(array_filter(array_keys($values), static fn (string $name): bool => ($resource->field($name)['type'] ?? null) === 'manyToMany'));
    }

    /**
     * The entities a list of identifiers names, in one query, with
     * $with loaded alongside; one missing answers not found.
     *
     * @param list<string> $ids
     * @param list<string> $with
     * @return array<string, object>
     */
    public function loadMany(ResourceDescriptor $resource, array $ids, array $with = []): array
    {
        if ($ids === []) {
            return [];
        }

        $loaded = [];

        $query = $this->manager($resource)->repository($resource->entityClass())->query()
            ->whereIn($resource->primaryKeyField(), $resource->primaryKeyType() === 'int' ? array_map(intval(...), $ids) : $ids);

        if ($with !== []) {
            $query->with(...$with);
        }

        foreach ($query->get() as $entity) {
            $loaded[$this->writer->key($resource, $entity)] = $entity;
        }

        $entities = [];

        foreach ($ids as $id) {
            $entities[$id] = $loaded[$resource->primaryKeyType() === 'int' ? (string) (int) $id : $id] ?? throw RecordNotFoundException::of($resource->slug(), $id);
        }

        return $entities;
    }

    /**
     * Flushes what an action changed and logs it.
     *
     * @param list<int|string|null> $ids
     */
    public function commitAction(ResourceDescriptor $resource, string $action, array $ids): void
    {
        $this->flush($resource);
        $this->log($resource, "action:{$action}", $ids);

        if ($ids !== []) {
            $this->audit->record($resource->slug(), array_map(strval(...), $ids), "action:{$action}", [], (string) $this->user->id(), $this->impersonator(), $this->actor->origin);
        }
    }

    /** Whoever is impersonating the user, under HTTP or in a job the impersonator started. */
    private function impersonator(): ?string
    {
        return $this->actor->impersonatorId;
    }

    /**
     * The values of a to-many relation as read off an entity: an array or
     * a collection, as a list; anything else as no values.
     *
     * @return list<mixed>
     */
    private static function listOf(mixed $value): array
    {
        if (!is_iterable($value)) {
            return [];
        }

        return array_values(is_array($value) ? $value : iterator_to_array($value));
    }

    /**
     * A date range's value with its ends in one order, from then to: the
     * audit's JSON column may keep them in another (MySQL sorts its keys).
     *
     * @param array<string, mixed> $field
     */
    private static function ends(array $field, mixed $value): mixed
    {
        // an audit entry's value arrives as the object its JSON column decoded to
        $range = $value instanceof \stdClass ? get_object_vars($value) : $value;

        return ResourceCompiler::isDateRange($field) && is_array($range) ? ['from' => $range['from'] ?? null, 'to' => $range['to'] ?? null] : $value;
    }

    /**
     * A serialized value compared loosely, `{}` and `[]` alike: an
     * `array` property holds the two as one value, so telling them apart
     * would see a change where its record has none. $depth is the levels
     * either store of the value holds (JsonDepth::stored()).
     *
     * @param positive-int $depth
     */
    private static function comparable(mixed $value, int $depth): string
    {
        return json_encode(json_decode(json_encode($value, JSON_THROW_ON_ERROR, $depth), true, $depth + 1, JSON_THROW_ON_ERROR), JSON_THROW_ON_ERROR, $depth);
    }

    /**
     * The serialized record without what is not a field value, nor the
     * resource's updated-at stamp: every save sets it, so it records no
     * change of its own, and a save that changes nothing else records no
     * entry. The created-at stamp stays.
     *
     * @param array<string, mixed> $record
     * @return array<string, mixed>
     */
    private static function auditable(ResourceDescriptor $resource, array $record): array
    {
        unset($record['_trashed'], $record['_version']);

        if (($updated = $resource->timestamps()['updated']) !== null) {
            unset($record[$updated]);
        }

        return $record;
    }

    /**
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after
     * @return array<string, array{from: mixed, to: mixed}>
     */
    private static function diff(array $before, array $after): array
    {
        $changes = [];

        foreach ($after as $field => $value) {
            $previous = $before[$field] ?? null;

            if (json_encode($previous, JSON_THROW_ON_ERROR) !== json_encode($value, JSON_THROW_ON_ERROR)) {
                $changes[$field] = ['from' => $previous, 'to' => $value];
            }
        }

        return $changes;
    }

    /** @param list<int|string|null> $ids */
    private function log(ResourceDescriptor $resource, string $action, array $ids): void
    {
        $this->vector->query()->table('vector_action_events')->insert([
            'actor_id' => (string) $this->user->id(),
            'impersonator_id' => $this->impersonator(),
            'resource' => $resource->slug(),
            'action' => $action,
            'record_ids' => json_encode(array_map(strval(...), $ids), JSON_THROW_ON_ERROR),
            'created_at' => (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s.u'),
            'origin' => $this->actor->origin,
        ]);
    }
}
