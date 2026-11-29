<script setup lang="ts">
import { useDisplay, useRtl } from 'vuetify'
import type { VectorCalendarView, VectorFilterQuery, VectorRecord, VectorResource } from '#vector/app/types/vector'
import { type CalendarDrop, type CalendarEvent, parseDay, rangeCondition, resizeValues, shiftValues, slotValues, snap, stepFocus, toEvents, visibleRange, weekStartOf, ZOOM_LEVELS, zoomLevelOf, zoomStep, addDays } from '#vector/app/utils/internal/calendar'
import { localDay } from '#vector/app/utils/internal/dateBounds'
import { moveFailure, withCondition } from '#vector/app/utils/internal/listModes'
import { prefillQuery } from '#vector/app/utils/internal/prefill'

// The calendar: the records of the days a month, week or day grid shows,
// as events placed by the resource's calendar fields. Zooming steps from
// the month to the week to the day and, in those, to a finer hour scale,
// by the toolbar, Ctrl or Cmd and the wheel, or a pinch. An event dragged
// to another day or time moves its start and its end by as much; its
// bottom edge, dragged, moves the end. An empty day or slot opens a new
// record starting there.
const props = defineProps<{ resource: VectorResource, filter: VectorFilterQuery, q?: string, view: VectorCalendarView, date: string }>()
const emit = defineEmits<{ navigate: [to: { view: VectorCalendarView, date: string }] }>()

const appConfig = useAppConfig()
const { t, locale } = useVectorT()
const notifications = useVectorNotifications()
const client = useVectorResource(() => props.resource.slug)
const { smAndDown } = useDisplay()
const { isRtl } = useRtl()

const calendar = computed(() => props.resource.calendar!)
const fieldOf = (name: string | null) => name === null ? undefined : props.resource.fields.find(f => f.name === name)
const startField = computed(() => fieldOf(calendar.value.start)!)
const type = computed<'date' | 'datetime'>(() => startField.value.type === 'date' ? 'date' : 'datetime')
const weekStart = computed(() => weekStartOf(locale.value))
const writable = (name: string | null, operation: 'create' | 'update') => {
    const field = fieldOf(name)
    return field !== undefined && !field.readonly && field.views.includes(operation)
}
/** Moving needs the right to update and a start the update form writes; resizing an end it writes too. */
const movable = computed(() => props.resource.permissions.update && writable(calendar.value.start, 'update') && (!calendar.value.end || writable(calendar.value.end, 'update')))
const resizable = computed(() => movable.value && !calendar.value.allDay && calendar.value.end !== null)
const creatable = computed(() => props.resource.permissions.create && writable(calendar.value.start, 'create'))
/** A month on a small screen shows events as dots, and a tap opens the day. */
const compact = computed(() => smAndDown.value && props.view === 'month')

// --- zoom and navigation ----------------------------------------------
const level = ref(zoomLevelOf(props.view))
watch(() => props.view, (view) => { if (ZOOM_LEVELS[level.value]!.view !== view) level.value = zoomLevelOf(view) })
const zoom = computed(() => ZOOM_LEVELS[level.value]!)

function go(view: VectorCalendarView, date: string) {
    if (view !== props.view || date !== props.date) emit('navigate', { view, date })
}

/** One zoom step in (1) or out (-1), centred on $day when one is given. */
function zoomBy(direction: 1 | -1, day?: string) {
    const next = zoomStep(level.value, direction)
    if (next === level.value) return
    keepScroll(() => { level.value = next })
    go(ZOOM_LEVELS[next]!.view, day ?? props.date)
}

function setView(view: VectorCalendarView) {
    level.value = zoomLevelOf(view)
    go(view, props.date)
}

const openDay = (day: string) => {
    level.value = zoomLevelOf('day')
    go('day', day)
}
const stepBy = (direction: 1 | -1) => go(props.view, stepFocus(props.view, props.date, direction))
const today = () => go(props.view, localDay(new Date()))

const title = computed(() => {
    const focus = parseDay(props.date)
    if (props.view === 'month') return new Intl.DateTimeFormat(locale.value, { month: 'long', year: 'numeric' }).format(focus)
    if (props.view === 'day') return new Intl.DateTimeFormat(locale.value, { weekday: smAndDown.value ? 'short' : 'long', month: 'long', day: 'numeric', year: 'numeric' }).format(focus)
    const { start, end } = visibleRange('week', props.date, weekStart.value)

    return new Intl.DateTimeFormat(locale.value, { month: 'short', day: 'numeric', year: 'numeric' }).formatRange(parseDay(start), parseDay(end))
})

