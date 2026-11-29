import { mkdirSync } from 'node:fs'
import { fileURLToPath } from 'node:url'
import { API, Api, expect, FAKE_AI, FAKE_AI_NEEDED, test } from '../support/fixtures'
import { DELIVERY_NOTE, AUDIT_PRODUCT, prepareScreenshotData, PROMOTED_PRODUCT, SHIPPED_ORDER } from '../support/screenshot-data'
import type { Locator, Page } from '@playwright/test'

// The documentation's screenshots, not a test: docs/_static/screenshots/
// <name>-light.png and <name>-dark.png, one pair per screen, and one pair
// per field type under fields/ for the field reference. Skipped unless
// VECTOR_SCREENSHOTS=1, so the normal run neither captures nor slows down:
//
//   docker compose run --rm -e VECTOR_SCREENSHOTS=1 -e VECTOR_E2E_FAKE_AI=1 e2e test tests/screenshots.standalone.spec.ts
//
// Each pair is one prepared state captured twice: the admin's theme is
// Vuetify's "system" theme (while the Branding settings leave it at
// System), so switching the emulated prefers-color-scheme repaints the
// same page, dialog and selection in place. The `admin` fixture clears the
// suite account's preferences and resets the Languages settings, so every
// page is in English.
//
// What `demo:seed --fresh` does not make (a product's audit, saved
// views, finished jobs and their notifications) is made first, through the
// admin API (support/screenshot-data.ts), and only what is missing: a
// second run adds nothing. The capture itself then only reads: no form or
// dialog is submitted, and every request from the page that is not a read
// is aborted and fails the capture (writes()), but the AI features' own
// requests, which write no record.
//
// The AI captures need the demo's scripted `fake` provider
// (VECTOR_AI_PROVIDERS=demo, VECTOR_AI_DEMO_TYPE=fake), declared to the
// run with VECTOR_E2E_FAKE_AI=1, and ask it what App\Vector\Ai\DemoAiReplies
// scripts, so each run shows the same answers.

const OUT = fileURLToPath(new URL('../../../docs/_static/screenshots/', import.meta.url))

test.skip(process.env.VECTOR_SCREENSHOTS !== '1', 'captures the docs screenshots; run with VECTOR_SCREENSHOTS=1')

test.use({
    viewport: { width: 1440, height: 900 },
    deviceScaleFactor: 1,
    colorScheme: 'light',
    locale: 'en-US',
    timezoneId: 'UTC',
})

test.beforeAll(() => mkdirSync(OUT, { recursive: true }))

// the data the screens show, before any page opens; not through a page, so writes() does not see it
test.beforeAll(async ({ playwright }) => {
    const request = await playwright.request.newContext()
    await prepareScreenshotData(await Api.as(request))
    await request.dispose()
})

/**
 * The AI features' requests: the assistant's turn, a plain-language
 * filter and writing help. Each answers from the model and writes no
 * record (a proposal is stored pending; deciding it is a request to
 * /vector/ai/approvals/…, which is not one of these).
 */
const AI_ASKS = new RegExp(`^${API}/vector/ai/(assistant|filters/[a-z0-9_-]+|writing/[a-z0-9_-]+/[A-Za-z0-9_]+)$`)

/** Aborts every request from the page that could change the API's data, and lists them. */
async function writes(page: Page): Promise<string[]> {
    const attempted: string[] = []
    await page.route(`${API}/**`, async (route) => {
        const request = route.request()
        if (['GET', 'HEAD', 'OPTIONS'].includes(request.method())) return route.continue()
        if (request.method() === 'POST' && AI_ASKS.test(request.url())) return route.continue()
        attempted.push(`${request.method()} ${request.url()}`)
        return route.abort()
    })
    return attempted
}

/** No request in flight, no progress bar or skeleton, the web fonts in: the page is done drawing. */
async function settle(page: Page) {
    await page.waitForLoadState('networkidle')
    await expect(page.locator('.v-progress-linear--indeterminate, .v-skeleton-loader, .v-progress-circular--indeterminate')).toHaveCount(0)
    await page.evaluate(() => document.fonts.ready)
}

