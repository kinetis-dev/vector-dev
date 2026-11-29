<?php

declare(strict_types=1);

namespace Kinetis\Vector;

/**
 * A resource's calendar: its records as events on a month, week or day
 * grid, from a Date or DateTime start field to an optional end field of
 * the same type. A Date start makes all-day events; a DateTime start
 * makes timed ones unless allDay() says otherwise. The compiler checks
 * every field it names.
 */
final readonly class Calendar
{
    private function __construct(
        public string $start,
        public ?string $end,
        public ?string $title,
        public ?string $color,
        public bool $allDay,
    ) {}

    /** @param string $start a filterable Date or DateTime field of the resource */
    public static function on(string $start): self
    {
        return new self($start, null, null, null, false);
    }

    /** Where an event ends: a filterable field of the same type as the start. */
    public function end(string $field): self
    {
        return new self($this->start, $field, $this->title, $this->color, $this->allDay);
    }

    /** The field an event shows as its title; the resource's title field by default. */
    public function title(string $field): self
    {
        return new self($this->start, $this->end, $field, $this->color, $this->allDay);
    }

    /** A single select whose option colours colour the events; the theme's primary colour otherwise. */
    public function color(string $field): self
    {
        return new self($this->start, $this->end, $this->title, $field, $this->allDay);
    }

    /** Shows DateTime events as all-day ones, on the days they span, without a time of day. */
    public function allDay(bool $allDay = true): self
    {
        return new self($this->start, $this->end, $this->title, $this->color, $allDay);
    }
}
