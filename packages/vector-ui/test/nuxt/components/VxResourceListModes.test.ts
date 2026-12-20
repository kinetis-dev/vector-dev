import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { mountSuspended } from '@nuxt/test-utils/runtime'
import { flushPromises } from '@vue/test-utils'
import VxResourceTable from '#vector/app/components/Vx/Resource/Table.vue'
import VxResourceCalendar from '#vector/app/components/Vx/Resource/Calendar.vue'
import VxListViewMenu from '#vector/app/components/Vx/List/ViewMenu.vue'
import type { VectorListState, VectorRecord, VectorResource, VectorSavedView } from '#vector/app/types/vector'
import type { VectorListLocation } from '#vector/app/utils/internal/listModes'
import { endpoint, standaloneApi, type Received } from '../endpoints'
import { field, resource } from '../fixtures'

// The list in its other modes: the board and the calendar take the list's
// search and filters, the table's own controls step aside, a saved view
// stores the mode and the grid and opens in them, and the calendar asks
// for exactly the days it shows.

const query = (request: Received) => Object.fromEntries(new URL(request.path, 'http://x').searchParams)

function tickets(views: Partial<VectorResource> = {}): VectorResource {
    const base = resource({ slug: 'tickets' })

    return resource({
        slug: 'tickets',
        titleField: 'subject',
        fields: [
            field({ name: 'id', type: 'id', readonly: true }),
            field({ name: 'subject' }),
            field({ name: 'status', type: 'select', options: [{ value: 'open', label: 'Open', color: 'info' }] }),
            field({ name: 'dueAt', type: 'datetime', sortable: true }),
        ],
        table: { ...base.table, columns: ['id', 'subject', 'status', 'dueAt'], maxPerPage: 50 },
        board: { field: 'status', title: 'subject', position: null },
        calendar: { start: 'dueAt', end: null, title: 'subject', color: 'status', allDay: false },
        ...views,
    })
}

const at = (mode: VectorListLocation['mode'], calendarView: VectorListLocation['calendarView'] = 'month'): VectorListLocation => ({ mode, calendarView, date: '2026-11-26' })

