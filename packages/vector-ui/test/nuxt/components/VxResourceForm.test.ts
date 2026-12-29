import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { mountSuspended } from '@nuxt/test-utils/runtime'
import { flushPromises, type DOMWrapper, type VueWrapper } from '@vue/test-utils'
import { EditorView } from '@codemirror/view'
import VxResourceForm from '#vector/app/components/Vx/Resource/Form.vue'
import { endpoint, standaloneApi } from '../endpoints'
import { field, resource, rule } from '../fixtures'

const tags = resource()
const cleanups: (() => void)[] = []
const mock = (...args: Parameters<typeof endpoint>) => {
    const registered = endpoint(...args)
    cleanups.push(registered.unregister)
    return registered
}

beforeEach(() => {
    standaloneApi()
    useVectorNotifications().queue.value = []
})

// unmounted after each test: a page form listens to the keyboard (Ctrl/Cmd+S), and the app shows one at a time
const mounted: VueWrapper[] = []
afterEach(() => {
    cleanups.splice(0).forEach(unregister => unregister())
    mounted.splice(0).forEach(wrapper => wrapper.unmount())
})

async function mountForm(props: InstanceType<typeof VxResourceForm>['$props']) {
    const wrapper = await mountSuspended(VxResourceForm, { props })
    mounted.push(wrapper)
    await flushPromises() // inputs are async components
    await vi.waitFor(() => expect(wrapper.findAll('input').length).toBeGreaterThan(0))
    return wrapper
}

// a field's visible label: a control's label, or a code editor's caption
const LABEL = 'label, .vx-code-frame > div[id]'

/** The input a field renders, found by its visible label. */
function input(wrapper: VueWrapper, label: string) {
    const control = wrapper.findAll('.v-input').find(i => i.find(LABEL).exists() && i.find(LABEL).text() === label)
    if (!control) throw new Error(`No input labelled ${label}; have: ${wrapper.findAll('.v-input').map(i => i.find(LABEL)).filter(l => l.exists()).map(l => l.text()).join(', ')}`)
    return control
}

/** The code editor inside an input, once it has loaded, to type into as a user would. */
async function editorIn(control: DOMWrapper<Element>): Promise<EditorView> {
    await vi.waitFor(() => expect(control.find('.cm-editor').exists()).toBe(true))
    return EditorView.findFromDOM(control.find('.cm-editor').element as HTMLElement)!
}

/** The label of every input shown, once each (an outlined field renders its label twice: resting and floating). */
const labels = (wrapper: VueWrapper) => wrapper.findAll('.v-input').map(i => i.find('label').text())

async function submit(wrapper: VueWrapper) {
    await wrapper.find('form').trigger('submit')
    await flushPromises()
}

