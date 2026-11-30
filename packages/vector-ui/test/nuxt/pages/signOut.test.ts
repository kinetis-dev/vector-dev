import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { mountSuspended } from '@nuxt/test-utils/runtime'
import { flushPromises } from '@vue/test-utils'
import { h } from 'vue'
import VectorLayout from '#vector/app/layouts/vector.vue'
import { endpoint, standaloneApi } from '../endpoints'
import { schema } from '../fixtures'

// The shell around every page: signing out leaves nothing of the account
// behind for the next one on this tab, and the search hint names the
// shortcut as this keyboard does.

describe('the shell', () => {
    const cleanups: (() => void)[] = []

    beforeEach(() => {
        standaloneApi()
        useVectorAuthStore().adopt('jwt', 3600, { id: 1, name: 'Vector Admin' })
        cleanups.push(endpoint('/vector/schema', { body: schema([]) }).unregister)
        cleanups.push(endpoint('/vector/badges', { body: { data: {} } }).unregister)
        cleanups.push(endpoint('/vector/me', { body: { impersonator: 9 } }).unregister)
        cleanups.push(endpoint('/vector/notifications', { body: { data: [{ id: 5, kind: 'info', title: 'Export ready', body: null, link: null, readAt: null, createdAt: '2026-10-21T09:00:00Z' }], unread: 1 } }).unregister)
    })

    afterEach(() => {
        cleanups.splice(0).forEach(unregister => unregister())
        useVectorAuthStore().clear()
        useVectorSchema().clear()
        vi.restoreAllMocks()
    })

    it('forgets the inbox and the impersonator on signing out', async () => {
        vi.spyOn(useRouter(), 'push').mockResolvedValue(undefined)
        const wrapper = await mountSuspended(VectorLayout, { route: '/', slots: { default: () => h('p', 'Home') } })
        const inbox = useVectorNotificationsInbox()
        const impersonator = useState('vector.impersonator')
        await vi.waitFor(() => expect(inbox.unread.value).toBe(1))
        await vi.waitFor(() => expect(impersonator.value).toEqual({ id: 9, name: null }))

        await wrapper.findAll('button').find(b => b.text().includes('Vector Admin'))!.trigger('click')
        await vi.waitFor(() => expect(document.body.textContent).toContain('Sign out'))
        ;[...document.querySelectorAll<HTMLElement>('.v-list-item')].filter(el => el.textContent?.includes('Sign out')).at(-1)!.click()

        await vi.waitFor(() => expect(useVectorAuthStore().token).toBeNull())
        await flushPromises()
        expect(inbox.items.value).toEqual([])
        expect(inbox.unread.value).toBe(0)
        expect(impersonator.value).toBeNull()
        wrapper.unmount()
    })

    it('names the search shortcut Ctrl+K on platforms without a Command key, and ⌘K on those with one', async () => {
        for (const [platform, hint] of [['Win32', 'Ctrl+K'], ['MacIntel', '⌘K']]) {
            vi.spyOn(navigator, 'platform', 'get').mockReturnValue(platform!)
            const wrapper = await mountSuspended(VectorLayout, { route: '/', slots: { default: () => h('p', 'Home') } })
            await flushPromises()

            expect(wrapper.find('kbd').text()).toBe(hint)
            wrapper.unmount()
        }
    })
})
