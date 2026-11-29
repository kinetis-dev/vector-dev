import { describe, expect, it } from 'vitest'
import { auditActor, auditApiQuery, auditFiltersFromQuery, auditImpersonator, auditQueryFromFilters, emptyAuditFilters } from '#vector/app/utils/audit'

// The audit page keeps its filters in the URL: what a query names, what a
// form's filters write back, and what GET /vector/audit is asked. The
// workers run in Pacific/Honolulu (UTC-10), so a date's day is told from
// the UTC one.

describe('the audit filters in the URL', () => {
    it('read every filter a query names', () => {
        expect(auditFiltersFromQuery({ resource: 'tags', event: 'update,create', actor: ' 7 ', impersonated: '1', origin: 'assistant', from: '2026-03-01', to: '2026-03-31', record: '12' })).toEqual({
            resources: ['tags'], events: ['update', 'create'], actor: '7', impersonated: true, origin: 'assistant', from: '2026-03-01', to: '2026-03-31', record: '12',
        })
    })

    it('leave out what is malformed, and a record without exactly one resource', () => {
        expect(auditFiltersFromQuery({ resource: 'tags,products', record: '12', from: 'yesterday', to: '2026-3-1', impersonated: 'yes' })).toEqual({
            ...emptyAuditFilters(), resources: ['tags', 'products'],
        })
        expect(auditFiltersFromQuery({ record: '12' }).record).toBe('')
        expect(auditFiltersFromQuery({ resource: ['tags', 'other'], event: 'update,,update' })).toMatchObject({ resources: ['tags'], events: ['update'] })
    })

    it('write back only the filters that are set, so the round trip is the same', () => {
        expect(auditQueryFromFilters(emptyAuditFilters())).toEqual({})

        const filters = { ...emptyAuditFilters(), resources: ['tags'], events: ['update'], impersonated: true, from: '2026-03-01', record: '12' }
        const query = auditQueryFromFilters(filters)
        expect(query).toEqual({ resource: 'tags', event: 'update', impersonated: '1', from: '2026-03-01', record: '12' })
        expect(auditFiltersFromQuery(query as Record<string, string>)).toEqual(filters)

        // a record kept in the form for two resources is not written
        expect(auditQueryFromFilters({ ...filters, resources: ['tags', 'products'] })).not.toHaveProperty('record')
    })

    it('ask the server for the viewer\'s own days, the cursor and impersonated as a boolean', () => {
        const query = auditApiQuery({ ...emptyAuditFilters(), resources: ['tags'], from: '2026-03-01', to: '2026-03-01', impersonated: true }, 42)

        expect(query).toEqual({ resource: 'tags', from: '2026-03-01T10:00:00.000Z', to: '2026-03-02T09:59:59.999999Z', impersonated: 'true', cursor: '42' })
        expect(auditApiQuery(emptyAuditFilters())).toEqual({})
    })
})

describe('who an audit entry names', () => {
    it('is the name when there is one, the id otherwise', () => {
        expect(auditActor({ actorId: '7', actorName: 'Ada' })).toBe('Ada')
        expect(auditActor({ actorId: '7', actorName: null })).toBe('7')
        expect(auditImpersonator({ impersonatorId: '1', impersonatorName: 'Root' })).toBe('Root')
        expect(auditImpersonator({ impersonatorId: '1', impersonatorName: null })).toBe('1')
        expect(auditImpersonator({ impersonatorId: null, impersonatorName: null })).toBeNull()
    })
})
