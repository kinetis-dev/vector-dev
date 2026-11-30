import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { mountSuspended } from '@nuxt/test-utils/runtime'
import { flushPromises, type VueWrapper } from '@vue/test-utils'
import { VAutocomplete, VImg, VSelect } from 'vuetify/components'
import VxResourceRelationPanel from '#vector/app/components/Vx/Resource/RelationPanel.vue'
import VxListFilterBar from '#vector/app/components/Vx/List/FilterBar.vue'
import VxCellImage from '#vector/app/components/Vx/Cell/Image.vue'
import { endpoint, standaloneApi, type Received } from '../endpoints'
import { field, resource, schema } from '../fixtures'

// An older request answering after a newer one: the newer answer stays.
// Each test holds the older answer until the newer one is shown, then
// lets it through and waits until it has been delivered.

const query = (request: Received) => Object.fromEntries(new URL(request.path, 'http://x').searchParams)

/** An answer held until `release()`; `delivered` settles once the endpoint has sent it. */
function held() {
    let release!: () => void
    let sent!: () => void
    const gate = new Promise<void>((resolve) => { release = resolve })
    const delivered = new Promise<void>((resolve) => { sent = resolve })

    return {
        release,
        delivered,
        /** Waits for the release, and marks the answer delivered once the endpoint has returned it. */
        async pass() {
            await gate
            setTimeout(sent)
        },
    }
}