describe('the list modes', () => {
    const cleanups: (() => void)[] = []
    let list: ReturnType<typeof endpoint>

    beforeEach(() => {
        standaloneApi()
        for (const [url, body] of [['/vector/preferences', { data: {} }], ['/vector/views/tickets', { data: [] }]] as const) {
            cleanups.push(endpoint(url, { body }).unregister)
        }
        list = endpoint('/vector/r/tickets', () => ({ body: { data: [{ id: 1, subject: 'Printer', status: 'open', dueAt: '2026-11-26T20:00:00.000Z' }], total: 1, currentPage: 1, perPage: 25, lastPage: 1 } }))
        cleanups.push(list.unregister)
    })
    afterEach(() => cleanups.splice(0).forEach(unregister => unregister()))

    it('shows the board instead of the table, without the table\'s own controls, and stores the mode in a view', async () => {
        const wrapper = await mountSuspended(VxResourceTable, { props: { resource: tickets(), location: at('board') } })
        await vi.waitFor(() => expect(wrapper.find('[data-vx-board-column="open"]').text()).toContain('Printer'))

        expect(wrapper.find('.v-data-table').exists()).toBe(false)
        expect(wrapper.find(`button[aria-label="${useVectorT().t('list.columns.title')}"]`).exists()).toBe(false)
        expect(query(list.requests[0]!)['filter[and][0][status][eq]']).toBe('open')

        const current = wrapper.findComponent(VxListViewMenu).props('current') as VectorListState
        expect(current.mode).toBe('board')
        expect(current.calendarView).toBeUndefined()
    })

    it('stores the calendar\'s grid with its mode, and nothing for the table', async () => {
        const calendar = await mountSuspended(VxResourceTable, { props: { resource: tickets(), location: at('calendar', 'week') } })
        await flushPromises()
        expect(calendar.findComponent(VxListViewMenu).props('current')).toMatchObject({ mode: 'calendar', calendarView: 'week' })

        const table = await mountSuspended(VxResourceTable, { props: { resource: tickets(), location: at('table') } })
        await flushPromises()
        const current = table.findComponent(VxListViewMenu).props('current') as VectorListState
        expect(current.mode).toBeUndefined()
        expect(current.calendarView).toBeUndefined()
    })

    it('opens a saved view in its mode and grid, and in the table when the resource does not offer its mode', async () => {
        const wrapper = await mountSuspended(VxResourceTable, { props: { resource: tickets({ board: null }), location: at('table') } })
        await flushPromises()
        const view = (state: VectorListState): VectorSavedView => ({ id: 7, resource: 'tickets', ownerId: '1', name: 'Mine', shared: false, isDefault: false, resourceDefault: false, mine: true, state })

        wrapper.findComponent(VxListViewMenu).vm.$emit('apply', view({ mode: 'calendar', calendarView: 'day' }))
        await flushPromises()
        expect(wrapper.emitted('update:location')?.at(-1)).toEqual([{ mode: 'calendar', calendarView: 'day', date: '2026-11-26' }])

        await wrapper.setProps({ location: at('calendar', 'day') })
        wrapper.findComponent(VxListViewMenu).vm.$emit('apply', view({ mode: 'board' }))
        await flushPromises()
        expect(wrapper.emitted('update:location')?.at(-1)).toEqual([{ mode: 'table', calendarView: 'day', date: '2026-11-26' }])
    })

    it('keeps the mode a link names when the default view opens', async () => {
        cleanups.splice(0).forEach(unregister => unregister())
        const preset: VectorSavedView = { id: 8, resource: 'tickets', ownerId: '1', name: 'Default', shared: false, isDefault: true, resourceDefault: false, mine: true, state: { q: 'printer' } }
        for (const [url, body] of [['/vector/preferences', { data: {} }], ['/vector/views/tickets', { data: [preset] }], ['/vector/r/tickets', { data: [], total: 0, currentPage: 1, perPage: 25, lastPage: 1 }]] as const) {
            cleanups.push(endpoint(url, { body }).unregister)
        }

        const wrapper = await mountSuspended(VxResourceTable, { props: { resource: tickets(), location: at('board') } })
        await flushPromises()
        await vi.waitFor(() => expect(wrapper.findComponent(VxListViewMenu).props('activeId')).toBe(8))

        expect(wrapper.emitted('update:location')).toBeUndefined()
    })
})

