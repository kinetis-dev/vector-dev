import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { mountSuspended } from '@nuxt/test-utils/runtime'
import { flushPromises, type VueWrapper } from '@vue/test-utils'
import VxCommandPalette from '#vector/app/components/Vx/CommandPalette.vue'
import VxListViewMenu from '#vector/app/components/Vx/List/ViewMenu.vue'
import JobsPage from '#vector/app/pages/jobs/index.vue'
import { endpoint, standaloneApi } from '../endpoints'
import { resource } from '../fixtures'

// A request a click or a keystroke started that fails is told to the
// user as a notification, and nothing rejects unhandled.

const cleanups: (() => void)[] = []
const mounted: VueWrapper[] = []
const mock = (...args: Parameters<typeof endpoint>) => {
    const registered = endpoint(...args)
    cleanups.push(registered.unregister)
    return registered
}

const unhandled: unknown[] = []
const onBrowser = (event: PromiseRejectionEvent) => unhandled.push(event.reason)
const onNode = (reason: unknown) => unhandled.push(reason)
const toasts = () => useVectorNotifications().queue.value.map(toast => toast.text)

beforeEach(() => {
    standaloneApi()
    useVectorAuthStore().adopt('token-123', 3600, { id: 1, name: 'Vector Admin' })
    useVectorNotifications().queue.value = []
    unhandled.splice(0)
    window.addEventListener('unhandledrejection', onBrowser)
    process.on('unhandledRejection', onNode)
})
afterEach(() => {
    window.removeEventListener('unhandledrejection', onBrowser)
    process.off('unhandledRejection', onNode)
    cleanups.splice(0).forEach(unregister => unregister())
    mounted.splice(0).forEach(wrapper => wrapper.unmount())
    document.querySelectorAll('.v-overlay-container').forEach(container => container.replaceChildren())
    useVectorAuthStore().clear()
})

describe('failures a user started', () => {
    it('reports a failed search in the command palette', async () => {
        mock('/vector/search', { status: 500, body: { error: 'Search down.' } })
        const wrapper = await mountSuspended(VxCommandPalette)
        mounted.push(wrapper)
        ;(wrapper.vm as unknown as { open: boolean }).open = true
        await vi.waitFor(() => expect(document.querySelector('input[aria-label="Search"]')).not.toBeNull())

        const input = document.querySelector<HTMLInputElement>('input[aria-label="Search"]')!
        input.value = 'lamp'
        input.dispatchEvent(new Event('input'))

        await vi.waitFor(() => expect(toasts()).toContain('Search down.'))
        expect(unhandled).toEqual([])
    })

    it('reports a saved view that could not be deleted', async () => {
        const view = { id: 3, resource: 'tags', ownerId: '1', name: 'Mine', shared: false, isDefault: false, resourceDefault: false, mine: true, state: {} }
        mock('/vector/views/tags', { body: { data: [view] } })
        mock('/vector/views/tags/3', { status: 500, body: { error: 'Views down.' } }, 'DELETE')
        const wrapper = await mountSuspended(VxListViewMenu, { props: { resource: resource(), current: {}, activeId: null } })
        mounted.push(wrapper)
        await flushPromises()

        await wrapper.find('button').trigger('click')
        await vi.waitFor(() => expect(document.querySelector('button[aria-label="Delete view"]')).not.toBeNull())
        document.querySelector<HTMLElement>('button[aria-label="Delete view"]')!.click()
        await vi.waitFor(() => expect(useConfirm().pending.value).not.toBeNull())
        useConfirm().pending.value!.resolve('')

        await vi.waitFor(() => expect(toasts()).toContain('Views down.'))
        expect(unhandled).toEqual([])
    })

    it('reports a job file that could not be downloaded', async () => {
        const job = {
            id: 7, kind: 'export', resource: 'tags', name: 'Tags', actorId: '1', impersonatorId: null, status: 'done', total: 2, processed: 2,
            result: null, failure: null, hasFile: true, fileName: 'tags.csv', createdAt: '2026-10-21T08:00:00Z', updatedAt: '2026-10-21T08:00:00Z', finishedAt: '2026-10-21T08:01:00Z',
        }
        mock('/vector/jobs', { body: { data: [job] } })
        mock('/vector/jobs/7/download', { status: 500, body: { error: 'File gone.' } })
        const wrapper = await mountSuspended(JobsPage)
        mounted.push(wrapper)
        await vi.waitFor(() => expect(wrapper.find('button[aria-label="Download"]').exists()).toBe(true))

        await wrapper.get('button[aria-label="Download"]').trigger('click')

        await vi.waitFor(() => expect(toasts()).toEqual(['File gone.']))
        expect(unhandled).toEqual([])
    })
})
