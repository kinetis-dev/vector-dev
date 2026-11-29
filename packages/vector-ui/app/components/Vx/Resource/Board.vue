<script setup lang="ts">
import { useRtl } from 'vuetify'
import type { VectorField, VectorFilterQuery, VectorRecord, VectorResource, VectorSort } from '#vector/app/types/vector'
import { boardColumns, placement, type BoardColumn, type Positioned } from '#vector/app/utils/internal/board'
import { moveFailure, withCondition } from '#vector/app/utils/internal/listModes'
import { prefillQuery } from '#vector/app/utils/internal/prefill'

// The board: a column per option of the resource's board select, each
// listing the records with that value as cards, a page at a time. A card
// dragged to another column writes the select; with a position field it
// is also placed where it is dropped, the cards after it renumbered, in
// one changeset. The move shows at once and is undone if the server
// refuses it. Writes that share a card are sent one after another.
const props = defineProps<{ resource: VectorResource, filter: VectorFilterQuery, q?: string }>()

const appConfig = useAppConfig()
const { t, noun } = useVectorT()
const notifications = useVectorNotifications()
const client = useVectorResource(() => props.resource.slug)

const board = computed(() => props.resource.board!)
const columns = computed(() => boardColumns(props.resource, board.value))
const fieldOf = (name: string) => props.resource.fields.find(f => f.name === name)
const selectField = computed(() => fieldOf(board.value.field)!)
const position = computed(() => board.value.position)

/** The few table columns a card shows under its title. */
const cardFields = computed<VectorField[]>(() => props.resource.table.columns
    .filter(name => ![board.value.title, board.value.field, board.value.position, props.resource.primaryKey.field].includes(name))
    .map(fieldOf)
    .filter((f): f is VectorField => f !== undefined && !['hasMany', 'manyToMany', 'repeater', 'richtext', 'json'].includes(f.type))
    .slice(0, 3))
/** What a card reads: its title, the select, the position and the fields it shows. */
const listed = computed(() => [...new Set([board.value.title, board.value.field, ...(position.value ? [position.value] : []), ...cardFields.value.map(f => f.name)])])
/**
 * A column's order: by position (the default sort without one), then by
 * the primary key, so cards that share a position keep one order from
 * page to page. The key is asked for only when it is sortable; the server
 * breaks ties by it either way.
 */
const sort = computed<VectorSort[]>(() => {
    const order: VectorSort[] = position.value ? [{ field: position.value, order: 'asc' }] : [...props.resource.table.defaultSort]
    const pk = props.resource.primaryKey.field
    if (fieldOf(pk)?.sortable === true && !order.some(s => s.field === pk)) order.push({ field: pk, order: 'asc' })

    return order
})

/** Dragging needs the right to update and a select the update form writes. */
const movable = computed(() => props.resource.permissions.update && !selectField.value.readonly && selectField.value.views.includes('update'))
const creatable = computed(() => props.resource.permissions.create && !selectField.value.readonly && selectField.value.views.includes('create'))

// --- loading ----------------------------------------------------------
interface ColumnState { items: VectorRecord[], page: number, total: number | null, hasMore: boolean, loading: boolean }
const key = String
const state = reactive<Record<string, ColumnState>>({})
let generation = 0

async function loadColumn(column: BoardColumn, more = false) {
    const own = generation
    state[key(column.value)] ??= { items: [], page: 0, total: null, hasMore: false, loading: false }
    // through the reactive record, so the column re-renders
    const s = state[key(column.value)]!
    const page = more ? s.page + 1 : 1
    s.loading = true

    try {
        const result = await client.list({
            page, perPage: props.resource.table.perPage, sort: sort.value, q: props.q || undefined, columns: listed.value,
            filter: withCondition(props.filter, { [board.value.field]: { eq: String(column.value) } }),
        })
        if (own !== generation) return

        const seen = new Set(more ? s.items.map(i => i.id) : [])
        s.items = more ? [...s.items, ...result.data.filter(i => !seen.has(i.id))] : result.data
        s.page = page
        s.total = result.total
        s.hasMore = result.hasMore ?? (result.lastPage !== null && page < result.lastPage)
    } catch (error) {
        if (own === generation) notifications.error(vectorErrorMessage(error))
    } finally {
        if (own === generation) s.loading = false
    }
}