describe('VxResourceForm', () => {
    it('renders one input per editable field, never the id', async () => {
        const form = await mountForm({ resource: tags, operation: 'create' })

        expect(labels(form)).toEqual(['Name', 'Color'])
        expect(form.text()).toContain('Create')
    })

    it('checks the client rules before sending anything', async () => {
        const create = mock('/vector/r/tags', { body: { data: { id: 1 }, permissions: {} } }, 'POST')
        const form = await mountForm({ resource: tags, operation: 'create' })

        await submit(form)

        await vi.waitFor(() => expect(input(form, 'Name').text()).toContain('Required'))
        expect(input(form, 'Color').text()).toContain('Required')
        expect(create.requests).toHaveLength(0)
        expect(form.emitted('saved')).toBeUndefined()

        await input(form, 'Name').find('input').setValue('x'.repeat(61))
        await submit(form)
        await vi.waitFor(() => expect(input(form, 'Name').text()).toContain('At most 60 characters'))
        expect(create.requests).toHaveLength(0)
    })

    it('creates the record with every editable field and reports it saved', async () => {
        const create = mock('/vector/r/tags', { status: 201, body: { data: { id: 42, name: 'Sale', color: '#ff0000' }, permissions: {} } }, 'POST')
        const form = await mountForm({ resource: tags, operation: 'create' })

        await input(form, 'Name').find('input').setValue('Sale')
        await input(form, 'Color').find('input').setValue('#ff0000')
        await submit(form)

        await vi.waitFor(() => expect(form.emitted('saved')).toBeDefined())
        expect(create.requests[0]!.body).toEqual({ name: 'Sale', color: '#ff0000' })
        expect(form.emitted('saved')![0]).toEqual([{ id: 42, name: 'Sale', color: '#ff0000' }, 'close'])
        expect(useVectorNotifications().queue.value).toContainEqual(expect.objectContaining({ text: 'Tag saved.', color: 'success' }))
    })

    it('sends a create again with its key, and an edited one with a new key', async () => {
        let answers = 0
        const create = mock('/vector/r/tags', () => (++answers < 3 ? { status: 503, body: { error: 'Try again.' } } : { status: 201, body: { data: { id: 42 }, permissions: {} } }), 'POST')
        const form = await mountForm({ resource: tags, operation: 'create' })

        await input(form, 'Name').find('input').setValue('Sale')
        await input(form, 'Color').find('input').setValue('#ff0000')
        await submit(form)
        await vi.waitFor(() => expect(create.requests).toHaveLength(1))
        await submit(form)
        await vi.waitFor(() => expect(create.requests).toHaveLength(2))
        await input(form, 'Name').find('input').setValue('Sales')
        await submit(form)
        await vi.waitFor(() => expect(form.emitted('saved')).toBeDefined())

        const [first, again, edited] = create.requests.map(r => r.headers.get('idempotency-key'))
        expect(first).toMatch(/^"[0-9a-f-]{36}"$/)
        expect(again).toBe(first)
        expect(edited).toMatch(/^"[0-9a-f-]{36}"$/)
        expect(edited).not.toBe(first)
    })

    it('puts the server\'s 422 on the field it names, and clears it once edited', async () => {
        mock('/vector/r/tags', { status: 422, body: { errors: [{ path: ['name'], message: 'this name is already used.' }] } }, 'POST')
        const form = await mountForm({ resource: tags, operation: 'create' })

        await input(form, 'Name').find('input').setValue('Sale')
        await input(form, 'Color').find('input').setValue('#ff0000')
        await submit(form)

        await vi.waitFor(() => expect(input(form, 'Name').text()).toContain('This name is already used.'))
        expect(form.emitted('saved')).toBeUndefined()

        await input(form, 'Name').find('input').setValue('Summer sale')
        expect(input(form, 'Name').text()).not.toContain('This name is already used.')
    })

    it('sends an embedded value\'s fields by their paths and shows a 422 on the field its path names', async () => {
        const customers = resource({
            slug: 'customers',
            label: 'Customers',
            labelSingular: 'Customer',
            fields: [field({ name: 'company.name', label: 'Company name', nullable: true }), field({ name: 'company.vatNumber', label: 'Company vat number', nullable: true })],
        })
        const create = mock('/vector/r/customers', { status: 422, body: { errors: [{ path: ['company.vatNumber'], message: 'is not a value this field accepts.' }] } }, 'POST')
        const form = await mountForm({ resource: customers, operation: 'create' })

        await input(form, 'Company name').find('input').setValue('Acme')
        await input(form, 'Company vat number').find('input').setValue('12-345')
        await submit(form)

        await vi.waitFor(() => expect(input(form, 'Company vat number').text()).toContain('Is not a value this field accepts.'))
        expect(create.requests[0]!.body).toEqual({ 'company.name': 'Acme', 'company.vatNumber': '12-345' })
        expect(form.find('.v-alert').exists()).toBe(false)
    })

    it('shows a 422 on a field it hides above the form, under the field\'s label', async () => {
        const base = resource()
        // the color is asked for only once the name is "Sale"
        const conditional = resource({ fields: base.fields.map(f => f.name === 'color' ? { ...f, conditions: { visible: [{ field: 'name', op: 'eq', value: 'Sale' }], required: [], disabled: [] } } : f) })
        mock('/vector/r/tags', { status: 422, body: { errors: [{ path: ['color'], message: 'this value should not be blank.' }] } }, 'POST')
        const form = await mountForm({ resource: conditional, operation: 'create' })

        await input(form, 'Name').find('input').setValue('Winter')
        expect(labels(form)).toEqual(['Name'])
        await submit(form)

        await vi.waitFor(() => expect(form.find('.v-alert').exists()).toBe(true))
        expect(form.find('.v-alert').text()).toContain('Color: This value should not be blank.')
    })

    it('ignores a 422 entry that is not a violation', async () => {
        mock('/vector/r/tags', { status: 422, body: { errors: [null, 'oops', { path: 'name', message: 'not a path' }, { path: ['name'], message: 'this name is already used.' }] } }, 'POST')
        const form = await mountForm({ resource: tags, operation: 'create' })

        await input(form, 'Name').find('input').setValue('Sale')
        await input(form, 'Color').find('input').setValue('#ff0000')
        await submit(form)

        await vi.waitFor(() => expect(input(form, 'Name').text()).toContain('This name is already used.'))
        expect(form.text()).not.toContain('not a path')
    })

    it('shows a failure that names no field above the form', async () => {
        mock('/vector/r/tags', { status: 403, body: { error: 'You may not create tags.' } }, 'POST')
        const form = await mountForm({ resource: tags, operation: 'create' })

        await input(form, 'Name').find('input').setValue('Sale')
        await input(form, 'Color').find('input').setValue('#ff0000')
        await submit(form)

        await vi.waitFor(() => expect(form.find('.v-alert').text()).toContain('You may not create tags.'))
    })

    it('updates only what changed, with the record version', async () => {
        const update = mock('/vector/r/tags/7', { body: { data: { id: 7, name: 'Winter sale', color: '#0000ff' }, permissions: {} } }, 'PATCH')
        const form = await mountForm({ resource: tags, operation: 'update', record: { id: 7, name: 'Sale', color: '#0000ff', _version: 4 } })

        expect(input(form, 'Name').find('input').element.value).toBe('Sale')
        expect(form.text()).toContain('Save')

        await input(form, 'Name').find('input').setValue('Winter sale')
        await submit(form)

        await vi.waitFor(() => expect(form.emitted('saved')).toBeDefined())
        expect(update.requests[0]!.body).toEqual({ name: 'Winter sale' })
        expect(update.requests[0]!.headers.get('if-match')).toBe('"4"')
    })

    it('follows conditions: a field shows only while its condition holds', async () => {
        const products = resource({
            slug: 'products',
            label: 'Products',
            labelSingular: 'Product',
            fields: [
                field({ name: 'name', nullable: false, rules: [rule('NotBlank')] }),
                field({
                    name: 'code',
                    label: 'Release code',
                    conditions: { visible: [{ field: 'name', op: 'ne', value: 'draft' }], required: [], disabled: [] },
                }),
            ],
        })
        const form = await mountForm({ resource: products, operation: 'create' })

        await input(form, 'Name').find('input').setValue('draft')
        expect(labels(form)).toEqual(['Name'])

        await input(form, 'Name').find('input').setValue('Mug')
        expect(labels(form)).toEqual(['Name', 'Release code'])
    })

    it('emits cancel', async () => {
        const form = await mountForm({ resource: tags, operation: 'create' })

        await form.findAll('button').find(b => b.text() === 'Cancel')!.trigger('click')

        expect(form.emitted('cancel')).toHaveLength(1)
    })
})

