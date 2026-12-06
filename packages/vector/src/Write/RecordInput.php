<?php

declare(strict_types=1);

namespace Kinetis\Vector\Write;

use Kinetis\Validation\Exception\ValidationException;
use Kinetis\Validation\Violation;
use Kinetis\Vector\Database\JsonDepth;
use Kinetis\Vector\Registry\ResourceCompiler;
use Kinetis\Vector\Registry\ResourceDescriptor;
use Kinetis\Vector\Translation\VectorViolations;

/**
 * Validates a request body against a resource and converts it to the
 * values an entity holds: enum cases, UTC instants, related entities.
 * Every failure across every field is collected into the framework's
 * own ValidationException, so the 422 document is the standard one.
 *
 * Rules run as the framework runs them: each `{constraint, args}` pair
 * becomes a fresh, pure Constraint instance and checks the raw value.
 */
final readonly class RecordInput
{
    public function __construct(
        private ValueConverter $converter,
        private \Kinetis\Vector\Files\FileService $files,
        private \Kinetis\Vector\Files\VectorStorage $storage,
        private \Kinetis\Vector\Query\ResourceService $service,
        private \Kinetis\Vector\RichText\Document $document,
        private JsonDepth $depth,
    ) {}

    /**
     * A field whose conditions hide or disable it under the submitted
     * form is skipped, not written; one whose requiredWhen holds must end
     * up non-empty. On create, a field the request leaves out takes its
     * default, validated like a value that was sent.
     *
     * @param array<array-key, mixed> $payload the decoded JSON object
     * @param array<string, mixed> $current the stored record, serialized, when updating
     * A columns-mode flag group is returned under its own name, as the
     * object of every flag, and under each flag's property name, as that
     * flag's bool: create() and apply() receive both. A date range is
     * returned the same way: as `{from, to}` (or null) under its name,
     * and each end under its property's.
     *
     * @return array<string, mixed> field name => converted value, for every field the payload named
     * @throws ValidationException
     */
    public function validate(ResourceDescriptor $resource, array $payload, bool $partial, array $current = []): array
    {
        $values = [];
        $violations = [];
        $view = $partial ? 'update' : 'create';

        // a new record starts from each field's default, as the form shows it; one the request sends wins
        if (!$partial) {
            $payload = self::withDefaults($resource, $payload);
        }
        // The form the user saw: the stored record overlaid with what arrives,
        // which is what visibleWhen / requiredWhen / disabledWhen read.
        $states = Conditions::states($resource->fields(), [...$current, ...array_intersect_key($payload, $resource->fields())]);

        foreach ($payload as $name => $raw) {
            $name = (string) $name;

            if ($name === 'version') {
                continue; // the optimistic-lock token, read by the writer
            }

            array_push($violations, ...$this->field($resource, $name, $raw, $view, $states[$name] ?? null, $current, $values));
        }

        // the fields the payload's own values were refused for, as of now: the checks below skip them
        $reported = static fn (string $name): bool => array_any($violations, static fn (Violation $v): bool => $v->path === [$name]);

        array_push($violations, ...$this->dependentChoices($resource, $payload, $values, $current, $reported));

        if (!$partial) {
            array_push($violations, ...self::missingOnCreate($resource, $states, $values, $reported));
        }

        array_push($violations, ...self::missingRequired($resource, $states, $view, $values, $current, $reported));

        if ($violations !== []) {
            throw ValidationException::fromViolations($violations);
        }

        return $values;
    }

    /**
     * @param array<array-key, mixed> $payload
     * @return array<array-key, mixed> the payload with the default of every field it leaves out
     */
    private static function withDefaults(ResourceDescriptor $resource, array $payload): array
    {
        foreach ($resource->fields() as $name => $field) {
            if (($field['hasDefault'] ?? false) === true && !array_key_exists($name, $payload) && $field['readonly'] !== true && in_array('create', $field['views'], true)) {
                $payload[$name] = $field['default'];
            }
        }

        return $payload;
    }

    /**
     * One value the payload sends: converted into $values, skipped, or
     * what is wrong with it.
     *
     * @param array{visible: bool, required: bool, disabled: bool}|null $state
     * @param array<string, mixed> $current
     * @param array<string, mixed> $values
     * @param-out array<string, mixed> $values
     * @return list<Violation>
     */
    private function field(ResourceDescriptor $resource, string $name, mixed $raw, string $view, ?array $state, array $current, array &$values): array
    {
        $field = $resource->field($name);

        // a child repeater's rows are written with the record, by RecordWriter, never as a value
        if ($field === null || !in_array($view, $field['views'], true) || in_array($field['type'], ['hasOne', 'hasMany'], true) || ResourceCompiler::isChildRepeater($field)) {
            return [VectorViolations::of([$name], 'vector_unexpected_field.not_field_resource_accepts')];
        }

        if ($state !== null && (!$state['visible'] || $state['disabled'])) {
            return []; // the form neither shows nor edits it now, so its value is not written
        }

        if ($field['readonly'] === true) {
            return [VectorViolations::of([$name], 'vector_read_only.read_only')];
        }

        if (ValueConverter::keepsStoredPassword($field, $raw)) {
            return []; // nothing typed into a hashed password: the stored hash stays; a create still reports it required
        }

        // With storage configured, a new file value must be a key the upload endpoint issued for this field.
        if (in_array($field['type'], ['file', 'image'], true) && is_string($raw) && $raw !== '' && $raw !== ($current[$name] ?? null)
            && $this->storage->available() && !$this->files->issued($resource, $name, $raw)) {
            return [VectorViolations::of([$name], 'vector_invalid_file.not_file_uploaded_field')];
        }

        if ($field['type'] === 'richtext') {
            return $this->richText($resource, $field, $raw, $current, $values);
        }

        try {
            $values[$name] = $this->converter->convert($field, $raw);
        } catch (InputViolation $e) {
            // a JSON repeater's rows or a list of tags report each part at its own path
            return array_map(static fn (Violation $v): Violation => $v->under($name), $e->all());
        }

        // a document (or a JSON repeater's rows) is stored, audited and answered only as deep as JsonDepth allows
        if (in_array($field['type'], ['json', 'repeater'], true) && JsonDepth::levels($values[$name]) > ($max = $this->depth->forField($resource))) {
            unset($values[$name]);

            return [JsonDepth::tooDeep($max)->under($name)];
        }

        self::spread($field, $name, $values);

        return array_map(static fn (Violation $v): Violation => $v->under($name), $this->converter->violationsOfRules($field, $raw));
    }

    /**
     * The properties a field's converted value writes besides its own:
     * a flag group in columns mode writes each flag's bool property, a
     * date range its two ends' properties.
     *
     * @param array<string, mixed> $field
     * @param array<string, mixed> $values
     * @param-out array<string, mixed> $values
     */
    private static function spread(array $field, string $name, array &$values): void
    {
        foreach (array_keys($field['flags'] ?? []) as $key) {
            $values[(string) $key] = $values[$name][$key];
        }

        if (ResourceCompiler::isDateRange($field)) {
            $range = is_array($values[$name]) ? $values[$name] : ['from' => null, 'to' => null];
            $values[(string) $field['range']['from']] = $range['from'];
            $values[(string) $field['range']['to']] = $range['to'];
        }
    }

    /**
     * @param array<array-key, mixed> $payload
     * @param array<string, mixed> $values
     * @param array<string, mixed> $current
     * @param \Closure(string): bool $reported
     * @return list<Violation>
     */
    private function dependentChoices(ResourceDescriptor $resource, array $payload, array $values, array $current, \Closure $reported): array
    {
        $violations = [];

        foreach ($resource->fields() as $name => $field) {
            $depends = $field['relation']['dependsOn'] ?? null;

            if ($depends !== null && !$reported($name) && !$reported($depends['field'])) {
                $violation = $this->dependentChoice($resource, $name, $depends, $payload, $values, $current);

                if ($violation !== null) {
                    $violations[] = $violation;
                }
            }
        }

        return $violations;
    }

    /**
     * Every field a create must set that the request leaves out.
     *
     * @param array<string, array{visible: bool, required: bool, disabled: bool}> $states
     * @param array<string, mixed> $values
     * @param \Closure(string): bool $reported
     * @return list<Violation>
     */
    private static function missingOnCreate(ResourceDescriptor $resource, array $states, array $values, \Closure $reported): array
    {
        $violations = [];

        foreach ($resource->fields() as $name => $field) {
            $state = $states[$name] ?? null;
            $hidden = $state !== null && (!$state['visible'] || $state['disabled']);

            if (!$hidden && self::requiredOnCreate($field) && !array_key_exists($name, $values) && !$reported($name)) {
                $violations[] = VectorViolations::of([$name], 'vector_required.required');
            }
        }

        return $violations;
    }

    /**
     * Every field whose requiredWhen holds, shown and editable, that the
     * write would leave empty.
     *
     * @param array<string, array{visible: bool, required: bool, disabled: bool}> $states
     * @param array<string, mixed> $values
     * @param array<string, mixed> $current
     * @param \Closure(string): bool $reported
     * @return list<Violation>
     */
    private static function missingRequired(ResourceDescriptor $resource, array $states, string $view, array $values, array $current, \Closure $reported): array
    {
        $violations = [];

        foreach ($states as $name => $state) {
            $field = $resource->fields()[$name];

            if (!$state['required'] || !$state['visible'] || $state['disabled'] || !in_array($view, $field['views'], true) || $reported($name)) {
                continue;
            }

            $final = array_key_exists($name, $values) ? $values[$name] : ($current[$name] ?? null);

            if (Conditions::isEmpty($final)) {
                $violations[] = VectorViolations::of([$name], 'vector_required.required');
            }
        }

        return $violations;
    }

    /**
     * A dependent choice written or left in place must be one the options
     * offer for the dependency's value. Only a change to either side is
     * checked, so a record stored before the rule still saves unchanged.
     *
     * @param array{field: string, on: string, label: string, column: string} $depends
     * @param array<array-key, mixed> $payload
     * @param array<string, mixed> $values
     * @param array<string, mixed> $current
     */
    private function dependentChoice(ResourceDescriptor $resource, string $name, array $depends, array $payload, array $values, array $current): ?Violation
    {
        $other = $depends['field'];
        $choice = array_key_exists($name, $values) ? self::key($payload[$name] ?? null) : self::key($current[$name] ?? null);
        $value = array_key_exists($other, $values) ? self::key($payload[$other] ?? null) : self::key($current[$other] ?? null);
        $changed = (array_key_exists($name, $values) && $choice !== self::key($current[$name] ?? null))
            || (array_key_exists($other, $values) && $value !== self::key($current[$other] ?? null));

        if (!$changed || $choice === null) {
            return null;
        }

        try {
            $allowed = $value !== null && $this->service->dependentChoiceAllowed(
                $resource->fields()[$name],
                $this->converter->fromQuery($resource->fields()[$name], (string) $choice),
                $this->converter->fromQuery($resource->fields()[$other], (string) $value),
            );
        } catch (InputViolation) {
            $allowed = false;
        }

        return $allowed ? null : VectorViolations::of([$name], 'vector_invalid_choice.depends_on', ['dependsOn' => $other, 'field' => mb_strtolower($depends['label'])]);
    }

    /** A relation or scalar value as the key it compares by: `{id, label}` is its id. */
    private static function key(mixed $value): int|string|null
    {
        if (is_array($value)) {
            $value = $value['id'] ?? null;
        }

        return match (true) {
            is_int($value), is_string($value) && $value !== '' => $value,
            is_bool($value) => (int) $value,
            default => null,
        };
    }

    /**
     * A rich-text value: its JSON document checked against the field's
     * schema, images only from keys issued for its image field (or
     * already in the stored document), an empty document as no value.
     * Stored as the document, or as HTML rendered through the schema when
     * the field stores HTML; its plain text fills the text property.
     *
     * @param array<string, mixed> $field
     * @param array<string, mixed> $current
     * @param array<string, mixed> $values
     * @param-out array<string, mixed> $values
     * @return list<Violation>
     */
    private function richText(ResourceDescriptor $resource, array $field, mixed $raw, array $current, array &$values): array
    {
        $name = (string) $field['name'];
        $rich = $field['richtext'];

        if ($raw !== null && !is_string($raw)) {
            return [VectorViolations::of([$name], 'vector_invalid_document.document_json_text')];
        }

        $raw = $raw === null || $raw === '' || $this->document->isEmpty($raw) ? null : $raw;
        $problems = $raw === null ? [] : $this->documentProblems($resource, $field, $raw, $current);

        if ($problems !== []) {
            return $problems;
        }

        $violations = array_map(static fn (Violation $v): Violation => $v->under($name), $this->converter->violationsOfRules($field, $raw));

        if ($violations !== []) {
            return $violations;
        }

        $values[$name] = match (true) {
            $raw === null => null,
            $rich['storesHtml'] => $this->document->toHtml($raw, $rich['features']),
            default => $raw,
        };

        $textField = $rich['textField'] ?? null;

        if (is_string($textField)) {
            $values[$textField] = $raw === null ? null : $this->document->toPlainText($raw);
        }

        return [];
    }

    /**
     * A rich-text document checked against its field's schema, images
     * only from keys issued for its image field or already in the stored
     * document.
     *
     * @param array<string, mixed> $field
     * @param array<string, mixed> $current
     * @return list<Violation>
     */
    private function documentProblems(ResourceDescriptor $resource, array $field, string $raw, array $current): array
    {
        $name = (string) $field['name'];
        $rich = $field['richtext'];
        $stored = $this->document->imageKeys(is_string($current[$name] ?? null) ? $current[$name] : null);
        $imageField = $rich['imageField'];
        $allowed = fn (string $key): bool => in_array($key, $stored, true)
            || ($imageField !== null && ($this->storage->available()
                ? $this->files->issued($resource, $imageField, $key)
                : str_starts_with($key, "vector/{$resource->slug()}/{$imageField}/")));

        return array_map(static fn (Violation $v): Violation => $v->under($name), $this->document->validate($raw, $rich['features'], $rich['maxBytes'], $allowed));
    }

    /** @param array<string, mixed> $field */
    public static function requiredOnCreate(array $field): bool
    {
        if ($field['readonly'] === true || !in_array('create', $field['views'], true)) {
            return false;
        }

        if (in_array($field['type'], ['hasOne', 'hasMany', 'manyToMany', 'id'], true) || ResourceCompiler::isChildRepeater($field)) {
            return false;
        }

        // a JSON repeater that must hold rows needs them sent
        if ($field['type'] === 'repeater' && $field['repeater']['min'] > 0) {
            return true;
        }

        if ($field['nullable'] ?? true) {
            return array_any($field['rules'], static fn (array $rule): bool => str_ends_with($rule['constraint'], '\\NotBlank'));
        }

        return true;
    }
}
