import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { mountSuspended } from '@nuxt/test-utils/runtime'
import { VBtn } from 'vuetify/components'
import VxResourceAudit from '#vector/app/components/Vx/Resource/Audit.vue'
import type { VectorAuditEntry } from '#vector/app/types/vector'
import { endpoint, standaloneApi } from '../endpoints'
import { field, resource, schema } from '../fixtures'

// A record's own audit: titled Audit, each entry naming who made it (and
// who impersonated them) by name, else by id, and its changes drawn as
// the audit page draws them, by each field's own cell.

const tags = resource({
    fields: [
        field({ name: 'id', type: 'id' }),
        field({ name: 'name' }),
        field({ name: 'status', type: 'select', options: [{ value: 'on', label: 'Shown', color: null }, { value: 'off', label: 'Hidden', color: null }] }),
    ],
})

const entry = (id: number, overrides: Partial<VectorAuditEntry> = {}): VectorAuditEntry => ({
    id, event: 'update', actorId: '7', actorName: 'Ada Admin', impersonatorId: null, impersonatorName: null, origin: null,
    changes: { status: { from: 'on', to: 'off' } }, createdAt: '2026-11-01T10:00:00.000Z', ...overrides,
})

describe('VxResourceAudit', () => {
    const cleanups: (() => void)[] = []

    beforeEach(() => {
        standaloneApi()
        useVectorAuthStore().adopt('jwt', 3600, { id: 1, name: 'Vector Admin' })
    })

    afterEach(() => {
        cleanups.splice(0).forEach(unregister => unregister())
        useVectorAuthStore().clear()
    })

    it('names who made each change and draws its values by field', async () => {
        cleanups.push(endpoint('/vector/r/tags/1/audit', { body: { data: [
            entry(2, { impersonatorId: '1', impersonatorName: 'Root' }),
            entry(1, { actorName: null, event: 'create', changes: { name: 'Mugs' } as never }),
        ] } }).unregister)
        const wrapper = await mountSuspended(VxResourceAudit, { props: { resource: tags, id: 1 } })

        await vi.waitFor(() => expect(wrapper.findAll('[data-audit-field]')).toHaveLength(2))
        expect(wrapper.find('.v-card-title').text()).toBe('Audit')
        expect(wrapper.text()).toContain('by Ada Admin')
        expect(wrapper.text()).toContain('Root')
        expect(wrapper.text()).toContain('by 7')
        await vi.waitFor(() => expect(wrapper.find('[data-audit-field="status"] [data-audit-side="to"]').text()).toBe('Hidden'))
        expect(wrapper.find('[data-audit-field="name"] [data-audit-side="value"]').text()).toBe('Mugs')
        wrapper.unmount()
    })
    it('links a full trail to every change on the audit page, and a shorter one to nothing', async () => {
        useVectorSchema().schema.value = schema([tags], { capabilities: { impersonation: false, queue: false, audit: true } })
        const answers = [100, 99]
        cleanups.push(endpoint('/vector/r/tags/1/audit', () => ({ body: { data: Array.from({ length: answers.shift()! }, (_, i) => entry(i + 1)) } })).unregister)

        try {
            const full = await mountSuspended(VxResourceAudit, { props: { resource: tags, id: 1 } })
            await vi.waitFor(() => expect(full.find('[data-audit-every-change]').exists()).toBe(true))
            expect(full.findAllComponents(VBtn).find(b => b.attributes('data-audit-every-change') !== undefined)!.props('to')).toBe('/audit?resource=tags&record=1')
            full.unmount()

            clearNuxtData()
            const shorter = await mountSuspended(VxResourceAudit, { props: { resource: tags, id: 1 } })
            await vi.waitFor(() => expect(shorter.findAll('.v-timeline-item')).toHaveLength(99))
            expect(shorter.find('[data-audit-every-change]').exists()).toBe(false)
            shorter.unmount()
        } finally {
            useVectorSchema().clear()
        }
    })
})
