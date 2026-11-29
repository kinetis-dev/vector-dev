// The calendar's arithmetic: the days a grid shows, the zoom levels, the
// list condition of a range, the events of records and the values a drop
// writes. Days are `YYYY-MM-DD` in the user's own time zone; a datetime
// value is an ISO 8601 instant in UTC, the same wire form the datetime
// input and the filters use. Nested under utils/ so Nuxt does not
// auto-import them: they are not part of the layer's public API.
import type { VectorCalendar, VectorCalendarView, VectorFilterQuery, VectorRecord } from '#vector/app/types/vector'
import { localDay } from '#vector/app/utils/internal/dateBounds'

/** One step of the calendar's zoom: a grid, and in week and day grids the hour scale. */
export interface CalendarZoom {
    view: VectorCalendarView
    /** The minutes one row of a week or day grid covers. */
    intervalMinutes: number
    /** The height of one row, in pixels. */
    intervalHeight: number
}

/** From the widest to the closest: the month, the week by the hour, then the day down to quarter hours. */
export const ZOOM_LEVELS: readonly CalendarZoom[] = [
    { view: 'month', intervalMinutes: 60, intervalHeight: 48 },
    { view: 'week', intervalMinutes: 60, intervalHeight: 40 },
    { view: 'week', intervalMinutes: 30, intervalHeight: 32 },
    { view: 'day', intervalMinutes: 60, intervalHeight: 48 },
    { view: 'day', intervalMinutes: 30, intervalHeight: 40 },
    { view: 'day', intervalMinutes: 15, intervalHeight: 32 },
]

/** The zoom level a grid opens at: its widest. */
export function zoomLevelOf(view: VectorCalendarView): number {
    return ZOOM_LEVELS.findIndex(level => level.view === view)
}

/** One zoom step in (1) or out (-1) from $level, held within the levels. */
export function zoomStep(level: number, direction: 1 | -1): number {
    return Math.min(ZOOM_LEVELS.length - 1, Math.max(0, level + direction))
}

/** A day as a local date at midnight. */
export function parseDay(day: string): Date {
    const [y, m, d] = day.split('-').map(Number) as [number, number, number]

    return new Date(y, m - 1, d)
}

/** The day $count days after $day (before, when negative). */
export function addDays(day: string, count: number): string {
    const date = parseDay(day)
    date.setDate(date.getDate() + count)

    return localDay(date)
}

/** How many days from $from to $to. */
export function daysBetween(from: string, to: string): number {
    // counted in UTC, where no day is shortened by a daylight saving change
    const utc = (day: string) => {
        const [y, m, d] = day.split('-').map(Number) as [number, number, number]

        return Date.UTC(y, m - 1, d)
    }

    return Math.round((utc(to) - utc(from)) / 86_400_000)
}

/** The first day of the week in a language's region, 0 for Sunday; Monday when the browser cannot tell. */
export function weekStartOf(locale: string | undefined): number {
    try {
        const info = new Intl.Locale(locale ?? navigator.language) as Intl.Locale & { getWeekInfo?: () => { firstDay: number }, weekInfo?: { firstDay: number } }
        const first = info.getWeekInfo?.().firstDay ?? info.weekInfo?.firstDay

        return first === undefined ? 1 : first % 7
    } catch {
        return 1
    }
}

/** The first and the last day a grid shows around $focus: a day, its week, or the whole weeks its month touches. */
export function visibleRange(view: VectorCalendarView, focus: string, weekStart: number): { start: string, end: string } {
    if (view === 'day') return { start: focus, end: focus }

    const back = (day: string) => addDays(day, -((parseDay(day).getDay() - weekStart + 7) % 7))

    if (view === 'week') {
        const start = back(focus)

        return { start, end: addDays(start, 6) }
    }

    const first = `${focus.slice(0, 7)}-01`
    const date = parseDay(first)
    const last = localDay(new Date(date.getFullYear(), date.getMonth() + 1, 0))
    const end = addDays(last, (weekStart + 6 - parseDay(last).getDay() + 7) % 7)

    return { start: back(first), end }
}

/** The day the next (1) or previous (-1) period of a grid is focused on. */
export function stepFocus(view: VectorCalendarView, focus: string, direction: 1 | -1): string {
    if (view === 'day') return addDays(focus, direction)
    if (view === 'week') return addDays(focus, 7 * direction)

    const date = parseDay(focus)
    const target = new Date(date.getFullYear(), date.getMonth() + direction, 1)
    // the same day of the month where it has one, else its last day
    const lastDay = new Date(target.getFullYear(), target.getMonth() + 1, 0).getDate()
    target.setDate(Math.min(date.getDate(), lastDay))

    return localDay(target)
}

/** A local day and minute of the day as a UTC instant. */
export function instantAt(day: string, minutes: number): string {
    const date = parseDay(day)
    date.setHours(Math.floor(minutes / 60), minutes % 60, 0, 0)

    return date.toISOString()
}

/** The bounds of a range as the list grammar reads them: days for a date field, the UTC instants its local days span for a datetime one. */
function bounds(type: 'date' | 'datetime', range: { start: string, end: string }): [string, string] {
    if (type === 'date') return [range.start, range.end]
    const end = parseDay(range.end)
    end.setHours(23, 59, 59, 999)

    return [instantAt(range.start, 0), end.toISOString()]
}

/**
 * The condition of the records a range shows: those starting in it, and
 * with an end field those that started before it and end in or after it.
 */
