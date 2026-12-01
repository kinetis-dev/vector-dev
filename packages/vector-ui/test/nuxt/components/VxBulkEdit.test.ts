import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { mountSuspended } from '@nuxt/test-utils/runtime'
import { flushPromises, type VueWrapper } from '@vue/test-utils'
import { VSelect } from 'vuetify/components'
import VxListBulkEdit from '#vector/app/components/Vx/List/BulkEdit.vue'
import type { VectorSelection } from '#vector/app/types/vector'
import { endpoint, standaloneApi } from '../endpoints'
import { field, resource, schema } from '../fixtures'

// Bulk edit writes the fields picked, and only those, to every selected
// record in one request; a refusal shows on the field it names.

const products = resource({
    slug: 'products',
    label: 'Products',
    labelSingular: 'Product',
    fields: [
        field({ name: 'id', type: 'id', label: 'ID', readonly: true }),
        field({ name: 'name' }),
        field({ name: 'stock', type: 'number' }),
        field({ name: 'secret', type: 'password' }),
    ],
})

const cleanups: (() => void)[] = []
const mounted: VueWrapper[] = []

beforeEach(() => {
    standaloneApi()
    useState('vector.schema').value = schema([products])
})

afterEach(() => {
    cleanups.splice(0).forEach(unregister => unregister())
    mounted.splice(0).forEach(wrapper => wrapper.unmount())
    useState('vector.schema').value = null
})

async function mount(selection: VectorSelection, count: number | null) {
    const wrapper = await mountSuspended(VxListBulkEdit, { props: { resource: products, selection, count } })
    mounted.push(wrapper)
    await flushPromises()

    return wrapper
}

/** Picks the fields to change, as the select would. */
async function choose(wrapper: VueWrapper, names: string[]) {
    wrapper.findComponent(VSelect).vm.$emit('update:modelValue', names)
    await flushPromises()
}

const overlay = () => document.querySelector('.v-overlay__content')!
const submit = () => overlay().querySelector<HTMLButtonElement>('button[type="submit"]')!
const input = (label: string) => [...overlay().querySelectorAll<HTMLInputElement>('input')].find(i => i.labels?.[0]?.textContent?.trim() === label || i.getAttribute('aria-label') === label)

describe('VxListBulkEdit', () => {
    it('offers the fields an update may write, never a password or a read-only one', async () => {
        const wrapper = await mount({ ids: [1, 2] }, 2)

        expect(wrapper.findComponent(VSelect).props('items')).toEqual([{ title: 'Name', value: 'name' }, { title: 'Stock', value: 'stock' }])
        expect(submit().disabled).toBe(true)
        expect(submit().textContent?.trim()).toBe('Apply to 2')
    })

    it('sends the chosen fields only, for the selection, and says how many it updated', async () => {
        useVectorNotifications().queue.value = []
        const batch = endpoint('/vector/r/products/batch', { body: { affected: 2 } }, 'POST')
        cleanups.push(batch.unregister)
        const wrapper = await mount({ ids: [1, 2] }, 2)

        await choose(wrapper, ['name', 'stock'])
        await choose(wrapper, ['name'])
        const name = input('Name')!
        name.value = 'Renamed'
        name.dispatchEvent(new Event('input'))
        await flushPromises()
        submit().click()

        await vi.waitFor(() => expect(wrapper.emitted('done')).toEqual([[2]]))
        expect(batch.requests[0]!.body).toEqual({ action: 'update', ids: [1, 2], fields: { name: 'Renamed' } })
        expect(useVectorNotifications().queue.value.map(n => n.text)).toContain('2 products updated.')
    })

    it('writes to every match of an uncounted list', async () => {
        const batch = endpoint('/vector/r/products/batch', { body: { affected: 40 } }, 'POST')
        cleanups.push(batch.unregister)
        const wrapper = await mount({ all: { filter: { stock: { eq: '0' } }, q: '' } }, null)
        expect(submit().textContent?.trim()).toBe('Apply to all matching')

        await choose(wrapper, ['stock'])
        const stock = input('Stock')!
        stock.value = '5'
        stock.dispatchEvent(new Event('input'))
        await flushPromises()
        submit().click()

        await vi.waitFor(() => expect(wrapper.emitted('done')).toEqual([[40]]))
        expect(batch.requests[0]!.body).toMatchObject({ action: 'update', all: { filter: { stock: { eq: '0' } }, q: '' }, fields: { stock: 5 } })
    })

    it('shows a refusal on the field it names, and stays open', async () => {
        const batch = endpoint('/vector/r/products/batch', { status: 422, body: { error: 'Validation failed.', errors: [{ path: ['name'], code: 'too_long', message: 'this value is too long.', parameters: {} }] } }, 'POST')
        cleanups.push(batch.unregister)
        const wrapper = await mount({ ids: [1] }, 1)

        await choose(wrapper, ['name'])
        const name = input('Name')!
        name.value = 'Far too long'
        name.dispatchEvent(new Event('input'))
        await flushPromises()
        submit().click()

        await vi.waitFor(() => expect(overlay().textContent).toContain('This value is too long.'))
        expect(wrapper.emitted('done')).toBeUndefined()
    })
})
