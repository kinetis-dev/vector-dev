import { API, expect, test, unique } from '../support/fixtures'
import type { Page } from '@playwright/test'

// What the demo does with a state-changing request it should not run
// twice, or at all: a create whose answer never reached the browser is
// sent again with its Idempotency-Key and answered from the first run
// (VECTOR_IDEMPOTENCY=true, backend/.env.example), and a page on another
// site cannot make the browser post to the API (CrossOriginProtection).

const form = (page: Page) => page.getByRole('main').locator('form')

test.describe('request safety', () => {
    test('a create sent again after its answer was lost creates one record', async ({ admin: page, api, cleanup }) => {
        const name = unique('E2E tag')
        cleanup.byName('tags', name)
        const keys: string[] = []
        let dropped = false

        // the first create reaches the API and runs; its answer is lost on the way back
        await page.route(`${API}/vector/r/tags`, async (route) => {
            if (route.request().method() !== 'POST') return route.fallback()
            keys.push(route.request().headers()['idempotency-key'] ?? '')

            if (!dropped) {
                dropped = true
                await route.fetch()
                return route.abort('connectionreset')
            }

            return route.fallback()
        })

        await page.goto('r/tags/create')
        await form(page).getByLabel('Name').fill(name)
        await form(page).getByLabel('Color').fill('#1f5f8b')
        await form(page).getByRole('button', { name: 'Create', exact: true }).click()
        await expect(form(page).locator('.v-alert')).toBeVisible()

        // sent again as it stands: the API answers what the first run did
        await form(page).getByRole('button', { name: 'Create', exact: true }).click()
        await expect(page.getByText('Tag saved.')).toBeVisible()
        await expect(page.getByRole('heading', { name, level: 1 })).toBeVisible()

        expect(keys).toHaveLength(2)
        expect(keys[0]).toMatch(/^"[0-9a-f-]{36}"$/)
        expect(keys[1]).toBe(keys[0])
        expect(await api.search('tags', name)).toHaveLength(1)
    })

    test('a page on another site cannot post to the API', async ({ admin: page, api }) => {
        const name = unique('E2E tag')

        // a page of another origin that submits a form to the API as soon as it loads;
        // the hostile page is the fixture on purpose, built only from the test's own values
        await page.route('http://elsewhere.test/', route => route.fulfill({
            contentType: 'text/html',
            body: `<form method="post" action="${API}/vector/r/tags"><input name="name" value="${name}"><input name="color" value="#000000"></form><script>document.forms[0].submit()</script>`, // nosemgrep: javascript.lang.security.audit.unknown-value-with-script-tag.unknown-value-with-script-tag
        }))
        const answer = page.waitForResponse(response => response.url() === `${API}/vector/r/tags` && response.request().method() === 'POST')

        await page.goto('http://elsewhere.test/')
        const refused = await answer

        expect(refused.status()).toBe(403)
        expect(await refused.json()).toEqual({ error: 'Cross-origin request rejected.' })
        expect(await api.search('tags', name)).toHaveLength(0)
    })
})
