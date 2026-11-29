import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { mountSuspended } from '@nuxt/test-utils/runtime'
import { flushPromises } from '@vue/test-utils'
import { h, nextTick } from 'vue'
import VectorLayout from '#vector/app/layouts/vector.vue'
import AuditPage from '#vector/app/pages/audit.vue'
import type { VectorGlobalAuditEntry, VectorSchema } from '#vector/app/types/vector'
import { endpoint, standaloneApi, type Received } from '../endpoints'
import { resource, schema } from '../fixtures'

// The audit page: its menu entry follows capabilities.audit; its filters
// live in the URL's query (read on a fresh load, written by Apply and
// Clear); it pages with "load more" over the server's cursor; an entry
// opens to show its changes, links its record while it exists, and names
// who made it; a 403 says why; a small screen shows cards.

const capabilities = (audit: boolean): VectorSchema['capabilities'] => ({ impersonation: false, queue: false, audit })

const entry = (id: number, overrides: Partial<VectorGlobalAuditEntry> = {}): VectorGlobalAuditEntry => ({
    id,
    resource: 'tags',
    recordId: String(id),
    event: 'update',
    actorId: '7',
    actorName: 'Ada Admin',
    impersonatorId: null,
    impersonatorName: null,
    origin: null,
    changes: { name: { from: 'Old', to: 'New' } },
    createdAt: '2026-11-01T10:00:00.000Z',
    linked: true,
    ...overrides,
})

const query = (request: Received) => Object.fromEntries(new URL(request.path, 'http://x').searchParams)

describe('the Audit menu entry', () => {
    const cleanups: (() => void)[] = []

    beforeEach(() => {
        standaloneApi()
        useVectorAuthStore().adopt('jwt', 3600, { id: 1, name: 'Vector Admin' })
        cleanups.push(endpoint('/vector/badges', { body: { data: {} } }).unregister)
    })

    afterEach(() => {
        cleanups.splice(0).forEach(unregister => unregister())
        useVectorSchema().clear()
        useVectorAuthStore().clear()
    })

    it.each([[true], [false]])('is there when capabilities.audit is %s', async (audit) => {
        cleanups.push(endpoint('/vector/schema', { body: schema([], { capabilities: capabilities(audit) }) }).unregister)
        const wrapper = await mountSuspended(VectorLayout, { route: '/', slots: { default: () => h('p', 'Home') } })
        await flushPromises()

        expect(wrapper.find('[data-nav="audit"]').exists()).toBe(audit)
        if (audit) expect(wrapper.find('[data-nav="audit"]').text()).toContain('Audit')
        wrapper.unmount()
    })
})