function loadAll() {
    generation++
    for (const column of columns.value) void loadColumn(column)
}

watch(() => [props.filter, props.q], loadAll, { deep: true, immediate: true })

// refreshNuxtData('vector.list.<slug>') reloads the board as it does the table
const stopRefresh = useNuxtApp().hook('app:data:refresh', (keys) => {
    if (!keys || keys.includes(`vector.list.${props.resource.slug}`)) loadAll()
})
onBeforeUnmount(stopRefresh)

// --- opening and creating ---------------------------------------------
const base = computed(() => `${appConfig.vector.basePath}/r/${props.resource.slug}`)

function open(record: VectorRecord) {
    void navigateTo(`${base.value}/${encodeURIComponent(String(record.id))}`)
}

function create(column: BoardColumn) {
    void navigateTo({ path: `${base.value}/create`, query: prefillQuery({ [board.value.field]: column.value }) })
}

const titleOf = (record: VectorRecord) => {
    const value = record[board.value.title]
    return value === null || value === undefined || value === '' ? `#${record.id}` : String(value)
}

// --- moving -----------------------------------------------------------
/** Where a card would go: a column, and its index there among the other cards. */
interface BoardTarget { column: string, index: number }

const scroller = ref<HTMLElement | null>(null)
const announcement = ref('')
const { isRtl } = useRtl()

const columnOf = (record: VectorRecord) => key(record[board.value.field] as string | number)
const cardsIn = (column: string, without?: VectorRecord) => (state[column]?.items ?? []).filter(i => i.id !== without?.id)

const drag = useVectorDrag<VectorRecord, BoardTarget>({
    enabled: record => movable.value && record._trashed !== true,
    hitTest(x, y, record) {
        const element = document.elementFromPoint(x, y)?.closest<HTMLElement>('[data-vx-board-column]')
        const column = element?.dataset.vxBoardColumn
        if (!element || column === undefined) return null
        if (!position.value) return { column, index: 0 }

        // before the first card whose middle is below the pointer
        const cards = [...element.querySelectorAll<HTMLElement>('[data-vx-card]')].filter(c => c.dataset.vxCard !== String(record.id))
        const index = cards.findIndex(c => { const r = c.getBoundingClientRect(); return y < r.top + r.height / 2 })

        return { column, index: index === -1 ? cards.length : index }
    },
    scrollers: (x, y) => [scroller.value, document.elementFromPoint(x, y)?.closest<HTMLElement>('[data-vx-board-column]')?.querySelector<HTMLElement>('.vx-board-cards')],
    step(target, direction, record) {
        const keys = columns.value.map(c => key(c.value))
        const at = keys.indexOf(target.column)

        if (direction === 'left' || direction === 'right') {
            const next = keys[at + ((direction === 'right') !== isRtl.value ? 1 : -1)]
            if (next === undefined) return null
            return { column: next, index: position.value ? Math.min(target.index, cardsIn(next, record).length) : 0 }
        }

        if (!position.value) return null
        const index = target.index + (direction === 'down' ? 1 : -1)

        return index < 0 || index > cardsIn(target.column, record).length ? null : { column: target.column, index }
    },
    drop: (record, target) => void move(record, target),
})

/** Where a card stands now, as a target: its column and index. */
function startOf(record: VectorRecord): BoardTarget {
    const column = columnOf(record)

    return { column, index: Math.max(0, (state[column]?.items ?? []).findIndex(i => i.id === record.id)) }
}

function onCardKey(event: KeyboardEvent, record: VectorRecord) {
    const before = drag.dragging.value
    if (drag.keydown(event, record, () => startOf(record))) {
        const target = drag.target.value
        const label = (column: string) => columns.value.find(c => key(c.value) === column)?.label ?? column
        if (!before && drag.dragging.value) announcement.value = t('list.move.picked', { title: titleOf(record) })
        else if (drag.dragging.value && target) announcement.value = t(position.value ? 'list.board.over' : 'list.board.overColumn', { column: label(target.column), position: target.index + 1 })
        return
    }
    if (event.key === 'Enter') open(record)
}

