<?php

declare(strict_types=1);

namespace Kinetis\Vector\Write;

use DateTimeImmutable;
use DateTimeZone;
use Kinetis\Validation\Exception\ValidationException;
use Kinetis\Validation\Violation;
use Kinetis\Vector\Fields\Field;
use Kinetis\Vector\Registry\ResourceDescriptor;
use Kinetis\Vector\Translation\VectorViolations;
use ReflectionClass;
use ReflectionProperty;

/**
 * The default way a resource's values reach an entity: the entity is
 * allocated without its constructor (exactly as the ORM hydrates one)
 * and each field's property is written by reflection. Every mapped
 * property the resource does not administer keeps its declared default
 * or becomes null where nullable; the compiler already refused a
 * resource whose entity has a property this cannot satisfy.
 *
 * An #[Embedded] value is written whole: its fields are named by their
 * path (`price.amount`), and a write that names any of them builds a new
 * #[Embeddable] object from those values over the ones it held, nested
 * values the same way. A value that may be null is null exactly when
 * every column under it is, as the ORM loads it.
 *
 * Holds only immutable reflection per class, so one instance serves a
 * worker; it never retains an entity.
 */
final class EntityWriter
{
    /** @var array<class-string, array<string, ReflectionProperty>> */
    private array $properties = [];

    /**
     * @param array<string, mixed> $values field name => converted value
     * @throws ValidationException when an embedded value is left without a column it requires
     */
    public function instantiate(ResourceDescriptor $resource, array $values): object
    {
        $class = $resource->entityClass();
        $entity = (new ReflectionClass($class))->newInstanceWithoutConstructor();
        $outermost = self::outermost($resource);
        // a timestamp is left uninitialized: stamp() is its one writer, which a readonly one requires
        $stamped = array_filter($resource->timestamps());

        foreach ($this->propertiesOf($class) as $name => $property) {
            if (in_array($name, $stamped, true)) {
                continue;
            }

            if (isset($outermost[$name])) {
                $property->setValue($entity, $this->embedded($resource, $name, $values, null));
            } elseif (array_key_exists($name, $values)) {
                $property->setValue($entity, $values[$name]);
            } elseif (!$property->hasDefaultValue() && !$property->isInitialized($entity)) {
                $mapped = $resource->entityProperties()[$name] ?? null;

                if ($mapped !== null && $mapped['nullable'] && in_array($mapped['kind'], ['column', 'belongsTo'], true)) {
                    $property->setValue($entity, null);
                }
                // an inverse or join collection stays uninitialized: the ORM admits that on a new entity
            }
        }

        return $entity;
    }

    /**
     * @param array<string, mixed> $values field name => converted value
     * @throws ValidationException when an embedded value is left without a column it requires
     */
    public function assign(ResourceDescriptor $resource, object $entity, array $values): void
    {
        $properties = $this->propertiesOf($resource->entityClass());

        foreach (array_keys(self::outermost($resource)) as $name) {
            if (isset($properties[$name]) && self::touches($name, $values)) {
                $current = $properties[$name]->isInitialized($entity) ? $properties[$name]->getValue($entity) : null;
                $properties[$name]->setValue($entity, $this->embedded($resource, $name, $values, is_object($current) ? $current : null));
            }
        }

        foreach ($values as $name => $value) {
            if (isset($properties[$name])) {
                $properties[$name]->setValue($entity, $value);
            }
        }
    }

    /**
     * The outermost embedded value $name, every column it leaves without a
     * value it requires reported at once.
     *
     * @param array<string, mixed> $values
     * @throws ValidationException
     */
    private function embedded(ResourceDescriptor $resource, string $name, array $values, ?object $current): ?object
    {
        $violations = [];
        $value = $this->compose($resource, $name, $values, $current, $violations);

        if ($violations !== []) {
            throw ValidationException::fromViolations($violations);
        }

        return $value;
    }

    /**
     * The embedded value at $path: the one it held when the write names
     * none of its fields, null when it may be and every column under it,
     * nested values' included, is empty, and otherwise a new object of its
     * #[Embeddable] class with each column the write names, or the one it
     * held.
     *
     * @param array<string, mixed> $values
     * @param list<Violation> $violations each column left without a value it requires
     */
    private function compose(ResourceDescriptor $resource, string $path, array $values, ?object $current, array &$violations): ?object
    {
        $embedded = array_column($resource->embeddeds(), null, 'name')[$path];

        if (!self::touches($path, $values) && ($current !== null || $embedded['nullable'])) {
            return $current;
        }

        // as the ORM decides it: a value that may be null is null when every column under it, nested ones included, is
        if ($embedded['nullable'] && $this->absent($resource, $path, $values, $current)) {
            return null;
        }

        $object = (new ReflectionClass($embedded['class']))->newInstanceWithoutConstructor();
        $nested = array_column($resource->embeddeds(), null, 'name');
        $columns = $resource->entityProperties();
        $missing = [];

        foreach ($this->propertiesOf($embedded['class']) as $name => $property) {
            $at = "{$path}.{$name}";
            $held = self::heldBy($property, $current);

            if (!isset($nested[$at]) && !isset($columns[$at])) {
                continue;
            }

            $value = $this->member($resource, isset($nested[$at]), $at, $values, $held, $violations);

            if (!self::place($object, $property, $value)) {
                $missing[] = $at;
            }
        }

        foreach ($missing as $at) {
            $violations[] = VectorViolations::of([$at], 'vector_required.while_value', ['field' => mb_strtolower(Field::labelFrom($path))]);
        }

        return $object;
    }