// The hour grid scrolls to the morning on a new grid, and keeps the hour at its top on a new scale.
const root = ref<HTMLElement | null>(null)
const scrollArea = () => root.value?.querySelector<HTMLElement>('.v-calendar-daily__scroll-area') ?? null

function keepScroll(change: () => void) {
    const area = scrollArea()
    const before = zoom.value
    const minutes = area ? area.scrollTop / before.intervalHeight * before.intervalMinutes : null
    change()
    if (minutes === null) return
    void nextTick(() => {
        const after = scrollArea()
        if (after && ZOOM_LEVELS[level.value]!.view === before.view) after.scrollTop = minutes / zoom.value.intervalMinutes * zoom.value.intervalHeight
    })
}

function scrollToMorning() {
    const area = scrollArea()
    if (area) area.scrollTop = 8 * 60 / zoom.value.intervalMinutes * zoom.value.intervalHeight
}
onMounted(scrollToMorning)
watch(() => props.view, () => nextTick(scrollToMorning), { flush: 'post' })

// --- loading ----------------------------------------------------------
const range = computed(() => visibleRange(props.view, props.date, weekStart.value))
const listed = computed(() => [...new Set([calendar.value.start, calendar.value.end, calendar.value.title, calendar.value.color].filter((n): n is string => n !== null))])
const records = ref<VectorRecord[]>([])
const total = ref<number | null>(0)
const hasMore = ref(false)
const loading = ref(false)
let requestId = 0

/** Every record of the range, up to the most one page holds. */
async function load() {
    const id = ++requestId
    loading.value = true

    try {
        const result = await client.list({
            page: 1, perPage: props.resource.table.maxPerPage, q: props.q || undefined, columns: listed.value,
            sort: startField.value.sortable ? [{ field: calendar.value.start, order: 'asc' }] : undefined,
            filter: withCondition(props.filter, rangeCondition(calendar.value, type.value, range.value)),
        })
        if (id !== requestId) return
        records.value = result.data
        total.value = result.total
        hasMore.value = result.hasMore ?? (result.lastPage !== null && result.lastPage > 1)
    } catch (error) {
        if (id === requestId) notifications.error(vectorErrorMessage(error))
    } finally {
        if (id === requestId) loading.value = false
    }
}

watch(() => [range.value.start, range.value.end, props.filter, props.q], load, { deep: true, immediate: true })

const stopRefresh = useNuxtApp().hook('app:data:refresh', async (keys) => {
    if (!keys || keys.includes(`vector.list.${props.resource.slug}`)) await load()
})
onBeforeUnmount(stopRefresh)

/** Whether the range holds more records than one page brought. */
const partial = computed(() => total.value !== null ? total.value > records.value.length : hasMore.value)

// --- events -----------------------------------------------------------
const colorField = computed(() => fieldOf(calendar.value.color))
const titleOf = (record: VectorRecord) => {
    const value = record[calendar.value.title]
    return value === null || value === undefined || value === '' ? `#${record.id}` : String(value)
}
const colorOf = (record: VectorRecord) => colorField.value?.options?.find(o => String(o.value) === String(record[calendar.value.color!]))?.color ?? 'primary'
const events = computed(() => toEvents(records.value, calendar.value, type.value, titleOf, colorOf))

const timeFormat = computed(() => new Intl.DateTimeFormat(locale.value, { hour: 'numeric', minute: '2-digit' }))
const timeOf = (event: CalendarEvent) => event.start instanceof Date ? timeFormat.value.format(event.start) : ''
const eventLabel = (event: CalendarEvent) => t('list.calendar.eventLabel', {
    title: event.name,
    when: event.start instanceof Date ? formatDateTime(event.start.toISOString()) : formatDate(event.start),
})

const base = computed(() => `${appConfig.vector.basePath}/r/${props.resource.slug}`)

function open(record: VectorRecord) {
    void navigateTo(`${base.value}/${encodeURIComponent(String(record.id))}`)
}

function createAt(day: string, minutes: number | null) {
    void navigateTo({ path: `${base.value}/create`, query: prefillQuery(slotValues(calendar.value, type.value, day, minutes)) })
}