describe('VxResourceCalendar', () => {
    const cleanups: (() => void)[] = []

    beforeEach(() => standaloneApi())
    afterEach(() => cleanups.splice(0).forEach(unregister => unregister()))

    it('asks for the records of the days the grid shows, the list\'s filter kept, and says when a page holds only some', async () => {
        const list = endpoint('/vector/r/tickets', () => ({ body: { data: [{ id: 1, subject: 'Printer', status: 'open', dueAt: '2026-11-26T20:00:00.000Z' }], total: 120, currentPage: 1, perPage: 50, lastPage: 3 } }))
        cleanups.push(list.unregister)

        const wrapper = await mountSuspended(VxResourceCalendar, { props: { resource: tickets(), filter: { status: { eq: 'open' } }, view: 'week', date: '2026-11-26' } })
        await vi.waitFor(() => expect(list.requests).toHaveLength(1))
        await flushPromises()

        const sent = query(list.requests[0]!)
        expect(sent).toMatchObject({ 'page': '1', 'perPage': '50', 'sort': 'dueAt', 'filter[status][eq]': 'open', 'columns': 'dueAt,subject,status' })
        // the browser's week (Honolulu, UTC-10) as UTC instants
        expect(sent['filter[and][0][dueAt][between]']).toMatch(/^2026-11-2[23]T10:00:00\.000Z,2026-11-(29|30)T09:59:59\.999Z$/)
        await vi.waitFor(() => expect(wrapper.text()).toContain(useVectorT().t('list.calendar.partial', { shown: 1, total: 120 })))
        expect(wrapper.find('[data-vx-event="1"]').exists()).toBe(true)
    })

    describe('moving an event', () => {
        let rows: VectorRecord[]
        const printer = (dueAt: string): VectorRecord => ({ id: 1, subject: 'Printer', status: 'open', dueAt, _version: 3 })

        beforeEach(() => {
            useVectorNotifications().queue.value = []
            rows = [printer('2026-11-26T20:00:00.000Z')]
            const list = endpoint('/vector/r/tickets', () => ({ body: { data: rows, total: rows.length, currentPage: 1, perPage: 50, lastPage: 1 } }))
            cleanups.push(list.unregister)
        })

        async function mount() {
            const wrapper = await mountSuspended(VxResourceCalendar, { props: { resource: tickets(), filter: {}, view: 'week', date: '2026-11-26' } })
            await vi.waitFor(() => expect(wrapper.find('[data-vx-event="1"]').exists()).toBe(true))
            await flushPromises()

            return wrapper
        }

        /** Picks event $id up, a day to the right, and drops it. */
        async function nextDay(wrapper: Awaited<ReturnType<typeof mount>>, id = 1) {
            for (const key of [' ', 'ArrowRight', 'Enter']) await wrapper.get(`[data-vx-event="${id}"]`).trigger('keydown', { key })
        }

        /** A PATCH of ticket 1 that answers with $answer, once $release is called when $held. */
        function patch(answer: (body: Record<string, unknown>) => { status?: number, body?: unknown }, held = false) {
            let release!: () => void
            const answered = held ? new Promise<void>((resolve) => { release = resolve }) : Promise.resolve()
            const written = endpoint('/vector/r/tickets/1', async (request) => {
                await answered
                return answer(request.body as Record<string, unknown>)
            }, 'PATCH')
            cleanups.push(written.unregister)

            return { written, release: () => release() }
        }

        it('writes the moved start with the version it read, and keeps what the server sends back', async () => {
            const { written } = patch(body => ({ body: { data: { ...printer(body.dueAt as string), _version: 4 } } }))
            const wrapper = await mount()

            await nextDay(wrapper)
            await vi.waitFor(() => expect(written.requests).toHaveLength(1))
            expect(written.requests[0]!.body).toEqual({ dueAt: '2026-11-27T20:00:00.000Z' })
            expect(written.requests[0]!.headers.get('if-match')).toBe('"3"')
            await flushPromises()

            // the next move starts from the written day, with the version the server sent
            await nextDay(wrapper)
            await vi.waitFor(() => expect(written.requests).toHaveLength(2))
            expect(written.requests[1]!.body).toEqual({ dueAt: '2026-11-28T20:00:00.000Z' })
            expect(written.requests[1]!.headers.get('if-match')).toBe('"4"')
            expect(useVectorNotifications().queue.value).toEqual([])
        })

        it('moves an event of an all-day calendar by days, keeping its time of day', async () => {
            const { written } = patch(body => ({ body: { data: { ...printer(body.dueAt as string), _version: 4 } } }))
            const base = tickets()
            const wrapper = await mountSuspended(VxResourceCalendar, { props: { resource: tickets({ calendar: { ...base.calendar!, allDay: true } }), filter: {}, view: 'week', date: '2026-11-26' } })
            await vi.waitFor(() => expect(wrapper.find('[data-vx-event="1"]').exists()).toBe(true))
            await flushPromises()

            await nextDay(wrapper)
            await vi.waitFor(() => expect(written.requests).toHaveLength(1))
            expect(written.requests[0]!.body).toEqual({ dueAt: '2026-11-27T20:00:00.000Z' })
        })

        it('sends a second move of the event once the first is written, with the version it left', async () => {
            const { written, release } = patch(body => ({ body: { data: { ...printer(body.dueAt as string), _version: 4 } } }), true)
            const wrapper = await mount()

            await nextDay(wrapper)
            await vi.waitFor(() => expect(written.requests).toHaveLength(1))
            await nextDay(wrapper)
            await flushPromises()
            expect(written.requests, 'the second move waits for the first').toHaveLength(1)

            release()
            await vi.waitFor(() => expect(written.requests).toHaveLength(2))
            expect(written.requests[1]!.body).toEqual({ dueAt: '2026-11-28T20:00:00.000Z' })
            expect(written.requests[1]!.headers.get('if-match')).toBe('"4"')
            await flushPromises()
            expect(useVectorNotifications().queue.value).toEqual([])
        })

        it('puts the event back and says why when the server refuses the move', async () => {
            const { written } = patch(() => ({ status: 409, body: { title: 'Conflict' } }))
            const wrapper = await mount()

            await nextDay(wrapper)
            await vi.waitFor(() => expect(useVectorNotifications().queue.value.map(toast => toast.text)).toEqual([useVectorT().t('list.move.conflict')]))
            await flushPromises()

            // moved again from where it was put back: the day after the 26th, not after the 27th
            await nextDay(wrapper)
            await vi.waitFor(() => expect(written.requests).toHaveLength(2))
            expect(written.requests[1]!.body).toEqual({ dueAt: '2026-11-27T20:00:00.000Z' })
        })

        it('takes back only the refused move when the list reloaded while it was written', async () => {
            const { written, release } = patch(() => ({ status: 409, body: { title: 'Conflict' } }), true)
            const wrapper = await mount()

            await nextDay(wrapper)
            await vi.waitFor(() => expect(written.requests).toHaveLength(1))

            // meanwhile someone else moved the event to the 25th and added another; the list reloads
            rows = [printer('2026-11-25T20:00:00.000Z'), { id: 2, subject: 'Scanner', status: 'open', dueAt: '2026-11-24T20:00:00.000Z', _version: 1 }]
            await wrapper.setProps({ q: 'p' })
            await vi.waitFor(() => expect(wrapper.find('[data-vx-event="2"]').exists()).toBe(true))

            release()
            await vi.waitFor(() => expect(useVectorNotifications().queue.value).toHaveLength(1))
            await flushPromises()
            expect(wrapper.find('[data-vx-event="2"]').exists(), 'the reloaded list stays').toBe(true)

            // the event stays where the server has it: the next move starts from the 25th
            await nextDay(wrapper)
            await vi.waitFor(() => expect(written.requests).toHaveLength(2))
            expect(written.requests[1]!.body).toEqual({ dueAt: '2026-11-26T20:00:00.000Z' })
        })
    })

    it('zooms from the week into the finer week, then the day, and back out to the month', async () => {
        const list = endpoint('/vector/r/tickets', () => ({ body: { data: [], total: 0, currentPage: 1, perPage: 50, lastPage: 1 } }))
        cleanups.push(list.unregister)
        const wrapper = await mountSuspended(VxResourceCalendar, { props: { resource: tickets(), filter: {}, view: 'week', date: '2026-11-26' } })
        await flushPromises()
        const zoomIn = () => wrapper.get(`button[aria-label="${useVectorT().t('list.calendar.zoomIn')}"]`).trigger('click')
        const zoomOut = () => wrapper.get(`button[aria-label="${useVectorT().t('list.calendar.zoomOut')}"]`).trigger('click')

        await zoomIn()
        expect(wrapper.emitted('navigate'), 'a finer hour scale, the same grid').toBeUndefined()
        await zoomIn()
        expect(wrapper.emitted('navigate')?.at(-1)).toEqual([{ view: 'day', date: '2026-11-26' }])

        await wrapper.setProps({ view: 'day' })
        await zoomOut()
        expect(wrapper.emitted('navigate')?.at(-1)).toEqual([{ view: 'week', date: '2026-11-26' }])
        await wrapper.setProps({ view: 'week' })
        const before = wrapper.emitted('navigate')!.length
        await zoomOut()
        expect(wrapper.emitted('navigate'), 'the week by the hour first').toHaveLength(before)
        await zoomOut()
        expect(wrapper.emitted('navigate')?.at(-1)).toEqual([{ view: 'month', date: '2026-11-26' }])
    })
})
