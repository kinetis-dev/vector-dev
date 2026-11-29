import { describe, expect, it } from 'vitest'
import { addDays, rangeCondition, resizeValues, shiftValues, slotValues, snap, stepFocus, toEvents, visibleRange, ZOOM_LEVELS, zoomLevelOf, zoomStep } from '#vector/app/utils/internal/calendar'
import { boardColumns, placement } from '#vector/app/utils/internal/board'
import { locationFrom, locationQuery, withCondition } from '#vector/app/utils/internal/listModes'
import { prefillFrom, prefillQuery } from '#vector/app/utils/internal/prefill'
import type { VectorCalendar, VectorField } from '#vector/app/types/vector'
import { field, resource } from '../fixtures'

// The calendar's and the board's arithmetic, the list location the URL
// holds, and a create page's prefilled values. The tests run in
// Pacific/Honolulu (UTC-10, no daylight saving): a local day starts at
// 10:00 UTC.

const tickets = resource({
    slug: 'tickets',
    fields: [
        field({ name: 'id', type: 'id', readonly: true }),
        field({ name: 'subject' }),
        field({ name: 'status', type: 'select', options: [{ value: 'open', label: 'Open', color: 'info' }, { value: 'closed', label: 'Closed', color: null }] }),
        field({ name: 'platforms', type: 'select', multiple: true, options: [{ value: 'web', label: 'Web', color: null }] }),
        field({ name: 'dueAt', type: 'datetime' }),
        field({ name: 'dueOn', type: 'date' }),
        field({ name: 'createdAt', type: 'datetime', readonly: true }),
        field({ name: 'count', type: 'number' }),
    ],
    calendar: { start: 'dueAt', end: null, title: 'subject', color: 'status', allDay: false },
    board: { field: 'status', title: 'subject', position: null },
})
const editable = (f: VectorField) => !f.readonly && f.views.includes('create')

describe('the calendar range', () => {
    it('is the focused day in a day grid', () => {
        expect(visibleRange('day', '2026-11-26', 1)).toEqual({ start: '2026-11-26', end: '2026-11-26' })
    })

    it('is the focused day\'s week in a week grid, from the region\'s first weekday', () => {
        // 2026-11-26 is a Thursday
        expect(visibleRange('week', '2026-11-26', 1)).toEqual({ start: '2026-11-23', end: '2026-11-29' })
        expect(visibleRange('week', '2026-11-26', 0)).toEqual({ start: '2026-11-22', end: '2026-11-28' })
        expect(visibleRange('week', '2026-11-23', 1), 'a Monday starts its own week').toEqual({ start: '2026-11-23', end: '2026-11-29' })
    })

    it('is the whole weeks the month touches in a month grid', () => {
        // November 2026 runs from a Sunday to a Monday
        expect(visibleRange('month', '2026-11-26', 1)).toEqual({ start: '2026-10-26', end: '2026-12-06' })
        expect(visibleRange('month', '2026-11-26', 0)).toEqual({ start: '2026-11-01', end: '2026-12-05' })
        expect(visibleRange('month', '2026-02-10', 1)).toEqual({ start: '2026-01-26', end: '2026-03-01' })
    })

    it('steps by the grid\'s period, a month keeping its day where it can', () => {
        expect(stepFocus('day', '2026-12-31', 1)).toBe('2027-01-01')
        expect(stepFocus('week', '2026-11-26', -1)).toBe('2026-11-19')
        expect(stepFocus('month', '2026-01-31', 1)).toBe('2026-02-28')
        expect(stepFocus('month', '2026-03-15', -1)).toBe('2026-02-15')
    })

    it('asks for the records starting in the range, as local days or as the UTC instants they span', () => {
        const range = { start: '2026-11-23', end: '2026-11-29' }
        const calendar: VectorCalendar = { start: 'dueAt', end: null, title: 'subject', color: null, allDay: false }

        expect(rangeCondition(calendar, 'datetime', range)).toEqual({ dueAt: { between: '2026-11-23T10:00:00.000Z,2026-11-30T09:59:59.999Z' } })
        expect(rangeCondition({ ...calendar, start: 'dueOn' }, 'date', range)).toEqual({ dueOn: { between: '2026-11-23,2026-11-29' } })
    })

    it('also asks, with an end field, for the records that started before the range and end in or after it', () => {
        const calendar: VectorCalendar = { start: 'startsOn', end: 'endsOn', title: 'name', color: null, allDay: true }

        expect(rangeCondition(calendar, 'date', { start: '2026-11-01', end: '2026-11-30' })).toEqual({
            or: [
                { startsOn: { between: '2026-11-01,2026-11-30' } },
                { startsOn: { lt: '2026-11-01' }, endsOn: { gte: '2026-11-01' } },
            ],
        })
    })

    it('joins a condition to the list\'s own filter, which keeps its groups and trash', () => {
        const range = { dueAt: { between: 'a,b' } }
        expect(withCondition({}, range)).toEqual({ and: [range] })
        expect(withCondition({ status: { eq: 'open' }, trashed: 'with', and: [{ or: [{ a: { eq: '1' } }] }] }, range))
            .toEqual({ status: { eq: 'open' }, trashed: 'with', and: [{ or: [{ a: { eq: '1' } }] }, range] })
    })
})