/** Inside an event, a day number or a "more" link a click means that, not the empty day. */
const onSomething = (event: Event) => (event.target as Element | null)?.closest('.vx-event, .v-event, .v-event-more, .v-calendar-weekly__day-label, .v-calendar-daily_head-day-label') !== null

function onDayClick(event: Event, day: { date: string }) {
    if (onSomething(event) || drag.dragging.value) return
    if (compact.value) openDay(day.date)
    else if (creatable.value) createAt(day.date, null)
}

function onTimeClick(event: Event, slot: { date: string, hour: number, minute: number }) {
    if (onSomething(event) || drag.dragging.value || !creatable.value) return
    createAt(slot.date, calendar.value.allDay ? null : snap(slot.hour * 60 + slot.minute, zoom.value.intervalMinutes))
}

// --- moving -----------------------------------------------------------
/** What is dragged: an event, moved whole or by its end, and how far below its start it was taken (minutes). */
interface Dragged { event: CalendarEvent, mode: 'move' | 'resize', grab: number }

const announcement = ref('')
const dayOfEvent = (event: CalendarEvent) => event.start instanceof Date ? localDay(event.start) : event.start
const minutesOf = (moment: Date) => moment.getHours() * 60 + moment.getMinutes()

const drag = useVectorDrag<Dragged, CalendarDrop>({
    enabled: item => (item.mode === 'resize' ? resizable.value : movable.value) && item.event.record._trashed !== true,
    hitTest(x, y, item) {
        const element = document.elementFromPoint(x, y)
        const body = element?.closest<HTMLElement>('.v-calendar-daily__day')
        const cell = body ?? element?.closest<HTMLElement>('.v-calendar-daily_head-day, .v-calendar-weekly__day')
        const day = cell?.querySelector<HTMLElement>('[data-vx-day]')?.dataset.vxDay
        if (!cell || !day) return null

        const timed = item.event.timed && !calendar.value.allDay
        if (!body || !timed) return item.mode === 'resize' ? null : { day, minutes: null }

        const step = zoom.value.intervalMinutes
        const at = (y - body.getBoundingClientRect().top) / zoom.value.intervalHeight * step
        if (item.mode === 'resize') return { day, minutes: Math.max(step, Math.min(24 * 60, Math.round(at / step) * step)) }

        return { day, minutes: snap(at - item.grab, step) }
    },
    scrollers: () => [scrollArea()],
    step(target, direction, item) {
        const days = { left: -1, right: 1, up: -7, down: 7 }
        const sideways = direction === 'left' || direction === 'right'
        // in an hour grid, up and down move by the grid's step
        if (!sideways && target.minutes !== null) {
            const minutes = target.minutes + (direction === 'down' ? 1 : -1) * zoom.value.intervalMinutes
            return minutes < 0 || minutes >= 24 * 60 ? null : { ...target, minutes }
        }
        const by = sideways && isRtl.value ? -days[direction] : days[direction]

        return item.mode === 'resize' ? null : { ...target, day: addDays(target.day, by) }
    },
    drop: (item, target) => void write(item, target),
})

/** The grid's event as this calendar made it. */
const own = (event: unknown) => event as CalendarEvent

const draggedId = computed(() => drag.dragging.value?.event.record.id)

function pressEvent(event: PointerEvent, calendarEvent: CalendarEvent, mode: Dragged['mode']) {
    const element = (event.currentTarget as HTMLElement).closest<HTMLElement>('.v-event, .v-event-timed') ?? event.currentTarget as HTMLElement
    const top = element.getBoundingClientRect().top
    const grab = calendarEvent.timed ? (event.clientY - top) / zoom.value.intervalHeight * zoom.value.intervalMinutes : 0
    drag.press(event, { event: calendarEvent, mode, grab }, element)
}

function onEventKey(event: KeyboardEvent, calendarEvent: CalendarEvent) {
    const timed = calendarEvent.timed && props.view !== 'month' && calendarEvent.start instanceof Date
    const start = (): CalendarDrop => ({ day: dayOfEvent(calendarEvent), minutes: timed ? snap(minutesOf(calendarEvent.start as Date), zoom.value.intervalMinutes) : null })
    const before = drag.dragging.value

    if (drag.keydown(event, { event: calendarEvent, mode: 'move', grab: 0 }, start)) {
        const target = drag.target.value
        if (!before && drag.dragging.value) announcement.value = t('list.move.picked', { title: calendarEvent.name })
        else if (drag.dragging.value && target) announcement.value = t('list.calendar.over', { when: whenOf(target) })
        return
    }
    if (event.key === 'Enter') open(calendarEvent.record)
}