/** A card as the board shows it now, in whichever column holds it. */
function loaded(id: string | number): VectorRecord | undefined {
    for (const column of Object.values(state)) {
        const card = column.items.find(c => c.id === id)
        if (card) return card
    }
}

/**
 * The last pending write of each card, by its key. A write waits until
 * every earlier one of any card it writes has settled, refused or not,
 * so it reads the versions those left. A key goes once its last write
 * settles.
 */
const writes = new Map<string, Promise<void>>()

/**
 * Runs $send in its turn. $later tells whether a later write of a card
 * was queued meanwhile; $send is given it too.
 */
function inTurn(ids: (string | number)[], send: (later: (id: string | number) => boolean) => Promise<void>) {
    const keys = ids.map(key)
    // called only once the earlier writes settle, by which time tail is set
    const later = (id: string | number) => {
        const last = writes.get(key(id))
        return last !== undefined && last !== tail
    }
    const written = Promise.all(keys.map(k => writes.get(k) ?? Promise.resolve())).then(() => send(later))
    const tail = written.then(() => undefined, () => undefined)
    for (const k of keys) writes.set(k, tail)
    void tail.then(() => {
        for (const k of keys) if (writes.get(k) === tail) writes.delete(k)
    })

    return { written, later }
}

/** Shows a move at once, then writes it; a refusal takes back only this move and says why. */
async function move(record: VectorRecord, target: BoardTarget) {
    const from = columnOf(record)
    const toColumn = columns.value.find(c => key(c.value) === target.column)
    if (!toColumn) return

    const sameColumn = from === target.column
    const current = (state[from]?.items ?? []).findIndex(i => i.id === record.id)
    if (sameColumn && (!position.value || current === target.index)) return

    const values: Record<string, unknown> = sameColumn ? {} : { [board.value.field]: toColumn.value }
    let others = cardsIn(target.column, record)
    const renumbered: { id: string | number, position: number }[] = []

    if (position.value) {
        const placing = await placeAmong(record, target, toColumn, others)
        if (!placing) return
        others = placing.others
        values[position.value] = placing.placed.position
        renumbered.push(...placing.placed.renumbered)
    }

    const shown = generation
    showMove(record, from, target, values, others, renumbered)
    announcement.value = t('list.move.moved', { title: titleOf(record), target: toColumn.label })

    // sent once the earlier writes of these cards settle, with the versions they left
    const turn = inTurn([record.id, ...renumbered.map(r => r.id)], later => writeMove(record, values, others, renumbered, later))

    try {
        await turn.written
    } catch (error) {
        // a board that reloaded meanwhile shows the server's cards, which the refusal left as they were
        if (shown === generation) {
            undo(record, from, current, target.column, renumbered.map(r => ({ id: r.id, position: Number(others.find(c => c.id === r.id)?.[position.value!] ?? 0) })), turn.later(record.id))
        }
        notifications.error(moveFailure(error, t('list.move.conflict')))
    }
}

/**
 * Places $record at $target's index among $others, the other cards of
 * its column. A placement that runs past the loaded cards could collide
 * with the next page's, so that page loads first (it only appends, so the
 * index holds). Null when the board reloaded meanwhile or the page did not
 * load (already said): no move.
 */
async function placeAmong(record: VectorRecord, target: BoardTarget, toColumn: BoardColumn, others: VectorRecord[]) {
    const place = () => placement(others.map(c => ({ id: c.id, position: Number(c[position.value!] ?? 0) })), target.index)
    let placed = place()
    while (placed.reachesEnd && state[target.column]?.hasMore) {
        const own = generation
        const page = state[target.column]!.page
        await loadColumn(toColumn, true)
        if (own !== generation || state[target.column]!.page === page) return null
        others = cardsIn(target.column, record)
        placed = place()
    }

    return { others, placed }
}

/** The move as it will be: out of its column, into the other at its index (the top without a position). */
function showMove(record: VectorRecord, from: string, target: BoardTarget, values: Record<string, unknown>, others: VectorRecord[], renumbered: Positioned[]) {
    const moved = { ...record, ...values }
    const into = [...others]
    into.splice(position.value ? target.index : 0, 0, moved)
    for (const r of renumbered) {
        const i = into.findIndex(c => c.id === r.id)
        if (i !== -1) into[i] = { ...into[i]!, [position.value!]: r.position }
    }
    state[target.column]!.items = into
    if (from !== target.column) {
        state[from]!.items = cardsIn(from, record)
        if (state[from]!.total !== null) state[from]!.total! -= 1
        if (state[target.column]!.total !== null) state[target.column]!.total! += 1
    }
}