describe('the calendar zoom', () => {
    it('goes in from the month to the week to the day, the hour scale finer at the deepest levels, and back out', () => {
        let level = zoomLevelOf('month')
        const seen: string[] = []

        for (let i = 0; i < 7; i++) {
            const { view, intervalMinutes } = ZOOM_LEVELS[level]!
            seen.push(view === 'month' ? 'month' : `${view}/${intervalMinutes}`)
            level = zoomStep(level, 1)
        }

        expect(seen).toEqual(['month', 'week/60', 'week/30', 'day/60', 'day/30', 'day/15', 'day/15'])
        expect(ZOOM_LEVELS[zoomStep(zoomLevelOf('day'), -1)]!.view).toBe('week')
        expect(ZOOM_LEVELS[zoomStep(zoomLevelOf('week'), -1)]!.view).toBe('month')
        expect(zoomStep(zoomLevelOf('month'), -1), 'the month is the widest').toBe(0)
    })

    it('snaps a minute down to the grid\'s step, within the day', () => {
        expect(snap(9 * 60 + 44, 15)).toBe(9 * 60 + 30)
        expect(snap(9 * 60 + 44, 60)).toBe(9 * 60)
        expect(snap(-5, 30)).toBe(0)
        expect(snap(24 * 60 + 10, 30)).toBe(23 * 60 + 30)
    })
})