describe('stale answers', () => {
    const cleanups: (() => void)[] = []
    const customers = resource({ slug: 'customers', label: 'Customers', labelSingular: 'Customer' })
    const target = resource({ slug: 'orders', label: 'Orders', labelSingular: 'Order', fields: resource().fields.slice(0, 2) })
    const orders = (ids: number[]) => ids.map(id => ({ id, name: `Order ${id}` }))

    beforeEach(() => {
        standaloneApi()
        useVectorSchema().schema.value = schema([customers, { ...target, table: { ...target.table, columns: ['id', 'name'], withoutCount: true } }])
    })
    afterEach(() => {
        cleanups.splice(0).forEach(unregister => unregister())
        useVectorSchema().clear()
    })

    it('keeps the relation panel on the newer record\'s page', async () => {
        const slow = held()
        const five = endpoint('/vector/r/customers/5/orders', async (request) => {
            const page = Number(query(request).page)
            if (page === 2) await slow.pass()

            return { body: { data: page === 1 ? orders([1, 2]) : orders([3]), currentPage: page, perPage: 10, total: null, lastPage: null, hasMore: page === 1 } }
        })
        const six = endpoint('/vector/r/customers/6/orders', () => ({ body: { data: orders([9]), currentPage: 1, perPage: 10, total: null, lastPage: null, hasMore: false } }))
        cleanups.push(five.unregister, six.unregister)
        const orderField = field({ name: 'orders', type: 'hasMany', views: ['show'], relation: { kind: 'hasMany', resource: 'orders', titleField: 'name', inverse: 'customer' } })
        const wrapper = await mountSuspended(VxResourceRelationPanel, { props: { owner: customers, record: { id: 5 }, field: orderField, canUpdate: false } })
        await vi.waitFor(() => expect(wrapper.text()).toContain('Order 1'))

        await wrapper.get('button[aria-label="Next page"]').trigger('click')
        await vi.waitFor(() => expect(five.requests).toHaveLength(2))
        await wrapper.setProps({ record: { id: 6 } })
        await vi.waitFor(() => expect(wrapper.text()).toContain('Order 9'))

        slow.release()
        await slow.delivered
        await flushPromises()
        expect(wrapper.text()).toContain('Order 9')
        expect(wrapper.text()).not.toContain('Order 3')
        expect(wrapper.text()).toContain('Page 1')
    })

    it('keeps the relation panel\'s newer attach search', async () => {
        const slow = held()
        const options = endpoint('/vector/r/customers/fields/tags/options', async (request) => {
            if (query(request).q === '') await slow.pass()

            return { body: { data: query(request).q === '' ? [{ id: 1, label: 'Everything' }] : [{ id: 2, label: 'Searched' }] } }
        })
        cleanups.push(options.unregister, endpoint('/vector/r/customers/5/tags', { body: { data: [], currentPage: 1, perPage: 10, total: 0, lastPage: 1 } }).unregister)
        useVectorSchema().schema.value = schema([customers, resource()])
        const tagsField = field({ name: 'tags', type: 'manyToMany', relation: { kind: 'manyToMany', resource: 'tags', titleField: 'name', inverse: null } })
        const wrapper = await mountSuspended(VxResourceRelationPanel, { props: { owner: customers, record: { id: 5 }, field: tagsField, canUpdate: true } })
        await flushPromises()

        await wrapper.findAll('button').find(b => b.text().includes('Attach'))!.trigger('click')
        await vi.waitFor(() => expect(options.requests).toHaveLength(1))
        const picker = () => wrapper.findComponent(VAutocomplete)
        picker().vm.$emit('update:search', 'sea')
        await vi.waitFor(() => expect(picker().props('items')).toEqual([{ id: 2, label: 'Searched' }]))

        slow.release()
        await slow.delivered
        await flushPromises()
        expect(picker().props('items')).toEqual([{ id: 2, label: 'Searched' }])
    })

    it('keeps the filter bar\'s options for the field picked last', async () => {
        const slow = held()
        const ownerOptions = endpoint('/vector/r/orders/fields/owner/options', async () => {
            await slow.pass()

            return { body: { data: [{ id: 1, label: 'An owner' }] } }
        })
        const shopOptions = endpoint('/vector/r/orders/fields/shop/options', { body: { data: [{ id: 2, label: 'A shop' }] } })
        cleanups.push(ownerOptions.unregister, shopOptions.unregister)
        const belongsTo = (name: string) => field({ name, type: 'belongsTo', filterable: true, operators: ['eq'], relation: { kind: 'belongsTo', resource: 'customers', titleField: 'name', inverse: null } })
        const bar = await mountSuspended(VxListFilterBar, { props: { resource: resource({ slug: 'orders', fields: [belongsTo('owner'), belongsTo('shop')] }), modelValue: {} } })
        await flushPromises()

        const pick = async (wrapper: VueWrapper, name: string) => {
            wrapper.findAllComponents(VSelect).find(s => s.props('label') === 'Field')!.vm.$emit('update:modelValue', name)
            await flushPromises()
        }
        await bar.findAll('button').find(b => b.text() === 'Add filter')!.trigger('click')
        await flushPromises()
        await pick(bar, 'owner')
        await vi.waitFor(() => expect(ownerOptions.requests).toHaveLength(1))
        await pick(bar, 'shop')
        const values = () => bar.findComponent(VAutocomplete)
        await vi.waitFor(() => expect(values().props('items')).toEqual([{ id: 2, label: 'A shop' }]))

        slow.release()
        await slow.delivered
        await flushPromises()
        expect(values().props('items')).toEqual([{ id: 2, label: 'A shop' }])
    })

    it('shows the newer record\'s image in a cell', async () => {
        const slow = held()
        const first = endpoint('/vector/r/tags/1/files/photo', async () => {
            await slow.pass()

            return { body: 'first', headers: { 'content-type': 'image/png' } }
        })
        const second = endpoint('/vector/r/tags/2/files/photo', { body: 'second', headers: { 'content-type': 'image/png' } })
        cleanups.push(first.unregister, second.unregister)
        const photo = field({ name: 'photo', type: 'image' })
        const wrapper = await mountSuspended(VxCellImage, { props: { field: photo, value: 'tags/photo.png', record: { id: 1 }, resource: resource(), context: 'index' } })
        await vi.waitFor(() => expect(first.requests).toHaveLength(1))

        await wrapper.setProps({ record: { id: 2 } })
        const src = () => wrapper.findComponent(VImg).exists() ? String(wrapper.findComponent(VImg).props('src')) : ''
        await vi.waitFor(() => expect(src()).toContain(btoa('second')))

        slow.release()
        await slow.delivered
        // the blob is read, then turned into a data URL by a FileReader, each answering in tasks of their own
        for (let task = 0; task < 5; task++) await new Promise(resolve => setTimeout(resolve))
        await flushPromises()
        expect(src()).toContain(btoa('second'))
    })
})