/** Writes a shown move, with the versions the earlier writes of its cards left. */
async function writeMove(record: VectorRecord, values: Record<string, unknown>, others: VectorRecord[], renumbered: Positioned[], later: (id: string | number) => boolean) {
    const version = (id: string | number, read: unknown) => {
        const card = loaded(id)
        return (card ? card._version : read) as number | undefined
    }
    const written = position.value
        ? (await client.changes([
                { id: record.id, version: version(record.id, record._version), values },
                ...renumbered.map(r => ({ id: r.id, version: version(r.id, others.find(c => c.id === r.id)?._version), values: { [position.value!]: r.position } })),
            ])).data
        : [(await client.update(record.id, values, version(record.id, record._version))).data]

    // the records as the server has them now, their versions included, in whichever column holds them;
    // a card a later move shows already takes the version alone, which that move's write sends
    for (const fresh of written) {
        for (const column of Object.values(state)) {
            const i = column.items.findIndex(c => c.id === fresh.id)
            if (i !== -1) column.items[i] = { ...column.items[i]!, ...(later(fresh.id) ? { _version: fresh._version } : fresh) }
        }
    }
}

/**
 * Takes back one refused move in the columns as they are now (a page
 * loaded meanwhile stays): the cards it renumbered at their old
 * positions, and the card out of the column it moved to and back at its
 * index in the one it left. A card $movedLater by a later move, whose
 * write is still to come, stays where that move put it.
 */
function undo(record: VectorRecord, from: string, index: number, to: string, positions: Positioned[], movedLater: boolean) {
    const target = state[to]!
    if (position.value) {
        target.items = target.items.map((c) => {
            const old = positions.find(p => p.id === c.id)
            return old ? { ...c, [position.value!]: old.position } : c
        })
    }
    if (movedLater) return

    const shown = target.items.find(c => c.id === record.id)
    target.items = target.items.filter(c => c.id !== record.id)

    const source = state[from]!
    const items = source.items.filter(c => c.id !== record.id)
    // with the version it has now: an earlier write of it may have moved that on
    items.splice(Math.min(index, items.length), 0, { ...record, _version: shown ? shown._version : record._version })
    source.items = items

    if (from !== to && shown) {
        if (target.total !== null) target.total -= 1
        if (source.total !== null) source.total += 1
    }
}

const isTarget = (column: BoardColumn) => drag.target.value?.column === key(column.value)
const cardsOf = (column: BoardColumn) => state[key(column.value)]?.items ?? []
/** Where the drop line shows in a column: before this index of its cards, the dragged one left out (it stays in place, dimmed, while it is dragged). */
const dropIndex = (column: BoardColumn) => position.value && isTarget(column) ? drag.target.value!.index : null
const othersOf = (column: BoardColumn) => cardsIn(key(column.value), drag.dragging.value ?? undefined)

function lineBefore(column: BoardColumn, item: VectorRecord): boolean {
    const at = dropIndex(column)
    return at !== null && item.id !== drag.dragging.value?.id && othersOf(column).findIndex(c => c.id === item.id) === at
}

const lineAtEnd = (column: BoardColumn) => {
    const at = dropIndex(column)
    return at !== null && at >= othersOf(column).length
}
</script>

