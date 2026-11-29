<?php

declare(strict_types=1);

namespace Kinetis\Vector\Registry;

use Kinetis\Vector\Exception\ResourceCompileException;
use Kinetis\Vector\Fields\Field;
use Kinetis\Vector\VectorResource;

/**
 * The list modes a resource offers beside its table: the calendar and
 * the board its hooks declare, checked against the compiled fields and
 * reduced to the field names the admin reads.
 *
 * @phpstan-type CompiledCalendar array{start: string, end: string|null, title: string, color: string|null, allDay: bool}
 * @phpstan-type CompiledBoard array{field: string, title: string, position: string|null}
 */
final class ListModeCompiler
{
    /**
     * @param array<string, array<string, mixed>> $fields the compiled fields, by name
     * @param class-string<VectorResource> $class
     * @return CompiledCalendar|null
     */
    public static function calendar(VectorResource $instance, array $fields, string $title, string $class): ?array
    {
        $calendar = $instance->calendar();

        if ($calendar === null) {
            return null;
        }

        $start = self::dateField($fields, $calendar->start, 'start', $class);

        if ($calendar->end !== null) {
            $end = self::dateField($fields, $calendar->end, 'end', $class);

            if ($calendar->end === $calendar->start) {
                throw ResourceCompileException::resource($class, "calendar() ends at \"{$calendar->end}\", the field it starts at");
            }

            if ($end['type'] !== $start['type']) {
                throw ResourceCompileException::resource($class, "calendar() ends at \"{$calendar->end}\", a {$end['type']} field, but starts at a {$start['type']} field");
            }
        }

        if ($calendar->color !== null) {
            self::colorField($fields, $calendar->color, $class);
        }

        $title = self::titleField($fields, $calendar->title ?? $title, 'calendar', $class);
        self::listed($fields, [$calendar->start, $calendar->end, $title, $calendar->color], 'calendar', $class);

        return [
            'start' => $calendar->start,
            'end' => $calendar->end,
            'title' => $title,
            'color' => $calendar->color,
            'allDay' => $calendar->allDay || $start['type'] === 'date',
        ];
    }

    /**
     * @param array<string, array<string, mixed>> $fields the compiled fields, by name
     * @param class-string<VectorResource> $class
     * @return CompiledBoard|null
     */
    public static function board(VectorResource $instance, array $fields, string $title, string $class): ?array
    {
        $board = $instance->board();

        if ($board === null) {
            return null;
        }

        $field = $fields[$board->field] ?? null;

        if ($field === null || !ResourceCompiler::isSelect($field) || ResourceCompiler::isMultiple($field) || !isset($field['column'])) {
            throw ResourceCompileException::resource($class, "board() is on \"{$board->field}\", which is not a single select field of the resource");
        }

        if (!self::writable($field)) {
            throw ResourceCompileException::resource($class, "board() is on \"{$board->field}\", which is not editable on update");
        }

        if (!in_array('eq', $field['operators'], true)) {
            throw ResourceCompileException::resource($class, "board() is on \"{$board->field}\", which is not filterable: each column lists the records with its value");
        }

        if ($board->position !== null) {
            self::positionField($fields, $board->position, $board->field, $class);
        }

        $title = self::titleField($fields, $board->title ?? $title, 'board', $class);
        self::listed($fields, [$board->field, $title, $board->position], 'board', $class);

        return [
            'field' => $board->field,
            'title' => $title,
            'position' => $board->position,
        ];
    }

    /**
     * @param array<string, array<string, mixed>> $fields
     * @return array<string, mixed>
     */
    private static function dateField(array $fields, string $name, string $end, string $class): array
    {
        $field = $fields[$name] ?? null;

        if ($field === null || !in_array($field['type'], ['date', 'datetime'], true) || !isset($field['column'])) {
            throw ResourceCompileException::resource($class, "calendar() {$end}s at \"{$name}\", which is not a date or datetime field of the resource");
        }

        if (!in_array('between', $field['operators'], true)) {
            throw ResourceCompileException::resource($class, "calendar() {$end}s at \"{$name}\", which is not filterable: the calendar lists the records of the days it shows");
        }

        return $field;
    }

