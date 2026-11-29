import type { LocationQuery, LocationQueryRaw } from 'vue-router'
import type { VectorAuditEntry } from '#vector/app/types/vector'

/** The audit page's filters, as the URL keeps them: dates as `YYYY-MM-DD`, in the browser's zone. */
export interface VectorAuditFilters {
    resources: string[]
    events: string[]
    actor: string
    impersonated: boolean
    origin: string
    from: string
    to: string
    record: string
}

/** The events Vector records, offered in the event filter; any other (such as `action:publish`) may be typed. */
export const AUDIT_EVENTS = ['create', 'update', 'delete', 'restore', 'forceDelete', 'revert', 'attach', 'detach']

export function emptyAuditFilters(): VectorAuditFilters {
    return { resources: [], events: [], actor: '', impersonated: false, origin: '', from: '', to: '', record: '' }
}

const DATE = /^\d{4}-\d{2}-\d{2}$/

/** One query value as text: the first of a repeated one, '' when absent. */
function text(value: LocationQuery[string] | undefined): string {
    const first = Array.isArray(value) ? value[0] : value
    return typeof first === 'string' ? first.trim() : ''
}

/** A comma-separated list, each entry once. */
function list(value: LocationQuery[string] | undefined): string[] {
    return [...new Set(text(value).split(',').map(entry => entry.trim()).filter(entry => entry !== ''))]
}

/** The filters a URL's query names; anything malformed is left out, and a record without exactly one resource too. */
export function auditFiltersFromQuery(query: LocationQuery): VectorAuditFilters {
    const resources = list(query.resource)
    const date = (value: string) => (DATE.test(value) ? value : '')

    return {
        resources,
        events: list(query.event),
        actor: text(query.actor),
        impersonated: text(query.impersonated) === '1',
        origin: text(query.origin),
        from: date(text(query.from)),
        to: date(text(query.to)),
        record: resources.length === 1 ? text(query.record) : '',
    }
}

/** The URL query for $filters: only the ones set, so a link carries no empty parameter. */
export function auditQueryFromFilters(filters: VectorAuditFilters): LocationQueryRaw {
    const query: LocationQueryRaw = {}
    const set = (name: string, value: string) => {
        if (value !== '') query[name] = value
    }

    set('resource', filters.resources.join(','))
    set('event', filters.events.join(','))
    set('actor', filters.actor.trim())
    if (filters.impersonated) query.impersonated = '1'
    set('origin', filters.origin.trim())
    set('from', filters.from)
    set('to', filters.to)
    if (filters.resources.length === 1) set('record', filters.record.trim())

    return query
}

/**
 * GET /vector/audit's query for $filters and the page after $cursor: a
 * day's dates as the instants its first and last moment are in the
 * browser's zone, so the page shows the days the viewer means.
 */
export function auditApiQuery(filters: VectorAuditFilters, cursor: number | null = null): Record<string, string> {
    const query: Record<string, string> = {}

    for (const [name, value] of Object.entries(auditQueryFromFilters(filters))) {
        if (typeof value === 'string') query[name] = value
    }

    if (filters.from) query.from = new Date(`${filters.from}T00:00:00`).toISOString()
    // the day's last microsecond, which the API reads to: a Date holds milliseconds only, so the fraction is written out
    if (filters.to) query.to = new Date(`${filters.to}T23:59:59`).toISOString().replace(/\.\d{3}Z$/, '.999999Z')
    if (filters.impersonated) query.impersonated = 'true'
    if (cursor !== null) query.cursor = String(cursor)

    return query
}

/** Who made an entry's change: their name, else their id. */
export function auditActor(entry: Pick<VectorAuditEntry, 'actorId' | 'actorName'>): string {
    return entry.actorName || entry.actorId
}

/** Who impersonated them, by name or id; null when nobody did. */
export function auditImpersonator(entry: Pick<VectorAuditEntry, 'impersonatorId' | 'impersonatorName'>): string | null {
    return entry.impersonatorId === null ? null : (entry.impersonatorName || entry.impersonatorId)
}

/** The channel an entry's write came through, in words: a known origin translated, any other as its token. */
export function auditOrigin(token: string): string {
    const key = `record.audit.origin.${token}`
    return vte(key) ? vt(key) : token
}