describe('the Audit page', () => {
    const cleanups: (() => void)[] = []

    beforeEach(() => {
        standaloneApi()
        useVectorAuthStore().adopt('jwt', 3600, { id: 1, name: 'Vector Admin' })
        useVectorSchema().schema.value = schema([resource(), resource({ slug: 'products', label: 'Products' })], { capabilities: capabilities(true) })
    })

    afterEach(() => {
        cleanups.splice(0).forEach(unregister => unregister())
        useVectorSchema().clear()
        useVectorAuthStore().clear()
        window.innerWidth = 1280
        window.dispatchEvent(new Event('resize'))
    })

    function serve(reply: (request: Received) => { status?: number, body?: unknown }) {
        const mock = endpoint('/vector/audit', reply)
        cleanups.push(mock.unregister)
        return mock
    }

    async function open(route: string) {
        const wrapper = await mountSuspended(AuditPage, { route })
        // the first page has arrived, or was refused
        await vi.waitFor(() => expect(wrapper.find('[aria-label="Loading the audit…"]').exists()).toBe(false))
        return wrapper
    }

    it('reads its filters from the URL on a fresh load and asks the server for them', async () => {
        const audit = serve(() => ({ body: { data: [entry(3)], nextCursor: null } }))
        const wrapper = await open('/audit?resource=tags&record=3&event=update&impersonated=1')

        expect(query(audit.requests[0]!)).toEqual({ resource: 'tags', record: '3', event: 'update', impersonated: 'true' })
        expect(wrapper.find('[data-filter="record"] input').element).toHaveProperty('value', '3')
        expect(wrapper.find('[data-audit-entry="3"]').exists()).toBe(true)
        wrapper.unmount()
    })

    it('writes the form\'s filters into the URL on Apply, and empties them on Clear', async () => {
        const audit = serve(() => ({ body: { data: [], nextCursor: null } }))
        const wrapper = await open('/audit')
        const router = useRouter()

        await wrapper.find('[data-filter="actor"] input').setValue('7')
        await wrapper.find('[data-filter="origin"] input').setValue('assistant')
        await wrapper.find('[data-audit-filters]').trigger('submit')

        await vi.waitFor(() => expect(router.currentRoute.value.query).toEqual({ actor: '7', origin: 'assistant' }))
        await vi.waitFor(() => expect(query(audit.requests.at(-1)!)).toEqual({ actor: '7', origin: 'assistant' }))
        await vi.waitFor(() => expect(wrapper.find('[data-state="empty"]').exists()).toBe(true))

        await wrapper.find('[data-audit-clear]').trigger('click')
        await vi.waitFor(() => expect(router.currentRoute.value.query).toEqual({}))
        await vi.waitFor(() => expect(query(audit.requests.at(-1)!)).toEqual({}))
        await flushPromises()
        expect(wrapper.find('[data-filter="actor"] input').element).toHaveProperty('value', '')
        wrapper.unmount()
    })

    it('loads the next page after the cursor and adds it below', async () => {
        const audit = serve(request => ({ body: query(request).cursor === '9' ? { data: [entry(8)], nextCursor: null } : { data: [entry(10), entry(9)], nextCursor: 9 } }))
        const wrapper = await open('/audit?resource=tags')

        await wrapper.find('[data-audit-more]').trigger('click')
        await vi.waitFor(() => expect(wrapper.findAll('[data-audit-entry]')).toHaveLength(3))

        expect(query(audit.requests[1]!)).toEqual({ resource: 'tags', cursor: '9' })
        expect(wrapper.findAll('[data-audit-entry]').map(row => row.attributes('data-audit-entry'))).toEqual(['10', '9', '8'])
        expect(wrapper.find('[data-audit-more]').exists()).toBe(false)
        wrapper.unmount()
    })

    it('names the actor, links a record that exists, and opens an entry to its changes', async () => {
        serve(() => ({ body: { data: [
            entry(2, { impersonatorId: '1', impersonatorName: 'Root', origin: 'assistant' }),
            entry(1, { recordId: '99', linked: false, event: 'delete', changes: {} }),
        ], nextCursor: null } }))
        const wrapper = await open('/audit')

        const first = wrapper.find('[data-audit-entry="2"]')
        expect(first.find('[data-audit-actor]').text()).toContain('Ada Admin')
        expect(first.find('[data-audit-actor]').text()).toContain('Root')
        expect(first.find('[data-audit-record] a').attributes('href')).toMatch(/\/r\/tags\/2$/)
        expect(first.find('[data-audit-origin="assistant"]').text()).toBe('assistant')
        expect(wrapper.find('[data-audit-entry="1"] [data-audit-record] a').exists()).toBe(false)
        expect(wrapper.find('[data-audit-entry="1"] [data-audit-record]').text()).toBe('99')

        expect(wrapper.find('[data-audit-detail="2"]').exists()).toBe(false)
        await first.find('[data-audit-toggle]').trigger('click')
        await flushPromises()
        const detail = wrapper.find('[data-audit-detail="2"]')
        // drawn by the name field's own cell, an async component
        await vi.waitFor(() => expect(detail.find('[data-audit-field="name"] [data-audit-side="from"]').text()).toBe('Old'))
        expect(detail.find('[data-audit-field="name"] [data-audit-side="to"]').text()).toBe('New')
        wrapper.unmount()
    })

    it('says why when the server refuses the audit', async () => {
        serve(() => ({ status: 403, body: { error: 'This account may not browse the audit.' } }))
        const wrapper = await open('/audit')

        expect(wrapper.find('[data-state="no-access"]').text()).toContain('may not view the audit')
        wrapper.unmount()
    })

    it('shows each entry as a card on a small screen', async () => {
        window.innerWidth = 500
        window.dispatchEvent(new Event('resize'))
        await nextTick()
        serve(() => ({ body: { data: [entry(5)], nextCursor: null } }))
        const wrapper = await open('/audit')

        expect(wrapper.find('[data-audit-layout="cards"]').exists()).toBe(true)
        expect(wrapper.find('[data-audit-layout="table"]').exists()).toBe(false)
        expect(wrapper.find('[data-audit-entry="5"]').text()).toContain('Ada Admin')
        wrapper.unmount()
    })
})