describe('VxResourceForm: unsaved changes and save variants', () => {
    const exposed = (form: VueWrapper) => form.vm as unknown as { dirty: boolean, reset: () => void }
    const menuItems = () => [...document.querySelectorAll<HTMLElement>('.v-overlay__content .v-list-item')]

    it('knows when it holds unsaved changes', async () => {
        const form = await mountForm({ resource: tags, operation: 'update', record: { id: 7, name: 'Sale', color: '#0000ff', _version: 1 } })
        expect(exposed(form).dirty).toBe(false)

        await input(form, 'Name').find('input').setValue('Winter sale')
        expect(exposed(form).dirty).toBe(true)

        await input(form, 'Name').find('input').setValue('Sale')
        expect(exposed(form).dirty).toBe(false)
    })

    it('is clean again once saved', async () => {
        mock('/vector/r/tags/7', { body: { data: { id: 7, name: 'Winter sale', color: '#0000ff' }, permissions: {} } }, 'PATCH')
        const form = await mountForm({ resource: tags, operation: 'update', record: { id: 7, name: 'Sale', color: '#0000ff', _version: 1 } })

        await input(form, 'Name').find('input').setValue('Winter sale')
        await submit(form)

        await vi.waitFor(() => expect(form.emitted('saved')).toBeDefined())
        expect(exposed(form).dirty).toBe(false)
    })

    it('offers the variants on a page, and saves with the one picked', async () => {
        const create = mock('/vector/r/tags', { status: 201, body: { data: { id: 9, name: 'Sale', color: '#ff0000' }, permissions: {} } }, 'POST')
        const prefs = mock('/vector/preferences', { body: { data: { 'form.saveVariant': 'another' } } }, 'PUT')
        const form = await mountForm({ resource: tags, operation: 'create', variants: true })
        await input(form, 'Name').find('input').setValue('Sale')
        await input(form, 'Color').find('input').setValue('#ff0000')

        await form.find('button[aria-label="More ways to save"]').trigger('click')
        await flushPromises()
        expect(menuItems().map(i => i.textContent?.trim())).toEqual(['Create', 'Create and continue editing', 'Create and add another'])

        menuItems()[2]!.click()
        await vi.waitFor(() => expect(form.emitted('saved')).toBeDefined())
        expect(form.emitted('saved')![0]![1]).toBe('another')
        expect(create.requests).toHaveLength(1)
        expect(prefs.requests[0]!.body).toEqual({ 'form.saveVariant': 'another' })
    })

    it('starts from the variant this user saved with last, where the form offers it', async () => {
        useVectorPreferences().preferences.value = { 'form.saveVariant': 'another' }
        const creating = await mountForm({ resource: tags, operation: 'create', variants: true })
        expect(creating.find('button[type="submit"]').text()).toBe('Create and add another')

        // editing offers no "add another": the default is back to the record
        const editing = await mountForm({ resource: tags, operation: 'update', record: { id: 7, name: 'Sale', color: '#0000ff' }, variants: true })
        expect(editing.find('button[type="submit"]').text()).toBe('Save')
        useVectorPreferences().preferences.value = { 'form.saveVariant': 'continue' }
        await flushPromises()
        expect(editing.find('button[type="submit"]').text()).toBe('Save and continue editing')
        useVectorPreferences().clear()
    })

    it('saves with Ctrl+S', async () => {
        const update = mock('/vector/r/tags/7', { body: { data: { id: 7, name: 'Keyboard', color: '#0000ff' }, permissions: {} } }, 'PATCH')
        const form = await mountForm({ resource: tags, operation: 'update', record: { id: 7, name: 'Sale', color: '#0000ff' }, variants: true })
        await input(form, 'Name').find('input').setValue('Keyboard')

        window.dispatchEvent(new KeyboardEvent('keydown', { key: 's', ctrlKey: true }))

        // the request is recorded before it is answered, and saved is emitted after: wait for the latter
        await vi.waitFor(() => expect(form.emitted('saved')).toBeDefined())
        expect(update.requests).toHaveLength(1)
        expect(form.emitted('saved')![0]![1]).toBe('close')
    })

    it('resets to a fresh form with the defaults', async () => {
        const withDefault = resource({ fields: [field({ name: 'name', nullable: false }), field({ name: 'color', type: 'color', hasDefault: true, default: '#1f5f8b' })] })
        const form = await mountForm({ resource: withDefault, operation: 'create', variants: true })
        await input(form, 'Name').find('input').setValue('Sale')
        await input(form, 'Color').find('input').setValue('#000000')

        exposed(form).reset()
        await flushPromises()

        expect(input(form, 'Name').find('input').element.value).toBe('')
        expect(input(form, 'Color').find('input').element.value).toBe('#1f5f8b')
        expect(exposed(form).dirty).toBe(false)
    })

    it('keeps the plain buttons in a dialog', async () => {
        const form = await mountForm({ resource: tags, operation: 'create' })

        expect(form.find('button[aria-label="More ways to save"]').exists()).toBe(false)
        expect(form.find('button[type="submit"]').text()).toBe('Create')
    })
})

