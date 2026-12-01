import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { mockNuxtImport, mountSuspended } from '@nuxt/test-utils/runtime'
import { flushPromises } from '@vue/test-utils'
import VxResourceBoard from '#vector/app/components/Vx/Resource/Board.vue'
import type { VectorBoard, VectorRecord, VectorResource } from '#vector/app/types/vector'
import { endpoint, standaloneApi, type Received } from '../endpoints'
import { field, resource } from '../fixtures'

// The board: one list request per column, a card moved by the keyboard
// (the pointer drag shares its path) written at once and put back when
// the server refuses it, and no moving without the right to update.

// Enter on a card that cannot move opens it; a real navigation would
// finish after the test environment is gone
const { navigate } = vi.hoisted(() => ({ navigate: vi.fn() }))
mockNuxtImport('navigateTo', () => navigate)

const query = (request: Received) => Object.fromEntries(new URL(request.path, 'http://x').searchParams)

function tickets(board: Partial<VectorBoard> = {}, permissions: Partial<VectorResource['permissions']> = {}): VectorResource {
    const base = resource({ slug: 'tickets' })

    return resource({
        slug: 'tickets',
        label: 'Tickets',
        labelSingular: 'Ticket',
        titleField: 'subject',
        fields: [
            field({ name: 'id', type: 'id', readonly: true, sortable: true }),
            field({ name: 'subject' }),
            field({ name: 'status', type: 'select', options: [{ value: 'open', label: 'Open', color: 'info' }, { value: 'closed', label: 'Closed', color: 'grey' }] }),
            field({ name: 'position', type: 'number', sortable: true }),
        ],
        table: { ...base.table, columns: ['id', 'subject', 'status'], perPage: 2 },
        permissions: { ...base.permissions, ...permissions },
        board: { field: 'status', title: 'subject', position: 'position', ...board },
    })
}

const card = (id: number, status: string, position: number): VectorRecord => ({ id, subject: `Ticket ${id}`, status, position, _version: id * 10 })