    /** The value $property holds in $current, or null where there is no object or it holds none. */
    private static function heldBy(ReflectionProperty $property, ?object $current): mixed
    {
        return $current !== null && $property->isInitialized($current) ? $property->getValue($current) : null;
    }

    /**
     * The value of the member at $at of a new embedded object: a nested
     * value composed the same way, or the column as the write names it,
     * or as it held.
     *
     * @param array<string, mixed> $values
     * @param list<Violation> $violations each column left without a value it requires
     */
    private function member(ResourceDescriptor $resource, bool $nested, string $at, array $values, mixed $held, array &$violations): mixed
    {
        if ($nested) {
            return $this->compose($resource, $at, $values, is_object($held) ? $held : null, $violations);
        }

        return array_key_exists($at, $values) ? $values[$at] : $held;
    }

    /**
     * Whether $property of $object is satisfied by $value: written when it
     * is a value or the type admits null, and otherwise left to the
     * property's default, false when it has none.
     */
    private static function place(object $object, ReflectionProperty $property, mixed $value): bool
    {
        if ($value !== null) {
            $property->setValue($object, $value);

            return true;
        }

        if ($property->getType()?->allowsNull() === true) {
            $property->setValue($object, null);

            return true;
        }

        return $property->hasDefaultValue();
    }

    /**
     * Whether every column under $path, nested values' included, is empty:
     * each as the write names it, or as the value it held.
     *
     * @param array<string, mixed> $values
     */
    private function absent(ResourceDescriptor $resource, string $path, array $values, ?object $current): bool
    {
        foreach (array_keys($resource->entityProperties()) as $name) {
            if (!str_starts_with($name, "{$path}.")) {
                continue;
            }

            $value = array_key_exists($name, $values) ? $values[$name] : $this->held($current, substr($name, strlen($path) + 1));

            if ($value !== null) {
                return false;
            }
        }

        return true;
    }

    /** The value at a dotted $path inside $object, or null where any step holds none. */
    private function held(?object $object, string $path): mixed
    {
        $value = $object;

        foreach (explode('.', $path) as $step) {
            if (!is_object($value)) {
                return null;
            }

            $property = $this->propertiesOf($value::class)[$step] ?? null;
            $value = $property !== null && $property->isInitialized($value) ? $property->getValue($value) : null;
        }

        return $value;
    }

    /**
     * The entity properties holding an embedded value, by name.
     *
     * @return array<string, true>
     */
    private static function outermost(ResourceDescriptor $resource): array
    {
        $names = [];

        foreach ($resource->embeddeds() as $embedded) {
            if (!str_contains($embedded['name'], '.')) {
                $names[$embedded['name']] = true;
            }
        }

        return $names;
    }

    /** @param array<string, mixed> $values */
    private static function touches(string $path, array $values): bool
    {
        return array_any(array_keys($values), static fn (string|int $name): bool => str_starts_with((string) $name, "{$path}."));
    }

    public function stamp(ResourceDescriptor $resource, object $entity, string $property): void
    {
        $properties = $this->propertiesOf($resource->entityClass());

        // a readonly one a resource's create() hook already set keeps that value
        if (isset($properties[$property]) && !($properties[$property]->isReadOnly() && $properties[$property]->isInitialized($entity))) {
            $properties[$property]->setValue($entity, new DateTimeImmutable('now', new DateTimeZone('UTC')));
        }
    }

    /**
     * The record's key as the read side spells it: the identifier's
     * column value, through its converter's toDatabase() when the entity
     * holds it as a value object.
     */
    public function key(ResourceDescriptor $resource, object $entity): string
    {
        $value = $this->read($entity, $resource->primaryKeyField());
        $converter = $resource->primaryKeyConverter();

        if (is_object($value) && $converter !== null) {
            $value = (new $converter())->toDatabase($value);
        }

        return is_scalar($value) ? (string) $value : '';
    }

    public function read(object $entity, string $property): mixed
    {
        $properties = $this->propertiesOf($entity::class);

        return isset($properties[$property]) && $properties[$property]->isInitialized($entity)
            ? $properties[$property]->getValue($entity)
            : null;
    }

    /**
     * @param class-string $class
     * @return array<string, ReflectionProperty>
     */
    private function propertiesOf(string $class): array
    {
        if (!isset($this->properties[$class])) {
            $properties = [];

            foreach ((new ReflectionClass($class))->getProperties() as $property) {
                if (!$property->isStatic()) {
                    $properties[$property->getName()] = $property;
                }
            }

            $this->properties[$class] = $properties;
        }

        return $this->properties[$class];
    }
}