describe('VxResourceForm: selects and JSON documents', () => {
    const products = resource({
        slug: 'products',
        label: 'Products',
        labelSingular: 'Product',
        fields: [
            field({ name: 'name', nullable: false }),
            field({ name: 'channels', type: 'select', multiple: true, nullable: true, options: [{ value: 'web', label: 'Web shop', color: null }, { value: 'retail', label: 'Retail', color: null }] }),
            field({ name: 'platform', type: 'select', autocomplete: true, nullable: true, options: [{ value: 'ios', label: 'iOS', color: null }, { value: 'api', label: 'API', color: null }] }),
            field({ name: 'metadata', type: 'json', nullable: true }),
        ],
    })
    const record = { id: 5, name: 'Mug', channels: ['web', 'retail'], platform: 'ios', metadata: { carrier: 'DHL' } }

    it('shows a multiple select as chips, a searchable one as an autocomplete, and a document as JSON text', async () => {
        const form = await mountForm({ resource: products, operation: 'update', record })

        expect(input(form, 'Channels').findAll('.v-chip').map(c => c.text())).toEqual(['Web shop', 'Retail'])
        expect(input(form, 'Platform').classes()).toContain('v-autocomplete')
        expect(input(form, 'Channels').classes()).toContain('v-select')
        expect(JSON.parse((await editorIn(input(form, 'Metadata'))).state.doc.toString())).toEqual({ carrier: 'DHL' })
    })

    it('sends the list and the parsed document, and flags text that is no JSON document', async () => {
        const create = mock('/vector/r/products', { status: 201, body: { data: { id: 6 }, permissions: {} } }, 'POST')
        const withDefaults = resource({
            ...products,
            fields: products.fields.map(f => f.name === 'channels' ? { ...f, hasDefault: true, default: ['retail'] } : f.name === 'platform' ? { ...f, hasDefault: true, default: 'api' } : f),
        })
        const form = await mountForm({ resource: withDefaults, operation: 'create' })

        await input(form, 'Name').find('input').setValue('Mug')
        const metadata = await editorIn(input(form, 'Metadata'))
        const type = (text: string) => metadata.dispatch({ changes: { from: 0, to: metadata.state.doc.length, insert: text } })
        type('not json')
        await vi.waitFor(() => expect(input(form, 'Metadata').text()).toContain('Enter a valid JSON object or array.'))
        type('{"carrier": "UPS", "parcels": [1]}')
        await flushPromises()
        expect(input(form, 'Metadata').text()).not.toContain('Enter a valid JSON object or array.')

        await submit(form)

        await vi.waitFor(() => expect(create.requests).toHaveLength(1))
        expect(create.requests[0]!.body).toEqual({ name: 'Mug', channels: ['retail'], platform: 'api', metadata: { carrier: 'UPS', parcels: [1] } })
    })
})