const whenOf = (target: CalendarDrop) => target.minutes === null
    ? formatDate(target.day)
    : formatDateTime(new Date(parseDay(target.day).setHours(0, target.minutes)).toISOString())

/**
 * The last pending write of each event, by its record's id. A write waits
 * until the earlier one of its event has settled, refused or not, so it
 * sends the version that one left. An id goes once its last write settles.
 */
const writes = new Map<string | number, Promise<void>>()

/** Shows the event moved at once, then writes it; a refusal puts it back and says why. */
async function write(item: Dragged, target: CalendarDrop) {
    const record = item.event.record
    // an all-day calendar keeps each event's time of day
    const shift: CalendarDrop = calendar.value.allDay ? { ...target, minutes: null } : target
    const values = item.mode === 'resize'
        ? resizeValues(record, calendar.value, target, zoom.value.intervalMinutes)
        : shiftValues(record, calendar.value, type.value, shift)
    if (!values) return

    records.value = records.value.map(r => r.id === record.id ? { ...r, ...values } : r)
    announcement.value = t('list.move.moved', { title: item.event.name, target: whenOf(target) })

    // sent once the earlier write of this event settles, with the version it left
    const sent = Promise.resolve(writes.get(record.id)).then(() => {
        const shown = records.value.find(r => r.id === record.id) ?? record
        return client.update(record.id, values, shown._version as number | undefined)
    })
    const tail = sent.then(() => undefined, () => undefined)
    writes.set(record.id, tail)
    void tail.then(() => {
        if (writes.get(record.id) === tail) writes.delete(record.id)
    })
    const later = () => {
        const last = writes.get(record.id)
        return last !== undefined && last !== tail
    }

    try {
        const { data } = await sent
        // an event a later move shows already takes the version alone, which that move's write sends
        records.value = records.value.map(r => r.id === record.id ? { ...r, ...(later() ? { _version: data._version } : data) } : r)
    } catch (error) {
        // the moved record alone, in the list as it is now, and only the fields that still show the move:
        // a list that reloaded meanwhile holds what the server kept
        records.value = records.value.map((r) => {
            if (r.id !== record.id) return r
            const back = Object.fromEntries(Object.keys(values).filter(k => r[k] === values[k]).map(k => [k, record[k]]))
            return { ...r, ...back }
        })
        notifications.error(moveFailure(error, t('list.move.conflict')))
    }
}

/** Where the dragged event would land in an hour grid's day: its box, or a line at the end being dragged. */
function dropBox(date: string): Record<string, string> | null {
    const minutesToPixels = (minutes: number) => minutes / zoom.value.intervalMinutes * zoom.value.intervalHeight
    const target = drag.target.value
    const item = drag.dragging.value
    if (!target || !item || target.day !== date || target.minutes === null) return null
    if (item.mode === 'resize') return { top: `${minutesToPixels(target.minutes)}px`, height: '3px' }

    const { start, end } = item.event
    const length = start instanceof Date && end instanceof Date ? Math.max(zoom.value.intervalMinutes, (end.getTime() - start.getTime()) / 60_000) : zoom.value.intervalMinutes

    return { top: `${minutesToPixels(target.minutes)}px`, height: `${minutesToPixels(length)}px` }
}

// --- touch and wheel gestures -----------------------------------------
// A swipe sideways moves to the next or the previous period; two fingers
// pinching apart zoom in, together zoom out; Ctrl or Cmd and the wheel
// (a trackpad's pinch too) zoom on the day under the pointer.
const touches = new Map<number, { x: number, y: number }>()
let swipe: { id: number, x: number, y: number, at: number } | null = null
let pinch: number | null = null
const spread = () => {
    const [a, b] = [...touches.values()]
    return a && b ? Math.hypot(a.x - b.x, a.y - b.y) : 0
}

function gestureDown(event: PointerEvent) {
    if (event.pointerType !== 'touch') return
    touches.set(event.pointerId, { x: event.clientX, y: event.clientY })
    swipe = touches.size === 1 ? { id: event.pointerId, x: event.clientX, y: event.clientY, at: Date.now() } : null
    pinch = touches.size === 2 ? spread() : null
}