describe('VxResourceBoard', () => {
    const cleanups: (() => void)[] = []
    let columns: Record<string, VectorRecord[]>

    beforeEach(() => {
        standaloneApi()
        navigate.mockReset()
        useVectorNotifications().queue.value = []
        columns = { open: [card(1, 'open', 1), card(2, 'open', 2)], closed: [card(3, 'closed', 1)] }
    })
    afterEach(() => cleanups.splice(0).forEach(unregister => unregister()))

    async function mount(resourceOf: VectorResource) {
        const list = endpoint('/vector/r/tickets', (request) => {
            const status = query(request)['filter[and][0][status][eq]']!
            const page = Number(query(request).page ?? 1)
            const all = columns[status] ?? []
            // two cards a page, as the resource's perPage asks
            return { body: { data: all.slice((page - 1) * 2, page * 2), total: all.length, currentPage: page, perPage: 2, lastPage: Math.max(1, Math.ceil(all.length / 2)) } }
        })
        cleanups.push(list.unregister)
        const wrapper = await mountSuspended(VxResourceBoard, { props: { resource: resourceOf, filter: { subject: { like: 'Ticket' } }, q: 'x' } })
        await vi.waitFor(() => expect(wrapper.text()).toContain('Ticket 3'))
        await flushPromises()

        return { wrapper, list }
    }

    const cardOf = (wrapper: Awaited<ReturnType<typeof mountSuspended>>, id: number) => wrapper.get(`[data-vx-card="${id}"]`)
    const columnText = (wrapper: Awaited<ReturnType<typeof mountSuspended>>, value: string) => wrapper.get(`[data-vx-board-column="${value}"]`).text()

    async function keys(wrapper: Awaited<ReturnType<typeof mountSuspended>>, id: number, ...pressed: string[]) {
        for (const key of pressed) await cardOf(wrapper, id).trigger('keydown', { key })
    }

    it('asks for each column by its value, with the list\'s filter and search, ordered by position then by key', async () => {
        const { wrapper, list } = await mount(tickets())

        expect(list.requests).toHaveLength(2)
        expect(query(list.requests[0]!)).toMatchObject({
            // the key after the position: cards that share one keep their order from page to page
            'filter[subject][like]': 'Ticket', 'filter[and][0][status][eq]': 'open', 'q': 'x', 'sort': 'position,id', 'page': '1', 'perPage': '2', 'columns': 'subject,status,position',
        })
        expect(query(list.requests[1]!)['filter[and][0][status][eq]']).toBe('closed')
        expect(columnText(wrapper, 'open')).toContain('Ticket 1')
        expect(columnText(wrapper, 'closed')).toContain('Ticket 3')
    })

    it('moves a card to another column at a place, renumbering the cards after it, in one changeset', async () => {
        const changes = endpoint('/vector/r/tickets/changes', request => ({
            body: { data: (request.body as { changes: { id: number, values: Record<string, unknown> }[] }).changes.map(c => ({ ...card(c.id, 'closed', 0), ...c.values, _version: 99 })) },
        }), 'POST')
        cleanups.push(changes.unregister)
        const { wrapper } = await mount(tickets())

        // Ticket 2 picked up, to the closed column, above Ticket 3
        await keys(wrapper, 2, ' ', 'ArrowRight', 'ArrowUp', 'Enter')
        await vi.waitFor(() => expect(changes.requests).toHaveLength(1))

        expect(changes.requests[0]!.body).toEqual({ changes: [
            { id: 2, version: 20, values: { status: 'closed', position: 0 } },
        ] })
        expect(columnText(wrapper, 'closed')).toMatch(/Ticket 2.*Ticket 3/s)
        expect(columnText(wrapper, 'open')).not.toContain('Ticket 2')
    })

    it('renumbers the cards that would no longer follow the dropped one', async () => {
        columns.closed = [card(3, 'closed', 0), card(4, 'closed', 1)]
        const changes = endpoint('/vector/r/tickets/changes', () => ({ body: { data: [] } }), 'POST')
        cleanups.push(changes.unregister)
        const { wrapper } = await mount(tickets())

        // Ticket 1 to the closed column, between Ticket 3 (0) and Ticket 4 (1)
        await keys(wrapper, 1, ' ', 'ArrowRight', 'Enter')
        await vi.waitFor(() => expect(changes.requests).toHaveLength(1))

        expect(changes.requests[0]!.body).toEqual({ changes: [
            { id: 1, version: 10, values: { status: 'closed', position: 0 } },
            { id: 3, version: 30, values: { position: 1 } },
            { id: 4, version: 40, values: { position: 2 } },
        ] })
    })

    it('loads the rest of a column before placing a card after its last loaded one, so no position is shared', async () => {
        // the open column's second page holds Ticket 5, right after Ticket 2
        columns.open = [card(1, 'open', 1), card(2, 'open', 2), card(5, 'open', 3)]
        const changes = endpoint('/vector/r/tickets/changes', () => ({ body: { data: [] } }), 'POST')
        cleanups.push(changes.unregister)
        const { wrapper, list } = await mount(tickets())
        expect(columnText(wrapper, 'open')).not.toContain('Ticket 5')

        // Ticket 3 to the open column, below Ticket 2, the last card loaded
        await keys(wrapper, 3, ' ', 'ArrowLeft', 'ArrowDown', 'ArrowDown', 'Enter')
        await vi.waitFor(() => expect(changes.requests).toHaveLength(1))

        const pages = list.requests.filter(r => query(r)['filter[and][0][status][eq]'] === 'open').map(r => query(r).page)
        expect(pages, 'the next page loaded before the write').toEqual(['1', '2'])
        expect(changes.requests[0]!.body).toEqual({ changes: [
            { id: 3, version: 30, values: { status: 'open', position: 3 } },
            { id: 5, version: 50, values: { position: 4 } },
        ] })
        expect(columnText(wrapper, 'open')).toMatch(/Ticket 2.*Ticket 3.*Ticket 5/s)
    })

    it('puts the card back and says why when the server reports a conflict', async () => {
        const changes = endpoint('/vector/r/tickets/changes', () => ({ status: 409, body: { title: 'Conflict' } }), 'POST')
        cleanups.push(changes.unregister)
        const { wrapper } = await mount(tickets())

        await keys(wrapper, 1, ' ', 'ArrowRight', 'Enter')
        await vi.waitFor(() => expect(changes.requests).toHaveLength(1))
        await vi.waitFor(() => expect(columnText(wrapper, 'open')).toContain('Ticket 1'))

        expect(columnText(wrapper, 'closed')).not.toContain('Ticket 1')
        expect(useVectorNotifications().queue.value.map(toast => toast.text)).toEqual([useVectorT().t('list.move.conflict')])
    })

    /** A changeset endpoint that answers 409 once $release is called. */
    function refusedLater() {
        let release!: () => void
        const answered = new Promise<void>((resolve) => { release = resolve })
        const changes = endpoint('/vector/r/tickets/changes', async () => {
            await answered
            return { status: 409, body: { title: 'Conflict' } }
        }, 'POST')
        cleanups.push(changes.unregister)

        return { changes, release }
    }

    it('takes back only the refused move, keeping a page loaded while it was written', async () => {
        columns.open = [card(1, 'open', 1), card(2, 'open', 2), card(5, 'open', 3)]
        columns.closed = [card(3, 'closed', 1), card(4, 'closed', 1)]
        const { changes, release } = refusedLater()
        const { wrapper } = await mount(tickets())

        // Ticket 1 between Ticket 3 and Ticket 4, which share a position: Ticket 4 is renumbered
        await keys(wrapper, 1, ' ', 'ArrowRight', 'ArrowDown', 'Enter')
        await vi.waitFor(() => expect(changes.requests).toHaveLength(1))
        expect(changes.requests[0]!.body).toEqual({ changes: [
            { id: 1, version: 10, values: { status: 'closed', position: 2 } },
            { id: 4, version: 40, values: { position: 3 } },
        ] })

        // the open column's next page arrives while the write is pending
        await wrapper.get('[data-vx-board-column="open"] .v-btn--block').trigger('click')
        await vi.waitFor(() => expect(columnText(wrapper, 'open')).toContain('Ticket 5'))

        release()
        await vi.waitFor(() => expect(columnText(wrapper, 'open')).toContain('Ticket 1'))
        expect(columnText(wrapper, 'open')).toMatch(/Ticket 1.*Ticket 2.*Ticket 5/s)
        expect(columnText(wrapper, 'closed')).not.toContain('Ticket 1')

        // Ticket 4 is back at its old position: moving Ticket 2 below it renumbers nothing past it
        const next = endpoint('/vector/r/tickets/changes', () => ({ body: { data: [] } }), 'POST')
        cleanups.push(next.unregister)
        await keys(wrapper, 2, ' ', 'ArrowRight', 'ArrowDown', 'ArrowDown', 'Enter')
        await vi.waitFor(() => expect(next.requests).toHaveLength(1))
        expect(next.requests[0]!.body).toEqual({ changes: [{ id: 2, version: 20, values: { status: 'closed', position: 2 } }] })
    })

    it('leaves a board that reloaded while a move was written as the server sent it', async () => {
        const { changes, release } = refusedLater()
        const { wrapper } = await mount(tickets())

        await keys(wrapper, 1, ' ', 'ArrowRight', 'Enter')
        await vi.waitFor(() => expect(changes.requests).toHaveLength(1))

        // someone else added Ticket 9; the list reloads before the refusal arrives
        columns.open = [card(1, 'open', 1), card(9, 'open', 2)]
        await wrapper.setProps({ q: 'y' })
        await vi.waitFor(() => expect(columnText(wrapper, 'open')).toContain('Ticket 9'))

        release()
        await vi.waitFor(() => expect(useVectorNotifications().queue.value).toHaveLength(1))
        await flushPromises()
        expect(columnText(wrapper, 'open')).toMatch(/Ticket 1.*Ticket 9/s)
        expect(columnText(wrapper, 'open')).not.toContain('Ticket 2')
    })

    type Change = { id: number, version: number, values: Record<string, unknown> }

    /** A promise the test resolves with $open. */
    function gate() {
        let open!: () => void
        const opened = new Promise<void>((resolve) => { open = resolve })

        return { opened, open }
    }

    /**
     * A changeset endpoint that answers the $n-th request once $hold
     * settles: with the status it returns as a refusal, or else with each
     * change written at its version plus one.
     */
    function changeset(hold: (changes: Change[], n: number) => unknown = () => undefined) {
        let seen = 0
        const changes = endpoint('/vector/r/tickets/changes', async (request) => {
            const sent = (request.body as { changes: Change[] }).changes
            const status = await hold(sent, seen++)
            if (typeof status === 'number') return { status, body: { title: 'Conflict' } }

            return { body: { data: sent.map(c => ({ id: c.id, ...c.values, _version: c.version + 1 })) } }
        }, 'POST')
        cleanups.push(changes.unregister)

        return changes
    }

    const countOf = (wrapper: Awaited<ReturnType<typeof mountSuspended>>, value: string) => wrapper.get(`[data-vx-board-column="${value}"] header .v-chip`).text()

    it('leaves a card where a later move took it when an earlier move of it is refused', async () => {
        const resourceOf = tickets()
        resourceOf.fields = resourceOf.fields.map(f => f.name === 'status' ? { ...f, options: [...f.options!, { value: 'waiting', label: 'Waiting', color: 'warning' }] } : f)
        columns.waiting = []
        const refusal = gate()
        // the move to Closed is refused once released; the move on to Waiting is accepted at once
        const changes = changeset(async (sent) => {
            if (sent[0]!.values.status !== 'closed') return
            await refusal.opened
            return 409
        })
        const { wrapper } = await mount(resourceOf)

        await keys(wrapper, 1, ' ', 'ArrowRight', 'Enter')
        await vi.waitFor(() => expect(columnText(wrapper, 'closed')).toContain('Ticket 1'))
        await keys(wrapper, 1, ' ', 'ArrowRight', 'Enter')
        await vi.waitFor(() => expect(columnText(wrapper, 'waiting')).toContain('Ticket 1'))

        refusal.open()
        await vi.waitFor(() => expect(changes.requests).toHaveLength(2))
        await vi.waitFor(() => expect(useVectorNotifications().queue.value).toHaveLength(1))
        await flushPromises()

        expect(columnText(wrapper, 'open')).not.toContain('Ticket 1')
        expect(columnText(wrapper, 'closed')).not.toContain('Ticket 1')
        expect(columnText(wrapper, 'waiting')).toContain('Ticket 1')
        expect([countOf(wrapper, 'open'), countOf(wrapper, 'closed'), countOf(wrapper, 'waiting')]).toEqual(['1', '1', '1'])
    })

    /**
     * Lets a write sent at once go out. The writes that must wait are then
     * proven to have waited by the version they carry: the one the write
     * before them returned.
     */
    const settle = async () => {
        await flushPromises()
        await flushPromises()
    }

    it('sends a second move of a card once the first is written, with the version it returned', async () => {
        const first = gate()
        const changes = changeset(async (_, n) => {
            if (n === 0) await first.opened
        })
        const { wrapper } = await mount(tickets())

        await keys(wrapper, 1, ' ', 'ArrowRight', 'Enter')
        await vi.waitFor(() => expect(changes.requests).toHaveLength(1))
        await keys(wrapper, 1, ' ', 'ArrowLeft', 'Enter')
        // the second move shows at once; its write waits
        await vi.waitFor(() => expect(columnText(wrapper, 'open')).toContain('Ticket 1'))
        await settle()
        expect(changes.requests).toHaveLength(1)

        first.open()
        await vi.waitFor(() => expect(changes.requests).toHaveLength(2))
        expect((changes.requests[1]!.body as { changes: Change[] }).changes[0]).toMatchObject({ id: 1, version: 11, values: { status: 'open' } })
    })

    it('sends the move of a card another move renumbered once that one is written, with its fresh version', async () => {
        columns.closed = [card(3, 'closed', 0), card(4, 'closed', 1)]
        const first = gate()
        const changes = changeset(async (_, n) => {
            if (n === 0) await first.opened
        })
        const { wrapper } = await mount(tickets())

        // Ticket 1 above Ticket 3, which it renumbers; then Ticket 3 to the open column
        await keys(wrapper, 1, ' ', 'ArrowRight', 'Enter')
        await vi.waitFor(() => expect(changes.requests).toHaveLength(1))
        expect((changes.requests[0]!.body as { changes: Change[] }).changes.map(c => c.id)).toEqual([1, 3, 4])
        await keys(wrapper, 3, ' ', 'ArrowLeft', 'Enter')
        await vi.waitFor(() => expect(columnText(wrapper, 'open')).toContain('Ticket 3'))
        await settle()
        expect(changes.requests).toHaveLength(1)

        first.open()
        await vi.waitFor(() => expect(changes.requests).toHaveLength(2))
        expect((changes.requests[1]!.body as { changes: Change[] }).changes[0]).toMatchObject({ id: 3, version: 31, values: { status: 'open' } })
        // the first write's answer leaves Ticket 3 where the second move put it
        expect(columnText(wrapper, 'open')).toContain('Ticket 3')
        expect(columnText(wrapper, 'closed')).not.toContain('Ticket 3')
    })

    it('still sends a waiting move when the write before it is refused', async () => {
        const refusal = gate()
        const changes = changeset(async (_, n) => {
            if (n !== 0) return
            await refusal.opened
            return 409
        })
        const { wrapper } = await mount(tickets())

        await keys(wrapper, 1, ' ', 'ArrowRight', 'Enter')
        await vi.waitFor(() => expect(changes.requests).toHaveLength(1))
        await keys(wrapper, 1, ' ', 'ArrowLeft', 'Enter')
        await settle()
        expect(changes.requests).toHaveLength(1)

        refusal.open()
        await vi.waitFor(() => expect(changes.requests).toHaveLength(2))
        // the refused write moved nothing: the version is the one the card was read with
        expect((changes.requests[1]!.body as { changes: Change[] }).changes[0]).toMatchObject({ id: 1, version: 10, values: { status: 'open' } })
        await flushPromises()
        expect(columnText(wrapper, 'open')).toContain('Ticket 1')
        expect(columnText(wrapper, 'closed')).not.toContain('Ticket 1')
        expect([countOf(wrapper, 'open'), countOf(wrapper, 'closed')]).toEqual(['2', '1'])
    })

    it('leaves a card moved there, back and there again where it is when only the first write is refused', async () => {
        const refusal = gate()
        const changes = changeset(async (_, n) => {
            if (n !== 0) return
            await refusal.opened
            return 500
        })
        const { wrapper } = await mount(tickets())

        await keys(wrapper, 1, ' ', 'ArrowRight', 'Enter')
        await vi.waitFor(() => expect(columnText(wrapper, 'closed')).toContain('Ticket 1'))
        await keys(wrapper, 1, ' ', 'ArrowLeft', 'Enter')
        await vi.waitFor(() => expect(columnText(wrapper, 'open')).toContain('Ticket 1'))
        await keys(wrapper, 1, ' ', 'ArrowRight', 'Enter')
        await vi.waitFor(() => expect(columnText(wrapper, 'closed')).toContain('Ticket 1'))

        refusal.open()
        await vi.waitFor(() => expect(changes.requests).toHaveLength(3))
        await vi.waitFor(() => expect(useVectorNotifications().queue.value).toHaveLength(1))
        await flushPromises()

        expect(columnText(wrapper, 'open')).not.toContain('Ticket 1')
        expect(columnText(wrapper, 'closed')).toContain('Ticket 1')
        expect([countOf(wrapper, 'open'), countOf(wrapper, 'closed')]).toEqual(['1', '2'])
    })

    it('keeps the order of a second reorder in a column when the first is refused', async () => {
        columns.open = [card(1, 'open', 1), card(2, 'open', 2), card(5, 'open', 3)]
        const refusal = gate()
        const changes = changeset(async (_, n) => {
            if (n !== 0) return
            await refusal.opened
            return 409
        })
        const { wrapper } = await mount(tickets())
        await wrapper.get('[data-vx-board-column="open"] .v-btn--block').trigger('click')
        await vi.waitFor(() => expect(columnText(wrapper, 'open')).toContain('Ticket 5'))

        // Ticket 1 below Ticket 2 (Ticket 5 renumbered), then below Ticket 5
        await keys(wrapper, 1, ' ', 'ArrowDown', 'Enter')
        await vi.waitFor(() => expect(columnText(wrapper, 'open')).toMatch(/Ticket 2.*Ticket 1.*Ticket 5/s))
        await keys(wrapper, 1, ' ', 'ArrowDown', 'Enter')
        await vi.waitFor(() => expect(columnText(wrapper, 'open')).toMatch(/Ticket 2.*Ticket 5.*Ticket 1/s))

        refusal.open()
        await vi.waitFor(() => expect(changes.requests).toHaveLength(2))
        await vi.waitFor(() => expect(useVectorNotifications().queue.value).toHaveLength(1))
        await flushPromises()

        expect(columnText(wrapper, 'open')).toMatch(/Ticket 2.*Ticket 5.*Ticket 1/s)
    })

    it('without a position, writes the select alone with the version it read, and puts the card back on a refusal', async () => {
        const patch = endpoint('/vector/r/tickets/1', () => ({ status: 422, body: { errors: [{ path: ['status'], message: 'Closed tickets need a resolution.' }] } }), 'PATCH')
        cleanups.push(patch.unregister)
        const { wrapper, list } = await mount(tickets({ position: null }))

        expect(query(list.requests[0]!).sort, 'the default sort orders the column').toBe('id')
        await keys(wrapper, 1, ' ', 'ArrowRight', 'Enter')
        await vi.waitFor(() => expect(patch.requests).toHaveLength(1))

        expect(patch.requests[0]!.body).toEqual({ status: 'closed' })
        expect(patch.requests[0]!.headers.get('if-match')).toBe('"10"')
        await vi.waitFor(() => expect(columnText(wrapper, 'open')).toContain('Ticket 1'))
        expect(useVectorNotifications().queue.value.map(toast => toast.text)).toEqual(['Closed tickets need a resolution.'])
    })

    it('leaves a key that is not sortable out of the sort, which the server would refuse', async () => {
        const resourceOf = tickets()
        resourceOf.fields = resourceOf.fields.map(f => f.name === 'id' ? { ...f, sortable: false } : f)
        const { list } = await mount(resourceOf)

        expect(query(list.requests[0]!).sort).toBe('position')
    })

    it('offers no moving to a user who may not update', async () => {
        const { wrapper } = await mount(tickets({}, { update: false }))

        await keys(wrapper, 1, ' ', 'ArrowRight', 'Enter')
        await flushPromises()

        expect(columnText(wrapper, 'open')).toContain('Ticket 1')
        expect(navigate, 'Enter opens the card instead').toHaveBeenCalledWith('/r/tickets/1')
        expect(wrapper.find('.vx-board-card--movable').exists()).toBe(false)
        expect(wrapper.find('#vx-board-hint').exists()).toBe(false)
    })
})