describe('the calendar events and moves', () => {
    const calendar: VectorCalendar = { start: 'dueAt', end: 'endsAt', title: 'subject', color: 'status', allDay: false }

    it('makes timed events between instants, and all-day ones on the local days they span', () => {
        const records = [
            { id: 1, subject: 'A', dueAt: '2026-11-26T20:00:00.000Z', endsAt: '2026-11-26T21:30:00.000Z' },
            { id: 2, subject: 'B', dueAt: '2026-11-27T08:00:00.000Z', endsAt: null },
            { id: 3, subject: 'C', dueAt: null },
        ]
        const timed = toEvents(records, calendar, 'datetime', r => String(r.subject), () => 'info')
        expect(timed).toHaveLength(2)
        expect(timed[0]).toMatchObject({ name: 'A', timed: true, color: 'info' })
        expect((timed[0]!.end as Date).getTime() - (timed[0]!.start as Date).getTime()).toBe(90 * 60_000)
        expect(timed[1]!.end, 'without an end, the start alone').toEqual(timed[1]!.start)

        // 08:00 UTC on the 27th is still the 26th in Honolulu
        const allDay = toEvents(records, { ...calendar, allDay: true }, 'datetime', r => String(r.subject), () => 'info')
        expect(allDay[1]).toMatchObject({ start: '2026-11-26', end: '2026-11-26', timed: false })
    })

    it('makes an event of the start alone without an end field or with an empty end', () => {
        const records = [{ id: 1, subject: 'A', dueAt: '2026-11-26T20:00:00.000Z', endsAt: '' }]
        const [empty] = toEvents(records, calendar, 'datetime', r => String(r.subject), () => 'info')
        expect(empty!.end).toEqual(empty!.start)

        const [none] = toEvents([{ ...records[0]!, endsAt: '2026-11-27T20:00:00.000Z' }], { ...calendar, end: null }, 'datetime', r => String(r.subject), () => 'info')
        expect(none!.end, 'the end field is not the calendar\'s').toEqual(none!.start)
    })

    it('moves a timed event to a slot, its end by the same amount', () => {
        const record = { id: 1, dueAt: '2026-11-26T20:00:00.000Z', endsAt: '2026-11-26T21:30:00.000Z' }
        // 10:00 → 12:30 local on the 28th
        expect(shiftValues(record, calendar, 'datetime', { day: '2026-11-28', minutes: 12 * 60 + 30 })).toEqual({ dueAt: '2026-11-28T22:30:00.000Z', endsAt: '2026-11-29T00:00:00.000Z' })
        expect(shiftValues(record, calendar, 'datetime', { day: '2026-11-26', minutes: 10 * 60 }), 'the same slot moves nothing').toBeNull()
    })

    it('moves a timed event to a day cell keeping its time of day', () => {
        const record = { id: 1, dueAt: '2026-11-26T20:15:00.000Z', endsAt: null }
        expect(shiftValues(record, calendar, 'datetime', { day: '2026-12-01', minutes: null })).toEqual({ dueAt: '2026-12-01T20:15:00.000Z' })
    })

    it('moves a date event by days, its end along', () => {
        const dates: VectorCalendar = { start: 'startsOn', end: 'endsOn', title: 'name', color: null, allDay: true }
        expect(shiftValues({ id: 1, startsOn: '2026-11-26', endsOn: '2026-11-28' }, dates, 'date', { day: '2026-12-02', minutes: null })).toEqual({ startsOn: '2026-12-02', endsOn: '2026-12-04' })
    })

    it('resizes a timed event\'s end, never to less than one step', () => {
        const record = { id: 1, dueAt: '2026-11-26T20:00:00.000Z', endsAt: '2026-11-26T21:00:00.000Z' }
        expect(resizeValues(record, calendar, { day: '2026-11-26', minutes: 13 * 60 }, 30)).toEqual({ endsAt: '2026-11-26T23:00:00.000Z' })
        expect(resizeValues(record, calendar, { day: '2026-11-26', minutes: 9 * 60 }, 30)).toEqual({ endsAt: '2026-11-26T20:30:00.000Z' })
        expect(resizeValues(record, { ...calendar, end: null }, { day: '2026-11-26', minutes: 13 * 60 }, 30), 'no end field, no resize').toBeNull()
    })

    it('starts a new record from an empty slot: an hour long for datetimes, eight on a day cell, the day itself for dates', () => {
        expect(slotValues(calendar, 'datetime', '2026-11-26', 14 * 60)).toEqual({ dueAt: '2026-11-27T00:00:00.000Z', endsAt: '2026-11-27T01:00:00.000Z' })
        expect(slotValues({ ...calendar, end: null }, 'datetime', '2026-11-26', null)).toEqual({ dueAt: '2026-11-26T18:00:00.000Z' })
        expect(slotValues({ ...calendar, start: 'on', end: 'until' }, 'date', '2026-11-26', null)).toEqual({ on: '2026-11-26', until: '2026-11-26' })
        expect(addDays('2026-02-28', 1)).toBe('2026-03-01')
    })
})

