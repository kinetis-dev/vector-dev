import { describe, expect, it, vi } from 'vitest'
import { mountSuspended } from '@nuxt/test-utils/runtime'
import { flushPromises } from '@vue/test-utils'
import VxAuditChanges from '#vector/app/components/Vx/Audit/Changes.vue'
import { formatMoney, formatNumber } from '#vector/app/utils/format'
import type { VectorAuditEntry, VectorResource } from '#vector/app/types/vector'
import { field, resource } from '../fixtures'

// One audit entry's changes, as a record's audit and the audit page both
// show them: each value drawn by its field's own cell (an option by its
// label, money in its currency, a number in the UI's language), every
// value of a create, the earlier and the later value of anything else,
// and as text what no cell draws.

const products: VectorResource = resource({
    slug: 'products',
    fields: [
        field({ name: 'id', type: 'id' }),
        field({ name: 'status', type: 'select', options: [{ value: 'active', label: 'Active', color: null }, { value: 'archived', label: 'Archived', color: null }] }),
        field({ name: 'priceCents', label: 'Price', type: 'money', props: { currencyField: 'currency' } }),
        field({ name: 'currency' }),
        field({ name: 'stock', type: 'number' }),
        field({ name: 'tags', type: 'manyToMany' }),
        field({ name: 'manual', type: 'file' }),
        field({ name: 'photo', type: 'image' }),
    ],
})

async function changes(entry: Pick<VectorAuditEntry, 'event' | 'changes'>, on: VectorResource | null = products) {
    const wrapper = await mountSuspended(VxAuditChanges, { props: { entry, resource: on } })
    await flushPromises() // the cells are async components
    await vi.waitFor(() => expect(wrapper.html()).not.toContain('<!---->'))
    return wrapper
}

const side = (wrapper: Awaited<ReturnType<typeof changes>>, name: string, which: string) => wrapper.find(`[data-audit-field="${name}"] [data-audit-side="${which}"]`).text()

describe('VxAuditChanges', () => {
    it('shows an update\'s earlier and later value, each formatted by its field', async () => {
        const wrapper = await changes({
            event: 'update',
            changes: {
                status: { from: 'active', to: 'archived' },
                priceCents: { from: 1999, to: 2499 },
                currency: { from: 'EUR', to: 'EUR' },
                stock: { from: 1200, to: null },
            },
        })

        expect(wrapper.find('[data-audit-field="status"]').text()).toContain('Status:')
        expect([side(wrapper, 'status', 'from'), side(wrapper, 'status', 'to')]).toEqual(['Active', 'Archived'])
        expect([side(wrapper, 'priceCents', 'from'), side(wrapper, 'priceCents', 'to')]).toEqual([formatMoney(1999, 'EUR'), formatMoney(2499, 'EUR')])
        expect(wrapper.find('[data-audit-field="priceCents"]').text()).toContain('Price:')
        expect(side(wrapper, 'stock', 'from')).toBe(formatNumber(1200))
        expect(side(wrapper, 'stock', 'to')).toBe('—')
        wrapper.unmount()
    })

    it('shows every value of a create once', async () => {
        const wrapper = await changes({ event: 'create', changes: { status: 'active', stock: 3 } as never })

        expect(side(wrapper, 'status', 'value')).toBe('Active')
        expect(side(wrapper, 'stock', 'value')).toBe(formatNumber(3))
        expect(wrapper.find('[data-audit-side="from"]').exists()).toBe(false)
        wrapper.unmount()
    })

    it('shows as text what no cell draws: an attach\'s ids, a file or an image, a field the resource lacks, an entry of no resource', async () => {
        const attach = await changes({ event: 'attach', changes: { tags: { from: [1], to: [1, 4] }, retired: { from: { a: 1 }, to: 'x' } } })
        expect(side(attach, 'tags', 'to')).toBe('1, 4')
        expect(side(attach, 'retired', 'from')).toBe('{"a":1}')
        attach.unmount()

        // a file or an image: its stored key, not a cell that reads the record's document
        const files = await changes({ event: 'update', changes: { manual: { from: 'products/1/manual-v1.pdf', to: 'products/1/manual-v2.pdf' }, photo: { from: null, to: 'products/1/photo.png' } } })
        expect([side(files, 'manual', 'from'), side(files, 'manual', 'to')]).toEqual(['products/1/manual-v1.pdf', 'products/1/manual-v2.pdf'])
        expect(side(files, 'photo', 'to')).toBe('products/1/photo.png')
        expect(files.find('button').exists()).toBe(false)
        expect(files.find('img').exists()).toBe(false)
        files.unmount()

        const feature = await changes({ event: 'clear', changes: { count: { from: null, to: 3 } } }, null)
        expect(side(feature, 'count', 'to')).toBe('3')
        feature.unmount()

        const none = await changes({ event: 'delete', changes: {} })
        expect(none.text()).toBe('No field changes recorded.')
        none.unmount()
    })
})
