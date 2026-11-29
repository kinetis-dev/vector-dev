<?php

declare(strict_types=1);

namespace Kinetis\Vector;

/**
 * A resource's board: one column per option of a single select, in the
 * options' declared order, each holding the records with that value as
 * cards. Moving a card to another column writes the select. With a
 * position field, cards are ordered by it and may be reordered within a
 * column; without one, a column follows the resource's default sort.
 */
final readonly class Board
{
    private function __construct(
        public string $field,
        public ?string $title,
        public ?string $position,
    ) {}

    /** @param string $field a single, writable, filterable select of the resource */
    public static function on(string $field): self
    {
        return new self($field, null, null);
    }

    /** The field a card shows as its title; the resource's title field by default. */
    public function title(string $field): self
    {
        return new self($this->field, $field, $this->position);
    }

    /** A writable, sortable integer field that orders the cards of a column and records where a card is dropped. */
    public function position(string $field): self
    {
        return new self($this->field, $this->title, $field);
    }
}