/** The element's box once it stops moving: a dialog or menu grows into place as it opens. */
async function stableBox(element: Locator) {
    let last = await element.boundingBox()
    for (let i = 0; i < 50; i++) {
        await new Promise(resolve => setTimeout(resolve, 100))
        const box = await element.boundingBox()
        if (box && last && ['x', 'y', 'width', 'height'].every(k => box[k as keyof typeof box] === last![k as keyof typeof box])) return box
        last = box
    }
    throw new Error('the element kept moving')
}

interface Margin { top: number, right: number, bottom: number, left: number }

/** The Nuxt dev server's own overlays (DevTools, the component inspector): not part of the admin. */
const HIDDEN = '#nuxt-devtools-container, nuxt-devtools-inspect-panel, #vue-tracer-overlay { display: none !important; }'

/**
 * Captures the page as it is, light then dark: the whole viewport, or one
 * element (with `margin` px of what surrounds it, on every side or on each
 * one). Leaves it light.
 */
async function pair(page: Page, name: string, element?: Locator, margin: number | Margin = 0) {
    const around = typeof margin === 'number' ? { top: margin, right: margin, bottom: margin, left: margin } : margin
    const application = page.locator('.v-application')
    await expect(page.locator('html')).toHaveAttribute('lang', 'en')
    // no hover state on whatever was clicked last
    await page.mouse.move(0, 0)
    for (const scheme of ['light', 'dark'] as const) {
        await page.emulateMedia({ colorScheme: scheme })
        await expect(application).toHaveClass(new RegExp(`\\bv-theme--${scheme}\\b`))
        await settle(page)
        const path = `${OUT}${name}-${scheme}.png`
        if (!element) {
            await page.screenshot({ path, animations: 'disabled', caret: 'hide', style: HIDDEN })
            continue
        }
        const box = await stableBox(element)
        const viewport = page.viewportSize()!
        const x = Math.max(0, Math.floor(box.x - around.left))
        const y = Math.max(0, Math.floor(box.y - around.top))
        const clip = {
            x, y,
            width: Math.min(viewport.width, Math.ceil(box.x + box.width + around.right)) - x,
            height: Math.min(viewport.height, Math.ceil(box.y + box.height + around.bottom)) - y,
        }
        await page.screenshot({ path, clip, animations: 'disabled', caret: 'hide', style: HIDDEN })
    }
    await page.emulateMedia({ colorScheme: 'light' })
}

const main = (page: Page) => page.getByRole('main')
const rows = (page: Page) => page.locator('.v-data-table tbody tr').filter({ hasText: /SKU-\d{5}/ })
const form = (page: Page) => main(page).locator('form')

/** Opens the products list on its first page. */
async function products(page: Page) {
    await page.goto('r/products')
    await expect(rows(page)).toHaveCount(25)
}

/** A Vuetify select inside `scope`, by its label: opened, and `option` picked. */
async function choose(page: Page, scope: Locator, label: string, option: string) {
    await scope.locator('.v-select').filter({ has: page.getByRole('combobox', { name: label }) }).locator('.v-field').click()
    await page.getByRole('option', { name: option, exact: true }).click()
}

/** Adds one filter through the filter bar: a field, a condition and, unless it takes none, a value. */
async function addFilter(page: Page, field: string, condition: string, value: (card: Locator) => Promise<void>) {
    await settle(page)
    await main(page).getByRole('button', { name: 'Add filter' }).click()
    const card = page.locator('.v-overlay--active .v-card').filter({ has: page.getByRole('combobox', { name: 'Field' }) })
    await choose(page, card, 'Field', field)
    await choose(page, card, 'Condition', condition)
    await value(card)
    await card.getByRole('button', { name: 'Apply' }).click()
    await expect(card).toBeHidden()
}

/**
 * Filters the products to those with fewer than 20 in stock. One filter:
 * Add filter does not open a second time from the same button (its menu's
 * activator toggles it shut again), so a second one is not added here.
 */
async function lowStock(page: Page) {
    await addFilter(page, 'Stock', '<', card => card.getByLabel('Value').fill('20'))
    await expect(main(page).locator('.v-chip').filter({ hasText: 'Stock' })).toBeVisible()
    await settle(page)
}