export function rangeCondition(calendar: VectorCalendar, type: 'date' | 'datetime', range: { start: string, end: string }): VectorFilterQuery {
    const [from, to] = bounds(type, range)
    const starting: VectorFilterQuery = { [calendar.start]: { between: `${from},${to}` } }

    if (!calendar.end) return starting

    return { or: [starting, { [calendar.start]: { lt: from }, [calendar.end]: { gte: from } }] }
}

/** An event as the calendar grid places it, with the record it shows. */
export interface CalendarEvent {
    name: string
    start: Date | string
    end: Date | string
    timed: boolean
    color: string
    record: VectorRecord
}

/** The local day of a stored value: a date's own day, an instant's day where the user is. */
function dayOf(value: string, type: 'date' | 'datetime'): string {
    return type === 'date' ? value.slice(0, 10) : localDay(new Date(value))
}

/**
 * The events of $records: timed between instants, or, for a date field
 * or an all-day calendar, on the days they span. An end before the start
 * (or none) makes an event of the start alone. A record without a start
 * is not on the calendar.
 */
export function toEvents(records: VectorRecord[], calendar: VectorCalendar, type: 'date' | 'datetime', name: (record: VectorRecord) => string, color: (record: VectorRecord) => string): CalendarEvent[] {
    const events: CalendarEvent[] = []

    for (const record of records) {
        const start = record[calendar.start]
        if (typeof start !== 'string' || start === '') continue
        const end = endOf(record, calendar, start)

        if (calendar.allDay) {
            const first = dayOf(start, type)
            const last = dayOf(end, type)
            events.push({ name: name(record), start: first, end: last < first ? first : last, timed: false, color: color(record), record })
        } else {
            const from = new Date(start)
            const to = new Date(end)
            events.push({ name: name(record), start: from, end: to < from ? from : to, timed: true, color: color(record), record })
        }
    }

    return events
}

/** The stored end of $record's event, or $start when the calendar has no end field or the record no end. */
function endOf(record: VectorRecord, calendar: VectorCalendar, start: string): string {
    const end = calendar.end ? record[calendar.end] : null

    return typeof end === 'string' && end !== '' ? end : start
}

/** Where an event is dropped: a day, and in a week or day grid's hours the minute of that day. */
export interface CalendarDrop {
    day: string
    /** Null for a day cell (the month, or the all-day row): the event keeps its time of day. */
    minutes: number | null
}

/**
 * The values moving a record's event to $drop writes: the start moved
 * there and the end, when there is one, by the same amount. Null when it
 * would not move.
 */
export function shiftValues(record: VectorRecord, calendar: VectorCalendar, type: 'date' | 'datetime', drop: CalendarDrop): Record<string, string> | null {
    const start = record[calendar.start]
    if (typeof start !== 'string') return null
    const end = calendar.end ? record[calendar.end] : null
    const values: Record<string, string> = {}

    if (type === 'date') {
        const days = daysBetween(start.slice(0, 10), drop.day)
        if (days === 0) return null
        values[calendar.start] = drop.day
        if (calendar.end && typeof end === 'string' && end !== '') values[calendar.end] = addDays(end.slice(0, 10), days)

        return values
    }

    const from = new Date(start)
    const minutes = drop.minutes ?? from.getHours() * 60 + from.getMinutes()
    const target = parseDay(drop.day)
    target.setHours(Math.floor(minutes / 60), minutes % 60, drop.minutes === null ? from.getSeconds() : 0, drop.minutes === null ? from.getMilliseconds() : 0)
    const delta = target.getTime() - from.getTime()
    if (delta === 0) return null

    values[calendar.start] = target.toISOString()
    if (calendar.end && typeof end === 'string' && end !== '') values[calendar.end] = new Date(new Date(end).getTime() + delta).toISOString()

    return values
}

/** The end a timed event's bottom edge dropped at $drop writes: at least one $step of minutes after the start. Null when it would not change. */
export function resizeValues(record: VectorRecord, calendar: VectorCalendar, drop: CalendarDrop, step: number): Record<string, string> | null {
    const start = record[calendar.start]
    if (!calendar.end || typeof start !== 'string' || drop.minutes === null) return null

    const earliest = new Date(start).getTime() + step * 60_000
    const end = Math.max(earliest, new Date(instantAt(drop.day, drop.minutes)).getTime())
    const current = record[calendar.end]
    if (typeof current === 'string' && new Date(current).getTime() === end) return null

    return { [calendar.end]: new Date(end).toISOString() }
}

/** A minute of the day held to the grid's step: rounded down to it. */
export function snap(minutes: number, step: number): number {
    return Math.max(0, Math.min(24 * 60 - step, Math.floor(minutes / step) * step))
}

/**
 * What a new record created from an empty day or time slot starts with:
 * the start there (eight in the morning on a day cell of a datetime
 * calendar), and with an end field an end an hour later (the same day
 * for a date field).
 */
export function slotValues(calendar: VectorCalendar, type: 'date' | 'datetime', day: string, minutes: number | null): Record<string, string> {
    if (type === 'date') return { [calendar.start]: day, ...(calendar.end ? { [calendar.end]: day } : {}) }

    const at = minutes ?? 8 * 60
    const start = instantAt(day, at)

    return { [calendar.start]: start, ...(calendar.end ? { [calendar.end]: new Date(new Date(start).getTime() + 3_600_000).toISOString() } : {}) }
}