function gestureMove(event: PointerEvent) {
    if (!touches.has(event.pointerId)) return
    touches.set(event.pointerId, { x: event.clientX, y: event.clientY })
    if (pinch === null || touches.size !== 2) return

    const ratio = spread() / pinch
    if (ratio > 1.3 || ratio < 0.77) {
        zoomBy(ratio > 1 ? 1 : -1)
        pinch = spread()
    }
}

function gestureUp(event: PointerEvent) {
    if (!touches.delete(event.pointerId)) return
    const dx = event.clientX - (swipe?.x ?? event.clientX)
    const dy = event.clientY - (swipe?.y ?? event.clientY)

    if (swipe?.id === event.pointerId && drag.dragging.value === null && Math.abs(dx) > 60 && Math.abs(dx) > 2 * Math.abs(dy) && Date.now() - swipe.at < 700) {
        stepBy((dx < 0) !== isRtl.value ? 1 : -1)
    }
    if (touches.size < 2) pinch = null
    if (touches.size === 0) swipe = null
}

function gestureCancel(event: PointerEvent) {
    touches.delete(event.pointerId)
    swipe = null
    pinch = null
}

let wheel = 0

function onWheel(event: WheelEvent) {
    if (!event.ctrlKey && !event.metaKey) return
    event.preventDefault()
    wheel += event.deltaY
    if (Math.abs(wheel) < 60) return

    const under = document.elementFromPoint(event.clientX, event.clientY)?.closest('.v-calendar-daily__day, .v-calendar-daily_head-day, .v-calendar-weekly__day')
    zoomBy(wheel < 0 ? 1 : -1, under?.querySelector<HTMLElement>('[data-vx-day]')?.dataset.vxDay)
    wheel = 0
}
</script>

<template>
    <div ref="root" class="vx-calendar" :class="{ 'vx-calendar--compact': compact, 'vx-calendar--dragging': draggedId !== undefined }" @wheel="onWheel" @pointerdown="gestureDown" @pointermove="gestureMove" @pointerup="gestureUp" @pointercancel="gestureCancel">
        <div class="d-sr-only" aria-live="polite">{{ announcement }}</div>
        <div class="d-flex align-center flex-wrap ga-2 mb-2">
            <v-btn size="small" variant="outlined" @click="today">{{ t('list.calendar.today') }}</v-btn>
            <v-btn size="small" variant="text" :icon="isRtl ? 'mdi-chevron-right' : 'mdi-chevron-left'" :aria-label="t('list.calendar.previous')" @click="stepBy(-1)" />
            <v-btn size="small" variant="text" :icon="isRtl ? 'mdi-chevron-left' : 'mdi-chevron-right'" :aria-label="t('list.calendar.next')" @click="stepBy(1)" />
            <h2 class="text-subtitle-1 font-weight-medium vx-calendar-title" aria-live="polite">{{ title }}</h2>
            <v-progress-circular v-if="loading" indeterminate size="18" width="2" />
            <v-spacer />
            <v-btn-toggle :model-value="view" mandatory divided variant="outlined" density="compact" :aria-label="t('list.calendar.grid')" @update:model-value="setView">
                <v-btn v-for="grid in (['month', 'week', 'day'] as const)" :key="grid" :value="grid" size="small">{{ t(`list.calendar.${grid}`) }}</v-btn>
            </v-btn-toggle>
            <v-btn size="small" variant="text" icon="mdi-magnify-minus-outline" :disabled="level === 0" :aria-label="t('list.calendar.zoomOut')" @click="zoomBy(-1)" />
            <v-btn size="small" variant="text" icon="mdi-magnify-plus-outline" :disabled="level === ZOOM_LEVELS.length - 1" :aria-label="t('list.calendar.zoomIn')" @click="zoomBy(1)" />
        </div>

        <v-alert v-if="partial" type="info" variant="tonal" density="compact" class="mb-2" :text="total !== null ? t('list.calendar.partial', { shown: records.length, total }) : t('list.calendar.partialUncounted', { shown: records.length })" />

        <div class="vx-calendar-sheet">
            <v-calendar
                :model-value="date"
                :type="view"
                :events="events"
                :first-day-of-week="weekStart"
                :event-height="compact ? 8 : 20"
                :event-more="!compact"
                :interval-minutes="zoom.intervalMinutes"
                :interval-height="zoom.intervalHeight"
                :interval-count="(24 * 60) / zoom.intervalMinutes"
                :interval-width="smAndDown ? 44 : 60"
                event-overlap-mode="column"
                @click:date="(_: Event, day: { date: string }) => openDay(day.date)"
                @click:more="(_: Event, day: { date: string }) => openDay(day.date)"
                @click:day="onDayClick"
                @click:time="onTimeClick"
            >
                <template #event="{ event: slotEvent, timed }">
                    <div
                        v-for="event in [own(slotEvent)]"
                        :key="String(event.record.id)"
                        class="vx-event"
                        :class="{ 'vx-event--movable': movable, 'vx-event--lifted': draggedId === event.record.id, 'vx-event--dot': compact && !timed }"
                        :data-vx-event="String(event.record.id)"
                        tabindex="0"
                        role="button"
                        :aria-label="eventLabel(event)"
                        :aria-describedby="movable ? 'vx-calendar-hint' : undefined"
                        @click.stop="open(event.record)"
                        @keydown="(e: KeyboardEvent) => onEventKey(e, event)"
                        @pointerdown.stop="(e: PointerEvent) => pressEvent(e, event, 'move')"
                    >
                        <span v-if="!(compact && !timed)" class="vx-event-text"><strong v-if="timed" class="me-1">{{ timeOf(event) }}</strong>{{ event.name }}</span>
                        <div v-if="timed && resizable && view !== 'month'" class="vx-event-resize" :aria-hidden="true" @pointerdown.stop="(e: PointerEvent) => pressEvent(e, event, 'resize')" />
                    </div>
                </template>
                <template #day="{ date: day }">
                    <span class="vx-day-marker" :data-vx-day="day" />
                    <div v-if="drag.target.value?.day === day" class="vx-drop-day" />
                </template>
                <template #day-header="{ date: day }">
                    <span class="vx-day-marker" :data-vx-day="day" />
                    <div v-if="drag.target.value?.day === day && drag.target.value?.minutes === null" class="vx-drop-day" />
                </template>
                <template #day-body="{ date: day }">
                    <span class="vx-day-marker" :data-vx-day="day" />
                    <div v-if="dropBox(day)" class="vx-drop-slot" :style="dropBox(day)!" />
                </template>
            </v-calendar>
        </div>
        <p v-if="movable" id="vx-calendar-hint" class="d-sr-only">{{ t('list.calendar.hint') }}</p>
    </div>