test.describe('docs screenshots', () => {
    let attempted: string[] = []

    test.beforeEach(async ({ page }) => {
        // the browser's remembered language, read before the descriptor answers (the sign-in page): English
        await page.addInitScript(() => localStorage.setItem('vector.locale', 'en'))
        attempted = await writes(page)
    })

    test.afterEach(() => {
        expect(attempted, 'the capture sent a request that could change the demo data').toEqual([])
    })

    test('sign-in', async ({ page }) => {
        await page.goto('login')
        const card = main(page).locator('.v-card').first()
        await expect(card.getByRole('button', { name: 'Sign in' })).toBeVisible()
        await pair(page, 'sign-in', card, 48)
    })

    test('dashboard', async ({ admin: page }) => {
        await page.goto('')
        await expect(main(page).getByRole('heading', { name: 'Overview', level: 1 })).toBeVisible()
        await pair(page, 'dashboard')
    })

    test('command palette', async ({ admin: page }) => {
        await page.goto('')
        await expect(main(page).getByRole('heading', { name: 'Overview', level: 1 })).toBeVisible()
        await page.keyboard.press('Control+K')
        const dialog = page.getByRole('dialog')
        await dialog.getByRole('textbox', { name: 'Search' }).fill('lighting')
        await expect(dialog.getByText('Records', { exact: true })).toBeVisible()
        await pair(page, 'command-palette')
        await page.keyboard.press('Escape')
    })

    test('products list', async ({ admin: page }) => {
        await products(page)
        await pair(page, 'products-list')
    })

    test('products list, filtered', async ({ admin: page }) => {
        await products(page)
        await lowStock(page)
        await pair(page, 'products-filters')
    })

    test('products list, a selection and its bulk actions', async ({ admin: page }) => {
        await products(page)
        for (const row of [0, 1, 3]) await rows(page).nth(row).getByRole('checkbox').check()
        await expect(main(page).getByText('3 selected')).toBeVisible()
        await pair(page, 'products-bulk')
    })

    test('products list, a saved view', async ({ admin: page }) => {
        await products(page)
        const views = main(page).getByRole('button', { name: 'Views' })
        await views.click()
        const menu = page.locator('.v-overlay--active').filter({ hasText: 'All records' })
        await menu.locator('.v-list-item').filter({ hasText: 'Low stock' }).locator('.v-list-item-title').click()
        // applied: the button names the view, its filters are chips, the list reloaded through them
        const applied = main(page).getByRole('button', { name: 'Low stock' })
        await expect(applied).toBeVisible()
        await expect(main(page).locator('.v-chip').filter({ hasText: 'Stock' })).toBeVisible()
        await settle(page)
        // and the menu open again, the view picked in it
        await applied.click()
        await expect(menu.locator('.v-list-item--active').filter({ hasText: 'Low stock' })).toBeVisible()
        await pair(page, 'products-saved-view')
        await page.keyboard.press('Escape')
    })

    test('product record', async ({ admin: page }) => {
        await page.goto('r/products/1')
        await expect(main(page).getByText('SKU-00001')).toBeVisible()
        await expect(page.locator('.vx-richtext-view')).toBeVisible()
        await pair(page, 'product-record')
    })

    test('product audit', async ({ admin: page }) => {
        await page.goto(`r/products/${AUDIT_PRODUCT}`)
        const audit = main(page).locator('.v-card').filter({ has: page.locator('.v-card-title', { hasText: /^Audit$/ }) })
        await expect(audit.locator('.v-timeline-item')).toHaveCount(3)
        await audit.scrollIntoViewIfNeeded()
        await pair(page, 'product-audit', audit, 16)
    })

    test('audit page', async ({ admin: page }) => {
        await page.goto('audit')
        const table = main(page).locator('[data-audit-layout="table"]')
        await expect(table.locator('[data-audit-entry]').first()).toBeVisible()
        // the newest update opened in place, to show what it changed
        await table.locator('tr[data-audit-entry]').filter({ has: page.locator('[data-audit-event]', { hasText: /^update$/ }) }).first().locator('[data-audit-toggle]').click()
        await expect(table.locator('[data-audit-detail]')).toHaveCount(1)
        await pair(page, 'audit-page')
    })

    test('product form', async ({ admin: page }) => {
        await page.goto('r/products/1/edit')
        await expect(form(page).getByLabel('Name')).not.toHaveValue('')
        await pair(page, 'product-form')
    })

    test('product form, invalid', async ({ admin: page }) => {
        await page.goto('r/products/create')
        await expect(form(page).getByLabel('Name')).toBeVisible()
        // submitted empty: the form refuses it and marks what it needs; nothing reaches the API (writes())
        await form(page).locator('button[type=submit]').first().click()
        await expect(form(page).locator('.v-input--error').first()).toBeVisible()
        await pair(page, 'product-form-errors')
    })

    test('action confirmation', async ({ admin: page }) => {
        await page.goto('r/products/1')
        await expect(main(page).getByText('SKU-00001')).toBeVisible()
        await main(page).getByRole('button', { name: 'Actions' }).click()
        await page.getByRole('menuitem', { name: 'Archive' }).or(page.getByRole('listitem').filter({ hasText: 'Archive' })).first().click()
        const dialog = page.getByRole('dialog').filter({ has: page.getByRole('button', { name: 'Cancel' }) })
        await expect(dialog.getByRole('button', { name: 'Archive' })).toBeVisible()
        await pair(page, 'action-confirm', dialog.locator('.v-card').first(), 64)
        // cancelled: the action does not run
        await dialog.getByRole('button', { name: 'Cancel' }).click()
        await expect(dialog).toBeHidden()
    })

    test('notifications', async ({ admin: page }) => {
        await page.goto('')
        await expect(main(page).getByRole('heading', { name: 'Overview', level: 1 })).toBeVisible()
        // opening the inbox reads it; marking read is a click on an entry, or Mark all read, neither done here
        await page.getByRole('banner').getByRole('button', { name: 'Notifications' }).click()
        const inbox = page.locator('.v-overlay__content').filter({ hasText: 'Mark all read' })
        await expect(inbox.locator('.v-list-item').first()).toBeVisible()
        await pair(page, 'notifications')
        await page.keyboard.press('Escape')
    })

    test('jobs', async ({ admin: page }) => {
        await page.goto('jobs')
        await expect(main(page).getByRole('heading', { level: 1 })).toBeVisible()
        await pair(page, 'jobs')
    })

    test('job detail', async ({ admin: page, api }) => {
        const job = (await api.jobs()).find(j => j.kind === 'import' && j.resource === 'tags')!
        await page.goto(`jobs/${job.id}`)
        await expect(main(page).getByRole('button', { name: 'Download' }).or(main(page).getByRole('link', { name: 'Download' }))).toBeVisible()
        // the job's card: the rest of the page is empty
        await pair(page, 'job-detail', main(page).locator('.v-card').first(), 8)
    })

    test('settings', async ({ admin: page }) => {
        await page.goto('settings')
        await expect(main(page).getByRole('tab', { name: 'Branding' })).toBeVisible()
        await pair(page, 'settings')
    })

    test('queue dashboard', async ({ admin: page }) => {
        await page.goto('queues')
        await expect(main(page).getByRole('heading', { level: 1 })).toBeVisible()
        await pair(page, 'queues')
    })

    test('queue dashboard, failed jobs', async ({ admin: page }) => {
        await page.goto('queues')
        await main(page).getByRole('tab', { name: 'Failed jobs' }).click()
        await expect(main(page).locator('tr[data-failed-job]').first()).toBeVisible()
        await pair(page, 'queues-failed')
    })

    test('tickets list', async ({ admin: page }) => {
        await page.goto('r/tickets')
        await expect(page.locator('.v-data-table tbody tr').first()).toBeVisible()
        await pair(page, 'tickets-list')
    })

    test('tickets calendar', async ({ admin: page, api }) => {
        // the seed dates its tickets back from the day it ran: the month before the newest
        // ticket was opened is a whole month of due dates, whenever the seed ran
        const newest = new Date(String((await api.search('tickets', ''))[0]!.createdAt))
        const month = new Date(Date.UTC(newest.getUTCFullYear(), newest.getUTCMonth() - 1, 15)).toISOString().slice(0, 10)
        await page.goto(`r/tickets?view=calendar&calendar=month&date=${month}`)
        await expect(main(page).locator('.vx-event').first()).toBeVisible()
        // the calendar whole, its toolbar and the month: below the widget, the page shows only its top
        const calendar = main(page).locator('.vx-calendar')
        await settle(page)
        await calendar.evaluate(element => element.scrollIntoView({ block: 'center', behavior: 'instant' }))
        await expect.poll(() => calendar.evaluate(element => element.getBoundingClientRect().bottom <= innerHeight - 8)).toBe(true)
        await pair(page, 'tickets-calendar', calendar, 8)
    })

    test('tickets board', async ({ admin: page }) => {
        await page.goto('r/tickets?view=board')
        await expect(main(page).locator('[data-vx-board-column="open"] [data-vx-card]').first()).toBeVisible()
        await pair(page, 'tickets-board')
    })

    test('stock overview', async ({ admin: page }) => {
        await page.goto('p/stock-overview')
        await expect(main(page).getByText('Stock overview').first()).toBeVisible()
        await pair(page, 'stock-overview')
    })

    test.describe('AI', () => {
        test.beforeEach(async ({ api }) => {
            expect(FAKE_AI, FAKE_AI_NEEDED).toBe(true)
            const capabilities = await api.aiCapabilities()
            expect(capabilities?.assistant && capabilities.filters && capabilities.writing, 'the AI captures need the fake provider: VECTOR_AI_PROVIDERS=demo, VECTOR_AI_DEMO_TYPE=fake').toBe(true)
        })

        /** The assistant's drawer, opened from the app bar, once it answered `prompt` with text containing `answer`. */
        async function ask(page: Page, prompt: string, answer: string) {
            await page.locator('[data-shell-action="ai-assistant"]').click()
            const drawer = page.locator('[data-ai-assistant]')
            await expect(drawer).toBeVisible()
            await drawer.locator('[data-ai-assistant-input] textarea').fill(prompt)
            await drawer.locator('[data-ai-assistant-send]').click()
            await expect(drawer.locator('[data-ai-assistant-answer]').last()).toContainText(answer)
            await expect(drawer.locator('[data-ai-assistant-streaming]')).toHaveCount(0)
            return drawer
        }

        test('plain-language filter', async ({ admin: page }) => {
            await page.goto('r/orders')
            const input = page.locator('[data-ai-filters-input] input')
            await input.fill('paid orders over 500')
            await input.press('Enter')
            await expect(page.locator('[data-ai-filters-explanation]')).toContainText('Paid orders with a total above 500.00.')
            await expect(main(page).locator('.v-chip').filter({ hasText: 'Status' })).toBeVisible()
            await pair(page, 'ai-filters')
        })

        test('assistant', async ({ admin: page }) => {
            await page.goto('r/products')
            await expect(rows(page)).toHaveCount(25)
            const drawer = await ask(page, 'Which products are low on stock?', 'I listed the active products')
            await expect(drawer.locator('a[data-record-link="products#1"]')).toBeVisible()
            await pair(page, 'ai-assistant')
        })

        test('assistant proposing a change', async ({ admin: page, api }) => {
            const settings = await api.settingsValues('ai')
            const order = await api.show('orders', SHIPPED_ORDER)
            expect([order.number, order.status], 'the seeded order').toEqual(['ORD-000184', 'paid'])
            try {
                await api.settings('ai', { ...settings, assistantWrites: true })
                await page.goto(`r/orders/${SHIPPED_ORDER}`)
                await expect(main(page).getByText('ORD-000184').first()).toBeVisible()
                const drawer = await ask(page, 'Mark order ORD-000184 as shipped.', 'its status changes once you approve it')
                // pending: neither Approve nor Reject is clicked, and deciding it would be aborted (writes())
                const proposal = drawer.locator('[data-ai-approval]')
                await expect(proposal).toHaveAttribute('data-ai-approval-state', 'pending')
                await expect(proposal.locator('[data-ai-approval-field="status"] [data-ai-approval-to]')).toBeVisible()
                await pair(page, 'ai-assistant-proposal')
            } finally {
                await api.settings('ai', settings)
            }
            expect((await api.show('orders', SHIPPED_ORDER)).status).toBe('paid')
        })

        test('writing help translating a field', async ({ admin: page }) => {
            await page.goto(`r/orders/${SHIPPED_ORDER}/edit`)
            const notes = page.getByRole('textbox', { name: 'Notes' })
            // typed, never saved
            await notes.fill(DELIVERY_NOTE)
            const field = notes.locator('xpath=ancestor::div[contains(concat(" ", normalize-space(@class), " "), " v-field ")][1]')
            await field.locator('[data-input-addon="ai-writing"] [data-ai-writing-menu]').click()
            await page.locator('[data-ai-writing-operation="translate"]').click()
            await page.locator('[data-ai-writing-languages] [data-ai-writing-language="fr"]').click()
            const popover = page.locator('[data-ai-writing-popover]')
            await expect(popover.locator('[data-ai-writing-after]')).toHaveText('Laissez le colis chez le voisin du numéro 12 s\'il n\'y a personne.')
            await expect(notes).toHaveValue(DELIVERY_NOTE)
            await pair(page, 'ai-writing-translate')
            await popover.locator('[data-ai-writing-discard]').click()
        })
    })

    test.describe('fields', () => {
        /**
         * One field per class, as the reference shows it: its input on a
         * record's form, or, for a field no form edits, its value on the
         * record page. Each is `[data-layout-field]`, the layout's cell for
         * it, captured on its own into docs/_static/screenshots/fields/.
         */
        interface Shot {
            /** The image's name, the reference page's own: fields/<name>-light.png. */
            name: string
            /** The page the field is on: a record's form or its record page, `{id}` the record `find` names. */
            path: string
            /**
             * The record, found by a search: a fresh seed does not number the
             * support desk's records from 1 again, so its ids are not fixed.
             */
            find?: { resource: string, q: string }
            field: string
            /** The tab that holds it, when it is on one. */
            tab?: string
            /** Text typed into it first (never saved), for an input the seed leaves empty. */
            fill?: string
        }

        /** The Billing team, which the seed gives routing rules; a reply, the first the list shows. */
        const TEAM = { resource: 'support-teams', q: 'Billing' }
        const REPLY = { resource: 'ticket-replies', q: '' }

        const SHOTS: Shot[] = [
            // text and contact
            { name: 'id', path: 'r/products/1', field: 'id' },
            { name: 'text', path: 'r/products/1/edit', field: 'name' },
            { name: 'email', path: 'r/agents/{id}/edit', find: { resource: 'agents', q: 'Noa Levi' }, field: 'email' },
            { name: 'url', path: 'r/support-teams/{id}/edit', find: TEAM, field: 'helpCenterUrl' },
            { name: 'password', path: 'r/users/1/edit', field: 'passwordHash' },
            { name: 'slug', path: 'r/products/1/edit', field: 'slug' },
            { name: 'color', path: 'r/labels/{id}/edit', find: { resource: 'labels', q: 'refund' }, field: 'color' },
            { name: 'textarea', path: `r/orders/${SHIPPED_ORDER}/edit`, field: 'notes', fill: DELIVERY_NOTE },
            // structured and rich content
            { name: 'json', path: 'r/tickets/{id}/edit', find: { resource: 'tickets', q: 'TCK-000001' }, field: 'metadata', tab: 'Details' },
            { name: 'rich-text', path: 'r/products/1/edit', field: 'description', tab: 'Content' },
            { name: 'code', path: 'r/support-teams/{id}/edit', find: TEAM, field: 'routingRules' },
            { name: 'markdown', path: 'r/ticket-replies/{id}/edit', find: REPLY, field: 'body' },
            // numbers and dates
            { name: 'number', path: 'r/products/1/edit', field: 'weightKg' },
            { name: 'money', path: 'r/products/1/edit', field: 'priceCents' },
            { name: 'currency', path: 'r/products/1/edit', field: 'currency' },
            { name: 'boolean', path: 'r/products/1/edit', field: 'isFeatured', tab: 'Publishing' },
            { name: 'date', path: 'r/agents/{id}/edit', find: { resource: 'agents', q: 'Noa Levi' }, field: 'joinedOn' },
            { name: 'date-time', path: `r/orders/${SHIPPED_ORDER}/edit`, field: 'placedAt' },
            { name: 'date-range', path: `r/products/${PROMOTED_PRODUCT}/edit`, field: 'promotion', tab: 'Publishing' },
            // choices and lists
            { name: 'select', path: 'r/products/1/edit', field: 'status' },
            { name: 'boolean-group', path: 'r/customer-profiles/1/edit', field: 'contact' },
            { name: 'country', path: 'r/customer-profiles/1/edit', field: 'country' },
            { name: 'key-value', path: 'r/products/1/edit', field: 'attributes', tab: 'Content' },
            { name: 'repeater', path: 'r/products/1/edit', field: 'specs', tab: 'Content' },
            { name: 'tag', path: 'r/products/1/edit', field: 'keywords', tab: 'Publishing' },
            // files, computed values and relations
            { name: 'file', path: 'r/ticket-replies/{id}/edit', find: REPLY, field: 'attachmentKey' },
            { name: 'image', path: 'r/products/1/edit', field: 'imageKey', tab: 'Content' },
            { name: 'computed', path: 'r/order-lines/1', field: 'lineTotal' },
            { name: 'belongs-to', path: 'r/products/1/edit', field: 'category' },
            { name: 'has-one', path: 'r/customers/1', field: 'profile' },
            { name: 'has-many', path: 'r/support-teams/{id}', find: TEAM, field: 'agents' },
            { name: 'many-to-many', path: 'r/products/1/edit', field: 'tags', tab: 'Publishing' },
        ]

        test.beforeAll(() => mkdirSync(`${OUT}fields`, { recursive: true }))

        for (const shot of SHOTS) {
            test(shot.name, async ({ admin: page, api }) => {
                const found = shot.find ? (await api.search(shot.find.resource, shot.find.q))[0] : undefined
                if (shot.find) expect(found, `a ${shot.find.resource} record matching "${shot.find.q}"`).toBeDefined()
                await page.goto(shot.path.replace('{id}', String(found?.id)))
                // the field alone: an input addon (writing help, say) depends on what the stack configures
                await page.addStyleTag({ content: '.vx-input-addons { display: none !important; }' })
                if (shot.tab) await main(page).locator(`[data-layout-tab="${shot.tab}"]`).click()
                const cell = main(page).locator(`[data-layout-field="${shot.field}"]`)
                await expect(cell).toBeVisible()
                if (shot.fill !== undefined) {
                    const input = cell.locator('textarea, input').first()
                    await input.fill(shot.fill)
                    await input.blur()
                }
                await settle(page)
                await cell.evaluate(element => element.scrollIntoView({ block: 'center', behavior: 'instant' }))
                await expect.poll(() => cell.evaluate(element => {
                    const box = element.getBoundingClientRect()
                    return box.top >= 8 && box.bottom <= innerHeight
                })).toBe(true)
                // an outlined input's label rises above its cell; the next row's label reaches into the cell's foot
                await pair(page, `fields/${shot.name}`, cell, { top: 8, right: 4, bottom: 0, left: 4 })
            })
        }

        // a picked png opens the product image's cropper before anything uploads; Cancel then drops the pick (writes())
        test('image crop', async ({ admin: page }) => {
            await page.goto('r/products/1/edit')
            await page.addStyleTag({ content: '.vx-input-addons { display: none !important; }' })
            await main(page).locator('[data-layout-tab="Content"]').click()
            const cell = main(page).locator('[data-layout-field="imageKey"]')
            await expect(cell).toBeVisible()
            await settle(page)
            await cell.locator('input[type="file"]').setInputFiles(fileURLToPath(new URL('../fixtures/landscape.png', import.meta.url)))
            const dialog = page.locator('.v-overlay__content').filter({ has: page.locator('[data-cropper]') })
            const cropper = dialog.locator('[data-cropper]')
            await expect(cropper.locator('[data-crop-box]')).toBeVisible()
            await expect(cropper.locator('[data-crop-ratios] [data-crop-ratio]')).toHaveText(['1:1', '4:3', 'Free'])
            await expect(cropper.getByRole('button', { name: 'Apply' })).toBeEnabled()
            await pair(page, 'fields/image-crop', cropper, 32)
            await cropper.getByRole('button', { name: 'Cancel' }).click()
            await expect(cropper).toBeHidden()
        })
    })

    test('language menu', async ({ admin: page }) => {
        await page.goto('')
        await expect(main(page).getByRole('heading', { name: 'Overview', level: 1 })).toBeVisible()
        // opened, not used: choosing a language would save it as a preference
        await page.getByRole('banner').locator('button:has(.mdi-translate)').click()
        await expect(page.getByRole('listitem').filter({ hasText: 'Deutsch' })).toBeVisible()
        await pair(page, 'language-menu')
        await page.keyboard.press('Escape')
    })
})