describe('VxResourceForm: date ranges', () => {
    const products = resource({
        slug: 'products',
        label: 'Products',
        labelSingular: 'Product',
        fields: [
            field({ name: 'name', nullable: false }),
            field({ name: 'promotion', type: 'dateRange', range: { kind: 'date', from: 'promotionStartsOn', to: 'promotionEndsOn' } }),
        ],
    })

    it('starts a new record\'s range as both ends empty, and sends it so when untouched', async () => {
        const create = mock('/vector/r/products', { status: 201, body: { data: { id: 6 }, permissions: {} } }, 'POST')
        const form = await mountForm({ resource: products, operation: 'create' })

        expect(form.find('[data-date-range="promotion"]').findAll('input').map(i => (i.element as HTMLInputElement).value)).toEqual(['', ''])
        await input(form, 'Name').find('input').setValue('Lamp')
        await submit(form)

        await vi.waitFor(() => expect(create.requests).toHaveLength(1))
        // the range's own empty value, never a bare null: the same object a cleared range sends
        expect(create.requests[0]!.body).toEqual({ name: 'Lamp', promotion: { from: null, to: null } })
    })
})

describe('VxResourceForm: flag groups and countries', () => {
    const profiles = resource({
        slug: 'customer-profiles',
        label: 'Customer profiles',
        labelSingular: 'Customer profile',
        fields: [
            field({ name: 'city', nullable: false }),
            field({ name: 'country', type: 'country', nullable: false, hasDefault: true, default: 'DE', options: [{ value: 'DE', label: 'Germany', color: null }, { value: 'NL', label: 'Netherlands', color: null }] }),
            field({ name: 'contact', type: 'booleanGroup', storage: 'columns', nullable: false, options: [{ value: 'newsletter', label: 'Newsletter', color: null }, { value: 'acceptsSms', label: 'Text message', color: null }] }),
        ],
    })

    it('edits a flag group as checkboxes and sends every flag', async () => {
        const create = mock('/vector/r/customer-profiles', { status: 201, body: { data: { id: 3 }, permissions: {} } }, 'POST')
        const form = await mountForm({ resource: profiles, operation: 'create' })
        const group = form.find('[data-flag-group="contact"]')

        expect(group.find('legend').text()).toBe('Contact')
        expect(group.findAll('.v-checkbox label').map(l => l.text())).toEqual(['Newsletter', 'Text message'])
        await input(form, 'City').find('input').setValue('Berlin')
        await group.findAll('input[type="checkbox"]')[1]!.setValue(true)

        await submit(form)

        await vi.waitFor(() => expect(create.requests).toHaveLength(1))
        expect(create.requests[0]!.body).toEqual({ city: 'Berlin', country: 'DE', contact: { newsletter: false, acceptsSms: true } })
    })

    it('creates a record with no box ticked, every flag sent as false', async () => {
        const create = mock('/vector/r/customer-profiles', { status: 201, body: { data: { id: 4 }, permissions: {} } }, 'POST')
        const form = await mountForm({ resource: profiles, operation: 'create' })

        await input(form, 'City').find('input').setValue('Oslo')
        await submit(form)

        await vi.waitFor(() => expect(create.requests).toHaveLength(1))
        expect(create.requests[0]!.body).toEqual({ city: 'Oslo', country: 'DE', contact: { newsletter: false, acceptsSms: false } })
    })

    it('starts a flag group from its default, every other flag off', async () => {
        const create = mock('/vector/r/customer-profiles', { status: 201, body: { data: { id: 5 }, permissions: {} } }, 'POST')
        const withDefault = resource({ ...profiles, fields: profiles.fields.map(f => f.name === 'contact' ? { ...f, hasDefault: true, default: { acceptsSms: true } } : f) })
        const form = await mountForm({ resource: withDefault, operation: 'create' })

        expect(form.find('[data-flag-group="contact"]').findAll('input[type="checkbox"]').map(c => (c.element as HTMLInputElement).checked)).toEqual([false, true])
        await input(form, 'City').find('input').setValue('Oslo')
        await submit(form)

        await vi.waitFor(() => expect(create.requests).toHaveLength(1))
        expect(create.requests[0]!.body).toMatchObject({ contact: { newsletter: false, acceptsSms: true } })
    })

    it('names the chosen country in the UI\'s language', async () => {
        const locale = useNuxtApp().$vectorI18n.global.locale
        locale.value = 'fr'

        try {
            const form = await mountForm({ resource: profiles, operation: 'create' })
            await vi.waitFor(() => expect(input(form, 'Country').text()).toContain('Allemagne'))
        } finally {
            locale.value = 'en'
        }
    })
})

