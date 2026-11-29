// The list modes beside the table (the calendar and the board): where
// the list is, as the URL holds it, and what the modes share. Nested
// under utils/ so Nuxt does not auto-import them: they are not part of
// the layer's public API.
import type { VectorCalendarView, VectorFilterQuery, VectorListMode, VectorResource } from '#vector/app/types/vector'
import { localDay } from '#vector/app/utils/internal/dateBounds'
import { violationsOf, violationText } from '#vector/app/utils/internal/violations'

export const CALENDAR_VIEWS: readonly VectorCalendarView[] = ['month', 'week', 'day']

/** Where the list is: its mode, and on the calendar the grid and the day it is focused on (`YYYY-MM-DD`). */
export interface VectorListLocation {
    mode: VectorListMode
    calendarView: VectorCalendarView
    date: string
}

/** The modes a resource offers: the table, then the calendar and the board it declares. */
export function listModesOf(resource: VectorResource): VectorListMode[] {
    return ['table', ...(resource.calendar ? ['calendar' as const] : []), ...(resource.board ? ['board' as const] : [])]
}

const DAY = /^\d{4}-\d{2}-\d{2}$/

/** Whether a value is a real calendar day as `YYYY-MM-DD`. */
export function isDay(value: unknown): value is string {
    if (typeof value !== 'string' || !DAY.test(value)) return false
    const [y, m, d] = value.split('-').map(Number) as [number, number, number]
    const date = new Date(y, m - 1, d)

    return date.getFullYear() === y && date.getMonth() === m - 1 && date.getDate() === d
}

/**
 * The location a list URL's query names (`view`, `calendar`, `date`),
 * anything it does not offer replaced by the default: the table, the
 * month (the day on a small screen), and today.
 */
export function locationFrom(query: Record<string, unknown>, resource: VectorResource, small: boolean, now = new Date()): VectorListLocation {
    const one = (value: unknown) => Array.isArray(value) ? value[0] : value
    const view = one(query.view)
    const calendar = one(query.calendar)
    const date = one(query.date)
    const defaultView: VectorCalendarView = small ? 'day' : 'month'

    return {
        mode: listModesOf(resource).includes(view as VectorListMode) ? view as VectorListMode : 'table',
        calendarView: CALENDAR_VIEWS.includes(calendar as VectorCalendarView) ? calendar as VectorCalendarView : defaultView,
        date: isDay(date) ? date : localDay(now),
    }
}

/** The URL query of a location: nothing for the table, the mode for the board, the grid and the day too for the calendar. */
export function locationQuery(location: VectorListLocation): Record<string, string> {
    if (location.mode === 'table') return {}
    if (location.mode === 'board') return { view: 'board' }

    return { view: 'calendar', calendar: location.calendarView, date: location.date }
}

/**
 * A filter with one more condition every match must also meet: the
 * condition joins the filter's `and`, so it combines with whatever the
 * filter already says about the same fields.
 */
export function withCondition(filter: VectorFilterQuery, condition: VectorFilterQuery): VectorFilterQuery {
    const and = Array.isArray(filter.and) ? filter.and : []

    return { ...filter, and: [...and, condition] }
}

/** Why a move was refused, in words: a conflict, the violations of a 422, or the server's message. */
export function moveFailure(error: unknown, conflict: string): string {
    const failure = error as { status?: number, statusCode?: number, data?: { errors?: unknown } } | null
    const status = failure?.status ?? failure?.statusCode

    if (status === 409) return conflict
    const violations = status === 422 ? violationsOf(failure?.data?.errors) : []
    if (violations.length) return violations.map(violationText).join(' ')

    return vectorErrorMessage(error)
}