describe('the board', () => {
    it('has a column per option of its select, in their order', () => {
        expect(boardColumns(tickets, tickets.board!)).toEqual([
            { value: 'open', label: 'Open', color: 'info' },
            { value: 'closed', label: 'Closed', color: null },
        ])
    })

    it('places a dropped card after the one before it, moving down only the cards that would no longer follow', () => {
        const cards = [{ id: 'a', position: 1 }, { id: 'b', position: 5 }, { id: 'c', position: 6 }]

        expect(placement(cards, 1), 'a gap takes it').toEqual({ position: 2, renumbered: [], reachesEnd: false })
        expect(placement(cards, 2), 'no gap: the rest move down').toEqual({ position: 6, renumbered: [{ id: 'c', position: 7 }], reachesEnd: true })
        expect(placement(cards, 3), 'at the end').toEqual({ position: 7, renumbered: [], reachesEnd: true })
        expect(placement(cards, 0), 'at the top, one before the first').toEqual({ position: 0, renumbered: [], reachesEnd: false })
        expect(placement([], 0), 'an empty column').toEqual({ position: 0, renumbered: [], reachesEnd: true })
        expect(placement([{ id: 'a', position: 0 }, { id: 'b', position: 0 }], 0), 'never below 0: the cards at 0 move down')
            .toEqual({ position: 0, renumbered: [{ id: 'a', position: 1 }, { id: 'b', position: 2 }], reachesEnd: true })
    })

    it('says when a placement runs past the last card it was given, where cards not loaded yet could collide', () => {
        const cards = [{ id: 'a', position: 1 }, { id: 'b', position: 2 }, { id: 'c', position: 3 }, { id: 'd', position: 9 }]

        expect(placement(cards, 4).reachesEnd, 'dropped after the last card').toBe(true)
        expect(placement(cards.slice(0, 3), 1).reachesEnd, 'the renumbering runs through the last card').toBe(true)
        expect(placement(cards, 1), 'the renumbering stops at a gap before the last card').toEqual({
            position: 2, renumbered: [{ id: 'b', position: 3 }, { id: 'c', position: 4 }], reachesEnd: false,
        })
        expect(placement(cards, 3).reachesEnd, 'a gap right before the last card').toBe(false)
    })
})

describe('the list location', () => {
    it('reads the mode, the grid and the day from the URL, anything the resource does not offer replaced by the default', () => {
        const now = new Date(2026, 10, 26)

        expect(locationFrom({}, tickets, false, now)).toEqual({ mode: 'table', calendarView: 'month', date: '2026-11-26' })
        expect(locationFrom({ view: 'calendar', calendar: 'week', date: '2026-12-01' }, tickets, false, now)).toEqual({ mode: 'calendar', calendarView: 'week', date: '2026-12-01' })
        expect(locationFrom({ view: 'board' }, tickets, true, now), 'a small screen opens the calendar on a day').toMatchObject({ mode: 'board', calendarView: 'day' })
        expect(locationFrom({ view: 'calendar', calendar: 'year', date: '2026-02-30' }, tickets, false, now)).toEqual({ mode: 'calendar', calendarView: 'month', date: '2026-11-26' })
        expect(locationFrom({ view: 'board' }, resource(), false, now).mode, 'a resource without a board').toBe('table')
    })

    it('writes nothing for the table, the mode for the board, the grid and the day too for the calendar', () => {
        expect(locationQuery({ mode: 'table', calendarView: 'week', date: '2026-11-26' })).toEqual({})
        expect(locationQuery({ mode: 'board', calendarView: 'week', date: '2026-11-26' })).toEqual({ view: 'board' })
        expect(locationQuery({ mode: 'calendar', calendarView: 'week', date: '2026-11-26' })).toEqual({ view: 'calendar', calendar: 'week', date: '2026-11-26' })
    })
})

describe('the create page\'s prefilled values', () => {
    it('takes the selects, dates and datetimes the user may write, with values those fields accept', () => {
        const query = {
            ...prefillQuery({ status: 'closed', dueAt: '2026-11-27T00:00:00.000Z', dueOn: '2026-11-26' }),
            'prefill[subject]': 'free text',
            'prefill[platforms]': 'web',
            'prefill[createdAt]': '2026-11-27T00:00:00.000Z',
            'prefill[count]': '3',
            'prefill[nothing]': 'x',
            'filter': 'not a prefill',
        }

        expect(prefillFrom(query, tickets, editable)).toEqual({ status: 'closed', dueAt: '2026-11-27T00:00:00.000Z', dueOn: '2026-11-26' })
    })

    it('drops a value its field would refuse', () => {
        expect(prefillFrom({ 'prefill[status]': 'archived', 'prefill[dueAt]': 'tomorrow', 'prefill[dueOn]': '2026-13-01' }, tickets, editable)).toEqual({})
    })

    it('keeps an integer option as a number', () => {
        const levels = resource({ fields: [field({ name: 'level', type: 'select', options: [{ value: 1, label: 'One', color: null }, { value: 2, label: 'Two', color: null }] })] })
        expect(prefillFrom(prefillQuery({ level: 2 }), levels, editable)).toEqual({ level: 2 })
    })
})
