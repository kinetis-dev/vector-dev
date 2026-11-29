// The board's arithmetic: its columns, and the positions a dropped card
// takes. Nested under utils/ so Nuxt does not auto-import them: they are
// not part of the layer's public API.
import type { VectorBoard, VectorResource } from '#vector/app/types/vector'

/** One column of a board: an option of its select, in the options' order. */
export interface BoardColumn {
    value: string | number
    label: string
    color: string | null
}

/** The columns of a board: its select's options, in the order they are declared. */
export function boardColumns(resource: VectorResource, board: VectorBoard): BoardColumn[] {
    const field = resource.fields.find(f => f.name === board.field)

    return (field?.options ?? []).map(o => ({ value: o.value, label: o.label, color: o.color ?? null }))
}

/** A card's identity and the position it holds now. */
export interface Positioned {
    id: string | number
    position: number
}

/** The position right after $before, or one before $after when it is the first card, or 0 in an empty column. */
function besidePosition(before: Positioned | undefined, after: Positioned | undefined): number {
    if (before) return before.position + 1
    if (after) return after.position - 1

    return 0
}

/**
 * Where a card dropped at $index of a column's $cards (the moved card
 * not among them) goes: right after the card before it (0 at the top of
 * an empty column, one before the first card otherwise), and the cards
 * after it that would no longer follow it move down one at a time, as
 * few as keep the column in order. Returns the moved card's position,
 * every other card whose position changes, and $reachesEnd: whether the
 * result runs past the last of $cards (the card dropped after it, or the
 * renumbering through it without finding a gap), so that a card not
 * among them, further down the column, could share or precede a
 * position given here.
 */
export function placement(cards: Positioned[], index: number): { position: number, renumbered: Positioned[], reachesEnd: boolean } {
    let position = besidePosition(cards[index - 1], cards[index])
    if (position < 0) position = 0

    const renumbered: Positioned[] = []
    let last = position

    for (const card of cards.slice(index)) {
        if (card.position > last) return { position, renumbered, reachesEnd: false }
        last += 1
        renumbered.push({ id: card.id, position: last })
    }

    return { position, renumbered, reachesEnd: true }
}