<template>
    <div>
        <div class="d-sr-only" aria-live="polite">{{ announcement }}</div>
        <div ref="scroller" class="vx-board" :class="{ 'vx-board--dragging': drag.dragging.value !== null }">
            <section
                v-for="column in columns"
                :key="key(column.value)"
                class="vx-board-column"
                :class="{ 'vx-board-column--target': isTarget(column) }"
                :data-vx-board-column="key(column.value)"
                :aria-label="column.label"
            >
                <header class="d-flex align-center ga-2 px-3 py-2">
                    <v-badge dot inline :color="column.color ?? 'grey'" />
                    <span class="font-weight-medium text-truncate">{{ column.label }}</span>
                    <v-chip size="x-small" variant="tonal">{{ state[key(column.value)]?.total ?? state[key(column.value)]?.items.length ?? 0 }}</v-chip>
                    <v-spacer />
                    <v-btn v-if="creatable" icon="mdi-plus" size="small" variant="text" :aria-label="t('list.board.add', { noun: noun(resource.labelSingular), column: column.label })" @click="create(column)" />
                </header>
                <div class="vx-board-cards px-2 pb-2">
                    <template v-for="item in cardsOf(column)" :key="item.id">
                        <div v-if="lineBefore(column, item)" class="vx-board-drop" />
                        <v-card
                            :data-vx-card="String(item.id)"
                            class="vx-board-card mb-2"
                            :class="{ 'vx-board-card--movable': movable && item._trashed !== true, 'vx-board-card--lifted': drag.dragging.value?.id === item.id, 'text-disabled': item._trashed === true }"
                            variant="elevated"
                            elevation="1"
                            tabindex="0"
                            role="button"
                            :aria-roledescription="movable ? t('list.board.card') : undefined"
                            :aria-describedby="movable ? 'vx-board-hint' : undefined"
                            @click="open(item)"
                            @keydown="(e: KeyboardEvent) => onCardKey(e, item)"
                            @pointerdown="(e: PointerEvent) => drag.press(e, item, e.currentTarget as HTMLElement)"
                        >
                            <v-card-text class="pa-3">
                                <div class="font-weight-medium mb-1 vx-board-title">{{ titleOf(item) }}</div>
                                <div v-if="cardFields.length" class="d-flex flex-wrap ga-2 text-caption text-medium-emphasis">
                                    <span v-for="f in cardFields" :key="f.name" class="vx-board-field">
                                        <VxCell :field="f" :value="item[f.name]" :record="item" :resource="resource" context="index" />
                                    </span>
                                </div>
                            </v-card-text>
                        </v-card>
                    </template>
                    <div v-if="lineAtEnd(column)" class="vx-board-drop" />
                    <div v-if="!state[key(column.value)]?.loading && !cardsOf(column).length && !isTarget(column)" class="text-center text-caption text-disabled py-4">{{ t('list.board.empty') }}</div>
                    <v-progress-linear v-if="state[key(column.value)]?.loading" indeterminate class="my-2" />
                    <v-btn v-else-if="state[key(column.value)]?.hasMore" block variant="text" size="small" @click="loadColumn(column, true)">{{ t('list.board.loadMore') }}</v-btn>
                </div>
            </section>
        </div>
        <p v-if="movable" id="vx-board-hint" class="d-sr-only">{{ t(position ? 'list.board.hint' : 'list.board.hintColumns') }}</p>
    </div>
</template>

<style scoped>
.vx-board { display: flex; gap: 12px; overflow-x: auto; scroll-snap-type: x mandatory; padding-bottom: 8px; overscroll-behavior-x: contain; }
.vx-board--dragging { scroll-snap-type: none; }
.vx-board-column { flex: 0 0 300px; scroll-snap-align: start; display: flex; flex-direction: column; max-height: calc(100dvh - 240px); min-height: 200px; border-radius: 8px; background: rgba(var(--v-theme-on-surface), 0.04); }
.vx-board-column--target { outline: 2px dashed rgba(var(--v-theme-primary), 0.6); outline-offset: -2px; }
.vx-board-cards { flex: 1 1 auto; overflow-y: auto; overscroll-behavior-y: contain; }
.vx-board-card { cursor: pointer; user-select: none; -webkit-user-select: none; -webkit-touch-callout: none; }
.vx-board-card--movable { cursor: grab; }
.vx-board-card--lifted { opacity: 0.4; }
.vx-board-title { overflow-wrap: anywhere; }
.vx-board-field { max-width: 100%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.vx-board-drop { height: 4px; border-radius: 2px; margin: 2px 0 6px; background: rgb(var(--v-theme-primary)); }
/* a small screen shows about one column at a time, snapping from one to the next */
@media (max-width: 599px) {
    .vx-board-column { flex-basis: calc(100vw - 56px); max-height: calc(100dvh - 200px); }
}
</style>
