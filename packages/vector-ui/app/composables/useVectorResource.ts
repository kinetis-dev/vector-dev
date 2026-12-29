import type { VectorActionResponse, VectorAuditEntry, VectorCursorPage, VectorExportFormat, VectorFilterQuery, VectorImportMode, VectorImportPreview, VectorPage, VectorRecord, VectorRecordPermissions, VectorRelationValue, VectorSelection, VectorSort, VectorUploaded, VectorWidgetData } from '#vector/app/types/vector'
import { idempotencyHeaders, multipartBody } from '#vector/app/utils/internal/idempotency'

export interface VectorListOptions {
    page?: number
    perPage?: number
    sort?: VectorSort[]
    filter?: VectorFilterQuery
    q?: string
    group?: string
    summaries?: boolean
    columns?: string[]
}

export interface VectorRecordResponse {
    data: VectorRecord
    permissions: VectorRecordPermissions
}

/** `filter[status][eq]=active`: the bracketed keys PHP reads back as a nested array. */
export function filterQuery(filter: VectorFilterQuery | undefined, prefix = 'filter'): Record<string, string> {
    const query: Record<string, string> = {}

    for (const [key, spec] of Object.entries(filter ?? {})) {
        if (spec === undefined) continue

        if (Array.isArray(spec)) {
            // or / and: filter objects of their own, by position
            spec.forEach((child, index) => Object.assign(query, filterQuery(child, `${prefix}[${key}][${index}]`)))
        } else if (typeof spec === 'string') {
            query[`${prefix}[${key}]`] = spec
        } else {
            for (const [op, value] of Object.entries(spec)) {
                if (value !== undefined) query[`${prefix}[${key}][${op}]`] = value
            }
        }
    }

    return query
}

/** The query string of a list request. */
function listQuery(options: VectorListOptions): Record<string, string | number> {
    const query: Record<string, string | number> = {}

    if (options.page) {
        query.page = options.page
    }

    if (options.perPage) {
        query.perPage = options.perPage
    }

    if (options.sort && options.sort.length > 0) {
        query.sort = options.sort.map(s => (s.order === 'desc' ? '-' : '') + s.field).join(',')
    }

    if (options.q) {
        query.q = options.q
    }

    if (options.group) {
        query.group = options.group
    }

    if (options.summaries) {
        query.summaries = '1'
    }

    if (options.columns && options.columns.length > 0) {
        query.columns = options.columns.join(',')
    }

    return { ...query, ...filterQuery(options.filter) }
}

