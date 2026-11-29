import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { mountSuspended } from '@nuxt/test-utils/runtime'
import { flushPromises } from '@vue/test-utils'
import VxInputUpload from '#vector/app/components/Vx/Input/Upload.vue'
import { endpoint, standaloneApi } from '../endpoints'
import { field, resource, schema } from '../fixtures'

// A refused upload says why: the first violation of the server's 422,
// whatever else its `errors` holds. An image field with a crop opens the
// cropper for a png, jpeg or webp and uploads only what Apply draws.

const cleanups: (() => void)[] = []

beforeEach(() => {
    standaloneApi()
    useState('vector.schema').value = schema([resource()], { capabilities: { impersonation: false, queue: false, uploads: true } })
})
afterEach(() => {
    cleanups.splice(0).forEach(unregister => unregister())
    useState('vector.schema').value = null
})

describe('VxInputUpload', () => {
    it('names the first violation of a refused upload, ignoring an entry that is not one', async () => {
        cleanups.push(endpoint('/vector/r/tags/fields/logo/upload', { status: 422, body: { detail: 'The request data failed validation.', errors: [null, { message: 42 }, { path: ['file'], message: 'is not an image.' }] } }, 'POST').unregister)
        const wrapper = await mountSuspended(VxInputUpload, { props: { field: field({ name: 'logo', type: 'image' }), rules: [], errorMessages: [], resource: 'tags' } })

        wrapper.findComponent({ name: 'VFileInput' }).vm.$emit('update:modelValue', new File(['x'], 'logo.png', { type: 'image/png' }))
        await flushPromises()

        await vi.waitFor(() => expect(wrapper.text()).toContain('is not an image.'))
    })

    // update permission decides an upload per record, so editing one names it; a new record names none
    it('names the record being edited, and none on a new one', async () => {
        const upload = endpoint('/vector/r/tags/fields/logo/upload', { body: { key: 'vector/tags/logo/k.png', name: 'logo.png', size: 1, type: 'image/png' } }, 'POST')
        cleanups.push(upload.unregister)

        for (const record of [{ id: 7 }, { id: undefined }]) {
            const wrapper = await mountSuspended(VxInputUpload, { props: { field: field({ name: 'logo', type: 'image' }), rules: [], errorMessages: [], resource: 'tags', record } })
            wrapper.findComponent({ name: 'VFileInput' }).vm.$emit('update:modelValue', new File(['x'], 'logo.png', { type: 'image/png' }))
            await flushPromises()
        }

        await vi.waitFor(() => expect(upload.requests).toHaveLength(2))
        expect(upload.requests.map(r => r.body)).toEqual([{ file: 'logo.png', record: '7' }, { file: 'logo.png' }])
    })

    describe('with a crop', () => {
        const uploaded = { body: { key: 'vector/tags/logo/k.png', name: 'logo.png', size: 1, type: 'image/png' } }
        const cropField = (...aspectRatios: (number | null)[]) => field({ name: 'logo', type: 'image', props: { crop: { aspectRatios } } })
        const cropper = () => document.querySelector<HTMLElement>('.v-overlay__content [data-cropper]')
        const action = (name: string) => document.querySelector<HTMLButtonElement>(`.v-overlay__content [data-action="${name}"]`)
        const ratios = () => [...document.querySelectorAll<HTMLButtonElement>('.v-overlay__content [data-crop-ratios] [data-crop-ratio]')]
        let drawImage: ReturnType<typeof vi.fn>

        // happy-dom decodes no image and draws no canvas: an 800 x 600 image, and a canvas that records what it draws
        beforeEach(() => {
            vi.stubGlobal('Image', class {
                naturalWidth = 800
                naturalHeight = 600
                onload: (() => void) | null = null
                set src(_: string) { setTimeout(() => this.onload?.()) }
            })
            drawImage = vi.fn()
            vi.spyOn(HTMLCanvasElement.prototype, 'getContext').mockReturnValue({ drawImage } as never)
            vi.spyOn(HTMLCanvasElement.prototype, 'toBlob').mockImplementation((callback: BlobCallback, type?: string) => callback(new Blob(['cropped'], { type })))
        })

        async function pick(name: string, type: string, props: { field: ReturnType<typeof field> }, attachTo?: HTMLElement) {
            const wrapper = await mountSuspended(VxInputUpload, { props: { ...props, rules: [], errorMessages: [], resource: 'tags' }, attachTo })
            wrapper.findComponent({ name: 'VFileInput' }).vm.$emit('update:modelValue', new File(['x'], name, { type }))
            await flushPromises()

            return wrapper
        }

        it('opens the cropper for a png and uploads nothing until Apply, then the box drawn at full size', async () => {
            const upload = endpoint('/vector/r/tags/fields/logo/upload', uploaded, 'POST')
            cleanups.push(upload.unregister)

            const wrapper = await pick('logo.png', 'image/png', { field: cropField(1) })
            await vi.waitFor(() => expect(action('crop-apply')?.disabled).toBe(false))
            expect(upload.requests).toHaveLength(0)

            action('crop-apply')!.click()
            await vi.waitFor(() => expect(upload.requests).toHaveLength(1))
            // the largest centred square of an 800 x 600 image
            expect(drawImage).toHaveBeenCalledWith(expect.anything(), 100, 0, 600, 600, 0, 0, 600, 600)
            expect(HTMLCanvasElement.prototype.toBlob).toHaveBeenCalledWith(expect.any(Function), 'image/png', 0.92)
            expect(upload.requests[0]!.body).toEqual({ file: 'logo.png' })
            await vi.waitFor(() => expect(wrapper.emitted('update:modelValue')).toEqual([['vector/tags/logo/k.png']]))
            await vi.waitFor(() => expect(cropper()).toBeNull())
            wrapper.unmount()
        })

        it('shows no ratio row when the field offers one ratio', async () => {
            const wrapper = await pick('logo.png', 'image/png', { field: cropField(16 / 9) })
            await vi.waitFor(() => expect(action('crop-apply')?.disabled).toBe(false))
            expect(document.querySelector('.v-overlay__content [data-crop-ratios]')).toBeNull()
            action('crop-cancel')!.click()
            await vi.waitFor(() => expect(cropper()).toBeNull())
            wrapper.unmount()
        })

        it('offers several ratios in order, the first chosen, and starts the box over on another', async () => {
            const upload = endpoint('/vector/r/tags/fields/logo/upload', uploaded, 'POST')
            cleanups.push(upload.unregister)

            const wrapper = await pick('logo.png', 'image/png', { field: cropField(1, 4 / 3, null) })
            await vi.waitFor(() => expect(action('crop-apply')?.disabled).toBe(false))
            expect(document.querySelector('.v-overlay__content [data-crop-ratios]')?.getAttribute('aria-label')).toBe('Aspect ratio')
            expect(ratios().map(button => button.textContent?.trim())).toEqual(['1:1', '4:3', 'Free'])
            expect(ratios().map(button => button.getAttribute('aria-pressed'))).toEqual(['true', 'false', 'false'])

            // moved off centre, then free (the whole image) and back to square: centred again
            document.querySelector<HTMLElement>('.v-overlay__content [data-crop-box]')!.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowRight', bubbles: true }))
            ratios()[2]!.click()
            await vi.waitFor(() => expect(ratios()[2]!.getAttribute('aria-pressed')).toBe('true'))
            ratios()[0]!.click()
            await vi.waitFor(() => expect(ratios()[0]!.getAttribute('aria-pressed')).toBe('true'))

            action('crop-apply')!.click()
            await vi.waitFor(() => expect(upload.requests).toHaveLength(1))
            expect(drawImage).toHaveBeenCalledWith(expect.anything(), 100, 0, 600, 600, 0, 0, 600, 600)
            await vi.waitFor(() => expect(cropper()).toBeNull())
            wrapper.unmount()
        })

        it('draws the box of the ratio chosen last', async () => {
            const upload = endpoint('/vector/r/tags/fields/logo/upload', uploaded, 'POST')
            cleanups.push(upload.unregister)

            const wrapper = await pick('logo.png', 'image/png', { field: cropField(1, null) })
            await vi.waitFor(() => expect(action('crop-apply')?.disabled).toBe(false))
            ratios()[1]!.click()
            await vi.waitFor(() => expect(ratios()[1]!.getAttribute('aria-pressed')).toBe('true'))

            action('crop-apply')!.click()
            await vi.waitFor(() => expect(upload.requests).toHaveLength(1))
            // free: the whole 800 x 600 image
            expect(drawImage).toHaveBeenCalledWith(expect.anything(), 0, 0, 800, 600, 0, 0, 800, 600)
            await vi.waitFor(() => expect(cropper()).toBeNull())
            wrapper.unmount()
        })

        // the recorded canvas encodes 7 bytes, more than the 1 byte picked
        it('keeps the cropper open and says so when the cropped file is over the size limit', async () => {
            const upload = endpoint('/vector/r/tags/fields/logo/upload', uploaded, 'POST')
            cleanups.push(upload.unregister)

            const wrapper = await pick('logo.png', 'image/png', { field: field({ name: 'logo', type: 'image', props: { maxBytes: 5, crop: { aspectRatios: [1] } } }) })
            await vi.waitFor(() => expect(action('crop-apply')?.disabled).toBe(false))
            action('crop-apply')!.click()

            await vi.waitFor(() => expect(document.querySelector('.v-overlay__content [data-crop-error]')?.textContent).toContain('The cropped image is larger than'))
            expect(cropper()).not.toBeNull()
            expect(upload.requests).toHaveLength(0)
            expect(wrapper.text()).not.toContain('The file is larger than')

            // a second refusal shows the message as a new alert
            const first = document.querySelector('.v-overlay__content [data-crop-error]')
            action('crop-apply')!.click()
            await vi.waitFor(() => {
                const again = document.querySelector('.v-overlay__content [data-crop-error]')
                expect(again).not.toBeNull()
                expect(again).not.toBe(first)
            })
            expect(upload.requests).toHaveLength(0)

            action('crop-cancel')!.click()
            await vi.waitFor(() => expect(cropper()).toBeNull())
            expect(wrapper.emitted('update:modelValue')).toBeUndefined()
            wrapper.unmount()
        })

        it('uploads nothing and keeps the value on Cancel, and clears the picker', async () => {
            const upload = endpoint('/vector/r/tags/fields/logo/upload', uploaded, 'POST')
            cleanups.push(upload.unregister)

            const wrapper = await pick('logo.jpg', 'image/jpeg', { field: cropField(null) })
            await vi.waitFor(() => expect(action('crop-cancel')).not.toBeNull())
            action('crop-cancel')!.click()
            await flushPromises()

            await vi.waitFor(() => expect(cropper()).toBeNull())
            expect(upload.requests).toHaveLength(0)
            expect(drawImage).not.toHaveBeenCalled()
            expect(wrapper.emitted('update:modelValue')).toBeUndefined()
            expect(wrapper.findComponent({ name: 'VFileInput' }).props('modelValue')).toBeNull()
            wrapper.unmount()
        })

        it('cancels on Escape, names itself by its title, and gives focus back to the picker', async () => {
            const upload = endpoint('/vector/r/tags/fields/logo/upload', uploaded, 'POST')
            cleanups.push(upload.unregister)

            // attached, so the picker can take focus
            const wrapper = await pick('logo.png', 'image/png', { field: cropField(1) }, document.body)
            await vi.waitFor(() => expect(action('crop-apply')?.disabled).toBe(false))
            const dialog = document.querySelector<HTMLElement>('.v-overlay[role="dialog"]')!
            expect(document.getElementById(dialog.getAttribute('aria-labelledby')!)?.textContent).toContain('Crop')

            const box = document.querySelector<HTMLElement>('.v-overlay__content [data-crop-box]')!
            box.focus()
            box.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }))

            await vi.waitFor(() => expect(cropper()).toBeNull())
            expect(upload.requests).toHaveLength(0)
            expect(wrapper.emitted('update:modelValue')).toBeUndefined()
            await vi.waitFor(() => expect(document.activeElement).toBe(wrapper.find('input[type="file"]').element))
            wrapper.unmount()
        })

        it('uploads a gif as picked, without the cropper', async () => {
            const upload = endpoint('/vector/r/tags/fields/logo/upload', uploaded, 'POST')
            cleanups.push(upload.unregister)

            const wrapper = await pick('logo.gif', 'image/gif', { field: cropField(1) })
            await vi.waitFor(() => expect(upload.requests).toHaveLength(1))
            expect(cropper()).toBeNull()
            expect(drawImage).not.toHaveBeenCalled()
            wrapper.unmount()
        })

        it('uploads a png as picked when the field has no crop', async () => {
            const upload = endpoint('/vector/r/tags/fields/logo/upload', uploaded, 'POST')
            cleanups.push(upload.unregister)

            const wrapper = await pick('logo.png', 'image/png', { field: field({ name: 'logo', type: 'image' }) })
            await vi.waitFor(() => expect(upload.requests).toHaveLength(1))
            expect(cropper()).toBeNull()
            expect(drawImage).not.toHaveBeenCalled()
            wrapper.unmount()
        })
    })
})
