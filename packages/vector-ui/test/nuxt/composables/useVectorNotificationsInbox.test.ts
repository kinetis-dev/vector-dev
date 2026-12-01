import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { endpoint, standaloneApi } from '../endpoints'

// The inbox shows the answer to the latest refresh, and forgets
// everything, an answer still on its way included, when it is cleared.

const note = (id: number) => ({ id, kind: 'info', title: `Note ${id}`, body: null, link: null, readAt: null, createdAt: '2026-10-21T09:00:00Z' })

describe('useVectorNotificationsInbox', () => {
    let cleanup = () => {}

    beforeEach(() => {
        standaloneApi()
        useVectorNotificationsInbox().clear()
    })
    afterEach(() => cleanup())

    /** An inbox endpoint whose first answer waits for `release()`; later ones answer at once. */
    function slowFirst() {
        let release!: () => void
        const gate = new Promise<void>((resolve) => { release = resolve })
        let calls = 0
        const inbox = endpoint('/vector/notifications', async () => {
            if (calls++ === 0) {
                await gate

                return { body: { data: [note(1)], unread: 1 } }
            }

            return { body: { data: [note(2), note(3)], unread: 2 } }
        })
        cleanup = inbox.unregister

        return { inbox, release }
    }

    it('keeps the newer answer when an older refresh answers after it', async () => {
        const { inbox, release } = slowFirst()
        const { items, unread, refresh } = useVectorNotificationsInbox()

        const older = refresh()
        await vi.waitFor(() => expect(inbox.requests).toHaveLength(1))
        await refresh()
        expect(unread.value).toBe(2)

        release()
        await older
        expect(items.value.map(n => n.id)).toEqual([2, 3])
        expect(unread.value).toBe(2)
    })

    it('forgets the inbox, and an answer still on its way, when cleared', async () => {
        const { inbox, release } = slowFirst()
        const { items, unread, refresh, clear } = useVectorNotificationsInbox()

        const pending = refresh()
        await vi.waitFor(() => expect(inbox.requests).toHaveLength(1))
        clear()
        release()
        await pending

        expect(items.value).toEqual([])
        expect(unread.value).toBe(0)
    })
})