</template>

<style scoped>
/* vertical scrolling stays the browser's; a sideways swipe and a pinch are the calendar's, on every element of it (each scroll container inside starts its own touch-action) */
.vx-calendar, .vx-calendar :deep(*) { touch-action: pan-y; }
.vx-calendar-title { min-width: 0; }
.vx-calendar-sheet { height: clamp(420px, calc(100dvh - 280px), 1400px); }
.vx-calendar--compact .vx-calendar-sheet { height: clamp(360px, calc(100dvh - 300px), 640px); }
.vx-calendar :deep(.v-calendar-weekly__day), .vx-calendar :deep(.v-calendar-daily_head-day) { position: relative; }
.vx-calendar--dragging :deep(.v-calendar-daily__scroll-area) { scroll-behavior: auto; }
.vx-event { position: relative; height: 100%; overflow: hidden; padding-inline: 4px; font-size: 12px; line-height: 18px; cursor: pointer; user-select: none; -webkit-user-select: none; -webkit-touch-callout: none; }
.vx-event--movable { cursor: grab; }
.vx-event--lifted { opacity: 0.4; }
.vx-event-text { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; display: block; }
.vx-event--dot { padding: 0; }
.vx-event-resize { position: absolute; inset-inline: 0; bottom: 0; height: 8px; cursor: ns-resize; }
.vx-event-resize::after { content: ''; position: absolute; left: 50%; bottom: 2px; width: 16px; height: 2px; margin-left: -8px; border-radius: 1px; background: currentColor; opacity: 0.6; }
.vx-day-marker { display: none; }
.vx-drop-day { position: absolute; inset: 0; pointer-events: none; background: rgba(var(--v-theme-primary), 0.12); outline: 2px dashed rgba(var(--v-theme-primary), 0.6); outline-offset: -2px; }
.vx-drop-slot { position: absolute; inset-inline: 2px; pointer-events: none; border-radius: 4px; background: rgba(var(--v-theme-primary), 0.25); outline: 2px dashed rgb(var(--v-theme-primary)); }
/* a phone's month: each event a dot, the day number its link */
.vx-calendar--compact :deep(.v-event) { border-radius: 4px; margin-inline: 2px; }
</style>
