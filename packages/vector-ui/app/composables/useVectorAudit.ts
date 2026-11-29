import type { VectorAuditPage } from '#vector/app/types/vector'
import type { VectorAuditFilters } from '#vector/app/utils/audit'

/**
 * The audit across resources, GET /vector/audit: there for a user the
 * descriptor's `capabilities.audit` names, a 403 for anyone else.
 */
export function useVectorAudit() {
    const api = useVectorApi()

    /** One page, newest first: the first for `filters`, or the one after `cursor`. */
    async function page(filters: VectorAuditFilters, cursor: number | null = null): Promise<VectorAuditPage> {
        return await api<VectorAuditPage>('/vector/audit', { query: auditApiQuery(filters, cursor) })
    }

    return { page }
}
