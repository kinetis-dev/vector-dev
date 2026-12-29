import { afterEach, beforeEach, describe, expect, it } from 'vitest'
import { filterQuery } from '#vector/app/composables/useVectorResource'
import { endpoint, standaloneApi } from '../endpoints'

describe('filterQuery', () => {
    it('writes each condition as filter[field][op]', () => {
        expect(filterQuery({ status: { eq: 'active' }, stock: { lte: '10', gte: '1' } })).toEqual({
            'filter[status][eq]': 'active',
            'filter[stock][lte]': '10',
            'filter[stock][gte]': '1',
        })
    })

    it('writes a bare string as it is: trashed=only', () => {
        expect(filterQuery({ trashed: 'only' })).toEqual({ 'filter[trashed]': 'only' })
    })

    it('nests or/and groups by position', () => {
        expect(filterQuery({ stock: { gt: '0' }, or: [{ status: { eq: 'active' } }, { isFeatured: { eq: 'true' } }] })).toEqual({
            'filter[stock][gt]': '0',
            'filter[or][0][status][eq]': 'active',
            'filter[or][1][isFeatured][eq]': 'true',
        })
    })

    it('skips undefined values', () => {
        expect(filterQuery({ status: undefined, stock: { lt: undefined, gt: '3' } })).toEqual({ 'filter[stock][gt]': '3' })
        expect(filterQuery(undefined)).toEqual({})
    })
})

describe('useVectorResource', () => {
    const cleanups: (() => void)[] = []

    beforeEach(() => standaloneApi())
    afterEach(() => cleanups.splice(0).forEach(unregister => unregister()))

    it('lists with the whole list grammar in the query string', async () => {
        const list = endpoint('/vector/r/products', { body: { data: [], currentPage: 2, perPage: 10, total: 0, lastPage: 1 } })
        cleanups.push(list.unregister)

        await useVectorResource('products').list({
            page: 2,
            perPage: 10,
            sort: [{ field: 'stock', order: 'desc' }, { field: 'name', order: 'asc' }],
            q: 'mug',
            summaries: true,
            columns: ['name', 'stock'],
            filter: { status: { eq: 'active' } },
        })

        const url = new URL(list.requests[0]!.path, 'http://x')
        expect(Object.fromEntries(url.searchParams)).toEqual({
            'page': '2',
            'perPage': '10',
            'sort': '-stock,name',
            'q': 'mug',
            'summaries': '1',
            'columns': 'name,stock',
            'filter[status][eq]': 'active',
        })
    })

    it('updates with the record version as an If-Match precondition', async () => {
        const update = endpoint('/vector/r/tags/7', { body: { data: { id: 7 }, permissions: {} } }, 'PATCH')
        cleanups.push(update.unregister)

        await useVectorResource('tags').update(7, { name: 'Sale' }, 3)

        expect(update.requests[0]!.headers.get('if-match')).toBe('"3"')
        expect(update.requests[0]!.body).toEqual({ name: 'Sale' })
    })

    it('asks for an XLSX export by format, and follows the job it is queued as', async () => {
        const exported = endpoint('/vector/r/products/export', { status: 202, body: { type: 'job', jobId: 12, message: 'The export was queued.' } })
        cleanups.push(exported.unregister)

        const queued = await useVectorResource('products').exportFile({ columns: ['sku', 'name'] }, 'xlsx')

        expect(queued).toEqual({ jobId: 12 })
        const url = new URL(exported.requests[0]!.path, 'http://x')
        expect(url.searchParams.get('format')).toBe('xlsx')
        expect(url.searchParams.get('columns')).toBe('sku,name')
    })

    it('sends the submission key on a create, a batch and an action', async () => {
        const created = endpoint('/vector/r/tags', { status: 201, body: { data: { id: 9 }, permissions: {} } }, 'POST')
        const batched = endpoint('/vector/r/tags/batch', { body: { affected: 2 } }, 'POST')
        const ran = endpoint('/vector/r/tags/actions/tidy', { body: { type: 'message', message: 'Done.', url: null, affected: 2 } }, 'POST')
        cleanups.push(created.unregister, batched.unregister, ran.unregister)
        const tags = useVectorResource('tags')

        await tags.create({ name: 'Sale' }, 'key-create')
        await tags.batch('delete', { ids: [1, 2] }, undefined, 'key-batch')
        await tags.runAction('tidy', { ids: [1, 2] }, {}, 'key-action')

        expect(created.requests[0]!.headers.get('idempotency-key')).toBe('"key-create"')
        expect(created.requests[0]!.body).toEqual({ name: 'Sale' })
        expect(batched.requests[0]!.headers.get('idempotency-key')).toBe('"key-batch"')
        expect(ran.requests[0]!.headers.get('idempotency-key')).toBe('"key-action"')
    })

    it('sends no key where the caller has none', async () => {
        const created = endpoint('/vector/r/tags', { status: 201, body: { data: { id: 9 }, permissions: {} } }, 'POST')
        cleanups.push(created.unregister)

        await useVectorResource('tags').create({ name: 'Sale' })

        expect(created.requests[0]!.headers.has('idempotency-key')).toBe(false)
    })

    it('sends an import with its key as a form whose boundary the key draws', async () => {
        const imported = endpoint('/vector/r/products/import', { status: 202, body: { jobId: 4, rows: 1 } }, 'POST')
        cleanups.push(imported.unregister)
        const file = new File(['sku\nA-1\n'], 'products.csv', { type: 'text/csv' })
        const products = useVectorResource('products')

        await products.importCsv(file, { sku: 'sku' }, 'upsert', 'sku', 'key-import')
        await products.importCsv(file, { sku: 'sku' }, 'upsert', 'sku', 'key-import')

        for (const request of imported.requests) {
            expect(request.headers.get('idempotency-key')).toBe('"key-import"')
            expect(request.headers.get('content-type')).toBe('multipart/form-data; boundary=vector-key-import')
            expect(request.body).toEqual({ file: 'products.csv', mapping: '{"sku":"sku"}', mode: 'upsert', key: 'sku' })
        }
    })

    it('encodes ids and slugs into the path', async () => {
        const show = endpoint('/vector/r/tags/a%2Fb', { body: { data: { id: 'a/b' }, permissions: {} } })
        cleanups.push(show.unregister)

        const response = await useVectorResource('tags').show('a/b')

        expect(response.data.id).toBe('a/b')
    })
})