/** The record endpoints for one resource. */
export function useVectorResource(slug: MaybeRefOrGetter<string>) {
    const api = useVectorApi()

    function base() {
        return `/vector/r/${encodeURIComponent(toValue(slug))}`
    }

    function list(options: VectorListOptions = {}): Promise<VectorPage> {
        return api<VectorPage>(base(), { query: listQuery(options) })
    }

    /** A keyset page by the identifier: `''` for the first, then the previous page's `nextCursor`. The API sorts, groups and summarizes nothing under a cursor. */
    function listByCursor(cursor: string, options: Omit<VectorListOptions, 'page' | 'sort' | 'group' | 'summaries'> = {}): Promise<VectorCursorPage> {
        return api<VectorCursorPage>(base(), { query: { ...listQuery(options), cursor } })
    }

    function related(id: string | number, relation: string, options: VectorListOptions = {}): Promise<VectorPage> {
        return api<VectorPage>(`${base()}/${encodeURIComponent(String(id))}/${encodeURIComponent(relation)}`, { query: listQuery(options) })
    }

    function show(id: string | number): Promise<VectorRecordResponse> {
        return api<VectorRecordResponse>(`${base()}/${encodeURIComponent(String(id))}`)
    }

    /** `idempotencyKey`: the submission's key (see submissionKey()), sent so a repeated submission creates one record. */
    function create(values: Record<string, unknown>, idempotencyKey?: string): Promise<VectorRecordResponse> {
        return api<VectorRecordResponse>(base(), { method: 'POST', body: values, headers: idempotencyHeaders(idempotencyKey) })
    }

    function update(id: string | number, values: Record<string, unknown>, version?: string | number | null): Promise<VectorRecordResponse> {
        return api<VectorRecordResponse>(`${base()}/${encodeURIComponent(String(id))}`, {
            method: 'PATCH',
            body: values,
            headers: version === undefined || version === null ? {} : { 'If-Match': `"${version}"` },
        })
    }

    async function remove(id: string | number): Promise<void> {
        await api(`${base()}/${encodeURIComponent(String(id))}`, { method: 'DELETE' })
    }

    function batch(action: 'delete' | 'restore' | 'forceDelete' | 'update', selection: VectorSelection, fields?: Record<string, unknown>, idempotencyKey?: string): Promise<{ affected: number }> {
        return api<{ affected: number }>(`${base()}/batch`, { method: 'POST', body: { action, ...selection, ...(fields ? { fields } : {}) }, headers: idempotencyHeaders(idempotencyKey) })
    }

    /** The list's changeset: different values for different records, in one transaction. */
    function changes(list: { id: number | string, version?: number, values: Record<string, unknown> }[]): Promise<{ data: VectorRecord[] }> {
        return api<{ data: VectorRecord[] }>(`${base()}/changes`, { method: 'POST', body: { changes: list } })
    }

    /**
     * Stores one file for a file or image field; the answer's key is the value to write.
     * `record` is the id of the record being edited: an account that may update it but not create needs it.
     */
    function upload(field: string, file: File, record?: string | number | null): Promise<VectorUploaded> {
        const body = new FormData()
        body.append('file', file)
        if (record !== undefined && record !== null && record !== '') body.append('record', String(record))
        return api<VectorUploaded>(`${base()}/fields/${encodeURIComponent(field)}/upload`, { method: 'POST', body })
    }

    /**
     * A record's stored file, fetched with the API's credentials (an <img src> could not send a bearer token);
     * with `key`, an image one of its rich-text documents shows from that field's uploads.
     */
    function fileBlob(id: string | number, field: string, key?: string): Promise<Blob> {
        return api<Blob>(`${base()}/${encodeURIComponent(String(id))}/files/${encodeURIComponent(field)}`, { responseType: 'blob', query: key ? { key } : undefined })
    }

    async function downloadFile(id: string | number, field: string, fallbackName: string): Promise<void> {
        const response = await asFile(() => api.raw(`${base()}/${encodeURIComponent(String(id))}/files/${encodeURIComponent(field)}`, { responseType: 'blob' }))
        saveBlob(response._data as Blob, filenameOf(response.headers.get('content-disposition')) ?? fallbackName)
    }

    function attach(id: string | number, relation: string, ids: (string | number)[]): Promise<VectorRecordResponse> {
        return api<VectorRecordResponse>(`${base()}/${encodeURIComponent(String(id))}/${encodeURIComponent(relation)}/attach`, { method: 'POST', body: { ids } })
    }

    function detach(id: string | number, relation: string, ids: (string | number)[]): Promise<VectorRecordResponse> {
        return api<VectorRecordResponse>(`${base()}/${encodeURIComponent(String(id))}/${encodeURIComponent(relation)}/detach`, { method: 'POST', body: { ids } })
    }

    async function forceRemove(id: string | number): Promise<void> {
        await api(`${base()}/${encodeURIComponent(String(id))}`, { method: 'DELETE', query: { force: '1' } })
    }

    function restore(id: string | number): Promise<VectorRecordResponse> {
        return api<VectorRecordResponse>(`${base()}/${encodeURIComponent(String(id))}/restore`, { method: 'POST' })
    }

    /**
     * Runs an action. A download answers with a file, which lands in the
     * browser's download list; anything else is the JSON envelope. An
     * action that declines answers 422 with `type: 'danger'`, which is an
     * outcome for the dialog to show, not a failure.
     */
    async function runAction(name: string, selection: VectorSelection | null, fields: Record<string, unknown>, idempotencyKey?: string): Promise<VectorActionResponse> {
        let response

        try {
            response = await asFile(() => api.raw(`${base()}/actions/${encodeURIComponent(name)}`, {
                method: 'POST',
                body: { ...selection, fields },
                headers: idempotencyHeaders(idempotencyKey),
                responseType: 'blob',
            }))
        } catch (error) {
            const declined = (error as { status?: number, data?: { type?: string } } | null)

            if (declined?.status === 422 && declined.data?.type === 'danger') {
                return declined.data as VectorActionResponse
            }

            throw error
        }

        const type = response.headers.get('content-type') ?? ''

        if (!type.includes('json')) {
            saveBlob(response._data as Blob, filenameOf(response.headers.get('content-disposition')) ?? `${name}.csv`)

            return { type: 'download', message: null, url: null, affected: 0 }
        }

        return JSON.parse(await (response._data as Blob).text()) as VectorActionResponse
    }

    /** Downloads the export, or answers the job the server queued instead, as it does for a CSV above the inline limit and for every XLSX. */
    async function exportFile(options: VectorListOptions = {}, format: VectorExportFormat = 'csv'): Promise<{ jobId: number } | null> {
        const response = await asFile(() => api.raw(`${base()}/export`, { query: { ...listQuery({ ...options, page: undefined, perPage: undefined }), format }, responseType: 'blob' }))

        if (response.status === 202) {
            const queued = JSON.parse(await (response._data as Blob).text()) as { jobId: number }

            return { jobId: queued.jobId }
        }

        saveBlob(response._data as Blob, filenameOf(response.headers.get('content-disposition')) ?? `${toValue(slug)}.${format}`)

        return null
    }

    /** The record's latest entries, and whether older ones exist (the audit page pages through them). */
    function audit(id: string | number): Promise<{ data: VectorAuditEntry[], hasMore: boolean }> {
        return api<{ data: VectorAuditEntry[], hasMore: boolean }>(`${base()}/${encodeURIComponent(String(id))}/audit`)
    }

    /** The rows a repeater edits: every child of the record, as the child resource shows one. */
    function rows(id: string | number, field: string): Promise<{ data: VectorRecord[] }> {
        return api<{ data: VectorRecord[] }>(`${base()}/${encodeURIComponent(String(id))}/${encodeURIComponent(field)}/rows`)
    }

    /** Puts back what one audit entry changed; 409 when a field changed since. */
    function revert(id: string | number, entryId: number): Promise<VectorRecordResponse> {
        return api<VectorRecordResponse>(`${base()}/${encodeURIComponent(String(id))}/audit/${entryId}/revert`, { method: 'POST' })
    }

    function widget(name: string, range?: string): Promise<{ data: VectorWidgetData }> {
        return api<{ data: VectorWidgetData }>(`${base()}/widgets/${encodeURIComponent(name)}`, { query: range ? { range } : {} })
    }

    function importPreview(file: File): Promise<VectorImportPreview> {
        const body = new FormData()
        body.append('file', file)

        return api<VectorImportPreview>(`${base()}/import/preview`, { method: 'POST', body })
    }

    /**
     * `mode` update or upsert matches each row to a record by `key`, a mapped key or unique field.
     * With `idempotencyKey`, the form's bytes are drawn from it, so a repeated submission is the same request.
     */
    function importCsv(file: File, mapping: Record<string, string>, mode: VectorImportMode = 'create', key = '', idempotencyKey?: string): Promise<{ jobId: number, rows: number }> {
        const fields: [string, string | File][] = [['file', file], ['mapping', JSON.stringify(mapping)], ['mode', mode]]
        if (mode !== 'create') fields.push(['key', key])

        if (idempotencyKey === undefined) {
            const body = new FormData()
            for (const [name, value] of fields) body.append(name, value)

            return api<{ jobId: number, rows: number }>(`${base()}/import`, { method: 'POST', body })
        }

        const { body, contentType } = multipartBody(idempotencyKey, fields)

        return api<{ jobId: number, rows: number }>(`${base()}/import`, { method: 'POST', body, headers: { ...idempotencyHeaders(idempotencyKey), 'Content-Type': contentType } })
    }

    /** `depends` carries the form's values a dependent choice list narrows by. */
    function options(field: string, search: string, ids: (string | number)[] = [], depends: Record<string, string | number> = {}): Promise<{ data: VectorRelationValue[] }> {
        const narrowing = Object.fromEntries(Object.entries(depends).map(([name, value]) => [`depends[${name}]`, String(value)]))

        return api<{ data: VectorRelationValue[] }>(`${base()}/fields/${encodeURIComponent(field)}/options`, {
            query: ids.length > 0 ? { ids: ids.join(',') } : { q: search, ...narrowing },
        })
    }

    return { list, listByCursor, related, show, create, update, remove, batch, changes, attach, detach, upload, fileBlob, downloadFile, forceRemove, restore, runAction, exportFile, audit, revert, rows, widget, importPreview, importCsv, options }
}

/**
 * Runs a request made with `responseType: 'blob'`. ofetch reads the body
 * as a Blob before it looks at the status, so a 4xx arrives as a Blob of
 * JSON; this reads that JSON back onto the error, so `status` and `data`
 * mean what they mean on every other request (422 violations included).
 */
export async function asFile<T>(request: () => Promise<T>): Promise<T> {
    try {
        return await request()
    } catch (error) {
        const failure = error as { data?: unknown, response?: { _data?: unknown } } | null

        if (failure?.data instanceof Blob && failure.response) {
            const text = await failure.data.text()

            // the error's `data` is a getter over the response's body, so the parsed body goes there
            try {
                failure.response._data = JSON.parse(text)
            } catch {
                failure.response._data = { error: text }
            }
        }

        throw error
    }
}
