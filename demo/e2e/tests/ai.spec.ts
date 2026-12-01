import { watchCsp } from '../support/csp'
import { expect, test } from '../support/fixtures'

// kinetis/vector-ai installed and unconfigured (backend/.env with
// VECTOR_AI_PROVIDERS emptied; the demo ships with its `fake` provider):
// the `AI assistant` settings group is there with its provider-key
// panel, which says no provider is configured, and no other AI UI shows.
// In both projects: the demo frontend extends @kinetis/vector-ui, and
// the hosted admin is the bundle `vector:install-ui` installs, under the
// shell's strict CSP without a violation.
test.describe('AI, unconfigured', () => {
    // a stack configured with a provider, the demo as it ships included (ai-filters.spec.ts), is not this case
    test.beforeEach(async ({ api }) => {
        test.skip((await api.aiCapabilities())?.filters === true, 'an AI provider is configured')
    })

    test('the AI settings group is there, with its provider-key panel', async ({ admin: page }) => {
        const csp = await watchCsp(page)
        await page.goto('settings')

        const tab = page.getByRole('tab', { name: 'AI assistant' })
        await expect(tab).toBeVisible()
        await tab.click()

        await expect(page.getByLabel('Plain-language filters')).toBeVisible()
        const panel = page.locator('[data-settings-addon="ai"] [data-ai-credentials]')
        await expect(panel).toBeVisible()
        await expect(panel.getByRole('heading', { name: 'Provider keys' })).toBeVisible()
        await expect(panel.locator('[data-ai-no-provider]')).toHaveText('No AI provider is configured. The operator lists them in VECTOR_AI_PROVIDERS.')
        // no key is ever shown, and none can be entered without a provider
        await expect(panel.locator('input')).toHaveCount(0)
        expect(await csp()).toEqual([])
    })

    test('no other AI UI shows', async ({ admin: page }) => {
        const csp = await watchCsp(page)
        const schema = page.waitForResponse(response => response.url().endsWith('/vector/schema') && response.request().method() === 'GET')
        await page.goto('r/products')
        const capabilities = (await (await schema).json() as { capabilities: { ai?: unknown } }).capabilities

        expect(capabilities.ai).toEqual({ filters: false, assistant: false, assistantWrites: false, writing: false, excluded: {}, excludedFields: {}, noWriting: {} })
        await expect(page.getByRole('heading', { name: 'Products', level: 1 })).toBeVisible()
        // no shell action, list-toolbar item or palette command is registered
        await expect(page.locator('[data-shell-action]')).toHaveCount(0)
        await expect(page.locator('[data-list-toolbar-item]')).toHaveCount(0)
        await expect(page.locator('[data-input-addon]')).toHaveCount(0)
        expect(await csp()).toEqual([])
    })
})
