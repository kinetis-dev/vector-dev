import { afterEach, describe, expect, it } from 'vitest'
import { mountSuspended } from '@nuxt/test-utils/runtime'
import { flushPromises, type VueWrapper } from '@vue/test-utils'
import VxListColumnManager from '#vector/app/components/Vx/List/ColumnManager.vue'
import { resource } from '../fixtures'

// Which list columns show, and in what order: the dialog starts from the
// shown columns in their order, then the hidden ones, and writes the
// model only on Apply or Reset.

const mounted: VueWrapper[] = []

afterEach(() => {
    mounted.splice(0).forEach(wrapper => wrapper.unmount())
})

/** The manager over the fixture's id, name and color columns, showing $columns, opened. */
async function open(columns: string[]) {
    const wrapper = await mountSuspended(VxListColumnManager, { props: { resource: resource(), modelValue: columns } })
    mounted.push(wrapper)
    await wrapper.find('button[aria-label="Columns"]').trigger('click')
    await flushPromises()

    return wrapper
}

const items = () => [...document.querySelectorAll<HTMLElement>('.v-overlay__content .v-list-item')]
const titles = () => items().map(item => item.querySelector('.v-list-item-title')?.textContent?.trim())
const checkbox = (label: string) => document.querySelector<HTMLInputElement>(`.v-overlay__content input[aria-label="${label}"]`)!
const button = (text: string) => [...document.querySelectorAll<HTMLButtonElement>('.v-overlay__content button')].find(b => b.textContent?.trim() === text)!

describe('VxListColumnManager', () => {
    it('lists the shown columns in their order, then the hidden ones, each checkbox named by its column', async () => {
        await open(['name', 'id'])

        expect(titles()).toEqual(['Name', 'ID', 'Color'])
        expect(checkbox('Name').checked).toBe(true)
        expect(checkbox('ID').checked).toBe(true)
        expect(checkbox('Color').checked).toBe(false)
    })

    it('applies the order and the choice made, and nothing before Apply', async () => {
        const wrapper = await open(['name', 'id'])

        // color up above id, then shown; id hidden
        items()[2]!.querySelector<HTMLButtonElement>('button[aria-label="Move up"]')!.click()
        await flushPromises()
        expect(titles()).toEqual(['Name', 'Color', 'ID'])
        checkbox('Color').click()
        checkbox('ID').click()
        await flushPromises()
        expect(wrapper.emitted('update:modelValue')).toBeUndefined()

        button('Apply').click()
        await flushPromises()

        expect(wrapper.emitted('update:modelValue')).toEqual([[['name', 'color']]])
    })

    it('keeps the first column when every one is unticked', async () => {
        const wrapper = await open(['name'])

        checkbox('Name').click()
        await flushPromises()
        button('Apply').click()
        await flushPromises()

        expect(wrapper.emitted('update:modelValue')).toEqual([[['id']]])
    })

    it('resets to every column in the resource\'s order', async () => {
        const wrapper = await open(['color'])

        button('Reset').click()
        await flushPromises()

        expect(wrapper.emitted('update:modelValue')).toEqual([[['id', 'name', 'color']]])
    })
})