describe('VxResourceForm: a copy of a record', () => {
    const products = resource({
        slug: 'products',
        label: 'Products',
        labelSingular: 'Product',
        fields: [
            field({ name: 'sku', label: 'SKU', nullable: false, unique: true }),
            field({ name: 'name', nullable: false }),
            field({ name: 'status', type: 'select', options: [{ value: 'draft', label: 'Draft', color: null }, { value: 'active', label: 'Active', color: null }] }),
            field({ name: 'category', type: 'belongsTo', relation: { kind: 'belongsTo', resource: 'categories', titleField: 'name' } }),
            field({ name: 'photo', type: 'image', props: { accept: { 'image/png': 'png' }, maxBytes: 1000 } }),
            field({ name: 'tags', type: 'manyToMany', relation: { kind: 'manyToMany', resource: 'tags', titleField: 'name' } }),
        ],
    })
    const source = { id: 5, sku: 'SKU-5', name: 'Mug', status: 'active', category: { id: 3, label: 'Kitchen' }, photo: 'vector/products/photo/abc.png', tags: { count: 2 } }

    // the relation inputs resolve their choices' labels
    beforeEach(() => {
        mock('/vector/r/products/fields/category/options', { body: { data: [{ id: 3, label: 'Kitchen' }] } })
        mock('/vector/r/products/fields/tags/options', { body: { data: [{ id: 1, label: 'Sale' }, { id: 4, label: 'New' }] } })
    })

    it('starts from the record, without its unique values, files or id', async () => {
        const tags = mock('/vector/r/products/5/tags', { body: { data: [{ id: 1 }, { id: 4 }], currentPage: 1, perPage: 100, total: 2, lastPage: 1 } })
        const form = await mountForm({ resource: products, operation: 'create', copyOf: source })
        await vi.waitFor(() => expect(tags.requests).toHaveLength(1))
        await flushPromises()

        expect(input(form, 'SKU').find('input').element.value).toBe('')
        expect(input(form, 'Name').find('input').element.value).toBe('Mug')
        expect((form.vm as unknown as { dirty: boolean }).dirty).toBe(false)
    })

    it('saves as a new record with the copied values and memberships', async () => {
        mock('/vector/r/products/5/tags', { body: { data: [{ id: 1 }, { id: 4 }], currentPage: 1, perPage: 100, total: 2, lastPage: 1 } })
        const create = mock('/vector/r/products', { status: 201, body: { data: { id: 6 }, permissions: {} } }, 'POST')
        const form = await mountForm({ resource: products, operation: 'create', copyOf: source })
        await flushPromises()
        await input(form, 'SKU').find('input').setValue('SKU-6')

        await submit(form)

        await vi.waitFor(() => expect(create.requests).toHaveLength(1))
        expect(create.requests[0]!.body).toEqual({ sku: 'SKU-6', name: 'Mug', status: 'active', category: 3, photo: null, tags: [1, 4] })
    })

    it('copies every membership of an uncounted target, page by page while another follows', async () => {
        const tags = mock('/vector/r/products/5/tags', (request) => {
            const page = Number(new URL(request.path, 'http://x').searchParams.get('page'))

            return { body: { data: page === 1 ? [{ id: 1 }] : [{ id: 4 }], currentPage: page, perPage: 1, total: null, lastPage: null, hasMore: page === 1 } }
        })
        const create = mock('/vector/r/products', { status: 201, body: { data: { id: 6 }, permissions: {} } }, 'POST')
        const form = await mountForm({ resource: products, operation: 'create', copyOf: source })
        await vi.waitFor(() => expect(tags.requests).toHaveLength(2))
        await flushPromises()
        await input(form, 'SKU').find('input').setValue('SKU-6')

        await submit(form)

        await vi.waitFor(() => expect(create.requests).toHaveLength(1))
        expect(create.requests[0]!.body).toMatchObject({ tags: [1, 4] })
    })
})

