import { describe, expect, it } from 'vitest'
import { mountSuspended } from '@nuxt/test-utils/runtime'
import { flushPromises } from '@vue/test-utils'
import { defineComponent, h, ref, type Component } from 'vue'
import { VForm } from 'vuetify/components'
import VxInputBoolean from '#vector/app/components/Vx/Input/Boolean.vue'
import VxInputBooleanGroup from '#vector/app/components/Vx/Input/BooleanGroup.vue'
import VxInputKeyValue from '#vector/app/components/Vx/Input/KeyValue.vue'
import type { VectorField } from '#vector/app/types/vector'
import { field } from '../fixtures'

// A switch, a flag group and a key-value field: what each makes of the
// clicks and keys typed into it, and the rules each holds the form to
// before anything is sent.

const contact = field({ name: 'contact', label: 'Contact by', type: 'booleanGroup', options: [{ value: 'newsletter', label: 'Newsletter', color: null }, { value: 'sms', label: 'Text message', color: null }] })
const labels = field({ name: 'labels', label: 'Labels', type: 'keyValue' })
const accepted = field({ name: 'accepted', label: 'Accepted', type: 'boolean' })

/** The input in a form, its model kept by the host as a form keeps it; `validate()` runs the form's validation. */
async function inForm(input: Component, of: VectorField, start: unknown, rules: ((v: unknown) => true | string)[] = []) {
    const value = ref<unknown>(start)
    const Host = defineComponent({
        setup: () => () => h(VForm, null, () => h(input, { 'field': of, rules, 'errorMessages': [], 'modelValue': value.value, 'onUpdate:modelValue': (v: unknown) => { value.value = v } })),
    })
    const wrapper = await mountSuspended(Host)
    await flushPromises()

    return {
        wrapper,
        value,
        validate: async () => {
            const result = await (wrapper.findComponent(VForm).vm as unknown as { validate: () => Promise<{ valid: boolean }> }).validate()
            await flushPromises()
            return result.valid
        },
    }
}

describe('the flag group', () => {
    it('writes every option, on or off, when one is checked', async () => {
        const { wrapper, value } = await inForm(VxInputBooleanGroup, contact, null)

        await wrapper.findAll('input[type="checkbox"]')[1]!.setValue(true)

        expect(value.value).toEqual({ newsletter: false, sms: true })
    })

    it('holds the form to its rules', async () => {
        const { wrapper, validate } = await inForm(VxInputBooleanGroup, contact, { newsletter: false, sms: false }, [v => Object.values(v as Record<string, boolean>).some(Boolean) || 'Pick one.'])

        expect(await validate()).toBe(false)
        expect(wrapper.text()).toContain('Pick one.')

        await wrapper.findAll('input[type="checkbox"]')[0]!.setValue(true)
        expect(await validate()).toBe(true)
    })
})

describe('the key-value field', () => {
    it('makes an object of its rows, leaving out a row without a key, and names a repeated key', async () => {
        const { wrapper, value } = await inForm(VxInputKeyValue, labels, { color: 'red' })
        const add = () => wrapper.findAll('button').find(b => b.text() === 'Add entry')!.trigger('click')

        await add()
        let inputs = wrapper.findAll('input')
        await inputs[3]!.setValue('blue')
        expect(value.value).toEqual({ color: 'red' })

        await inputs[2]!.setValue('size')
        expect(value.value).toEqual({ color: 'red', size: 'blue' })

        await add()
        inputs = wrapper.findAll('input')
        await inputs[4]!.setValue('color')
        await inputs[5]!.setValue('green')
        expect(value.value).toEqual({ color: 'green', size: 'blue' })
        expect(wrapper.find('[role="alert"]').text()).toBe('Used more than once: color. The last one is kept.')
    })

    it('holds the form to its rules', async () => {
        const { wrapper, validate } = await inForm(VxInputKeyValue, labels, null, [v => Object.keys(v ?? {}).length > 0 || 'Add one entry.'])

        expect(await validate()).toBe(false)
        expect(wrapper.text()).toContain('Add one entry.')
    })
})

describe('the switch', () => {
    it('holds the form to its rules', async () => {
        const { wrapper, validate } = await inForm(VxInputBoolean, accepted, false, [v => v === true || 'Accept first.'])

        expect(await validate()).toBe(false)
        expect(wrapper.text()).toContain('Accept first.')

        await wrapper.find('input[type="checkbox"]').setValue(true)
        expect(await validate()).toBe(true)
    })
})