    /** @param array<string, array<string, mixed>> $fields */
    private static function colorField(array $fields, string $name, string $class): void
    {
        $field = $fields[$name] ?? null;

        if ($field === null || !ResourceCompiler::isSelect($field) || ResourceCompiler::isMultiple($field)) {
            throw ResourceCompileException::resource($class, "calendar() is coloured by \"{$name}\", which is not a single select field of the resource");
        }

        if (array_filter(array_column($field['options'], 'color')) === []) {
            throw ResourceCompileException::resource($class, "calendar() is coloured by \"{$name}\", whose options have no colours; give them colors()");
        }
    }

    /** @param array<string, array<string, mixed>> $fields */
    private static function positionField(array $fields, string $name, string $board, string $class): void
    {
        $field = $fields[$name] ?? null;

        if ($name === $board || $field === null || $field['type'] !== 'number' || ($field['valueType'] ?? null) !== 'int' || !isset($field['column'])) {
            throw ResourceCompileException::resource($class, "board() positions by \"{$name}\", which is not an integer number field of the resource");
        }

        if (!self::writable($field)) {
            throw ResourceCompileException::resource($class, "board() positions by \"{$name}\", which is not editable on update");
        }

        if ($field['sortable'] !== true) {
            throw ResourceCompileException::resource($class, "board() positions by \"{$name}\", which is not sortable: each column is ordered by it");
        }
    }

    /** @param array<string, array<string, mixed>> $fields */
    private static function titleField(array $fields, string $name, string $mode, string $class): string
    {
        if (!isset($fields[$name]['column'])) {
            throw ResourceCompileException::resource($class, "{$mode}() is titled by \"{$name}\", which is not a stored field of the resource");
        }

        return $name;
    }

    /**
     * A list request serializes only the fields the index or the show page
     * shows: every field a mode reads must be one of them.
     *
     * @param array<string, array<string, mixed>> $fields
     * @param list<string|null> $names
     */
    private static function listed(array $fields, array $names, string $mode, string $class): void
    {
        foreach (array_filter($names) as $name) {
            if (array_intersect([Field::VIEW_INDEX, Field::VIEW_SHOW], $fields[$name]['views']) === []) {
                throw ResourceCompileException::resource($class, "{$mode}() reads \"{$name}\", which neither the index nor the show page shows, so a list cannot return it");
            }
        }
    }

    /** @param array<string, mixed> $field */
    private static function writable(array $field): bool
    {
        return $field['readonly'] !== true && in_array(Field::VIEW_UPDATE, $field['views'], true);
    }

    /**
     * The list modes as a user who may not see $hidden sees them: a mode
     * whose placing field is hidden goes, an optional field that is
     * hidden is dropped, and a hidden title falls back to $title.
     *
     * @param array<string, mixed> $data the compiled resource
     * @param list<string> $hidden
     * @return array<string, mixed>
     */
    public static function without(array $data, array $hidden, string $title): array
    {
        $calendar = $data['calendar'] ?? null;
        $board = $data['board'] ?? null;

        if (is_array($calendar)) {
            $data['calendar'] = self::calendarWithout($calendar, $hidden, $title);
        }

        if (is_array($board)) {
            $data['board'] = self::boardWithout($board, $hidden, $title);
        }

        return $data;
    }

    /**
     * @param array<array-key, mixed> $calendar
     * @param list<string> $hidden
     * @return array<array-key, mixed>|null
     */
    private static function calendarWithout(array $calendar, array $hidden, string $title): ?array
    {
        if (self::gone($calendar['start'], $hidden)) {
            return null;
        }

        return [
            ...$calendar,
            'end' => self::gone($calendar['end'], $hidden) ? null : $calendar['end'],
            'color' => self::gone($calendar['color'], $hidden) ? null : $calendar['color'],
            'title' => self::gone($calendar['title'], $hidden) ? $title : $calendar['title'],
        ];
    }

    /**
     * @param array<array-key, mixed> $board
     * @param list<string> $hidden
     * @return array<array-key, mixed>|null
     */
    private static function boardWithout(array $board, array $hidden, string $title): ?array
    {
        if (self::gone($board['field'], $hidden)) {
            return null;
        }

        return [
            ...$board,
            'position' => self::gone($board['position'], $hidden) ? null : $board['position'],
            'title' => self::gone($board['title'], $hidden) ? $title : $board['title'],
        ];
    }

    /** @param list<string> $hidden */
    private static function gone(?string $name, array $hidden): bool
    {
        return $name !== null && in_array($name, $hidden, true);
    }
}
