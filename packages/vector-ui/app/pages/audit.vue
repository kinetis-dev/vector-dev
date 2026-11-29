<script setup lang="ts">
import { useDisplay } from 'vuetify'
import type { VectorGlobalAuditEntry, VectorResource } from '#vector/app/types/vector'
import { AUDIT_EVENTS, auditFiltersFromQuery, auditQueryFromFilters, type VectorAuditFilters } from '#vector/app/utils/audit'

// The audit across resources: GET /vector/audit, newest first, with its
// filters kept in the URL's query so a link or a reload shows the same
// entries, and "load more" over the server's cursor. An entry opens in
// place to show what it changed (VxAuditChanges, as a record's own audit
// shows it); its record is linked while it exists. Rows become cards on a
// small screen. There for a user the descriptor's capabilities.audit
// names; anyone else (a 403) sees why.
definePageMeta({ layout: 'vector', middleware: 'vector-auth' })

const { t } = useVectorT()
const route = useRoute()
const router = useRouter()
const appConfig = useAppConfig()
const { schema } = useVectorSchema()
const audit = useVectorAudit()
const { mdAndUp } = useDisplay()

const applied = computed(() => auditFiltersFromQuery(route.query))
const filters = ref<VectorAuditFilters>({ ...applied.value })
const rows = ref<VectorGlobalAuditEntry[]>([])
const nextCursor = ref<number | null>(null)
const loaded = ref(false)
const loading = ref(false)
const refused = ref(false)
const error = ref<string | null>(null)
const open = ref(new Set<number>())
let request = 0

/** The first page for the filters the URL names, or (more) the page after the last one shown. */
async function load(more = false) {
    const id = ++request
    loading.value = true
    try {
        const page = await audit.page(applied.value, more ? nextCursor.value : null)
        if (id !== request) return
        rows.value = more ? [...rows.value, ...page.data] : page.data
        nextCursor.value = page.nextCursor
        error.value = null
        loaded.value = true
        if (!more) open.value = new Set()
    } catch (caught) {
        if (id !== request) return
        if (queueErrorStatus(caught) === 403) refused.value = true
        else error.value = vectorErrorMessage(caught)
    } finally {
        if (id === request) loading.value = false
    }
}

onMounted(() => load())

// the URL changed (Apply, Clear, a link, back and forward): the form shows it and the list reloads
watch(() => JSON.stringify(applied.value), () => {
    filters.value = { ...applied.value }
    void load()
})

/** Puts the form's filters in the URL, which reloads the list; the same filters again reload it too. */
function apply() {
    const query = auditQueryFromFilters(filters.value)
    if (JSON.stringify(query) === JSON.stringify(auditQueryFromFilters(applied.value))) void load()
    else void router.replace({ query })
}

function clear() {
    void router.replace({ query: {} })
}

const resourceOf = (slug: string): VectorResource | null => schema.value?.resources[slug] ?? null
const resourceItems = computed(() => Object.values(schema.value?.resources ?? {}).map(r => ({ title: r.label, value: r.slug })))
const resourceLabel = (slug: string) => resourceOf(slug)?.label ?? slug
const recordLink = (entry: VectorGlobalAuditEntry) => `${appConfig.vector.basePath}/r/${entry.resource}/${encodeURIComponent(entry.recordId)}`
/** The labels of the fields an entry changed, as its resource names them. */
const changed = (entry: VectorGlobalAuditEntry) => Object.keys(entry.changes)
    .map(name => resourceOf(entry.resource)?.fields.find(f => f.name === name)?.label ?? name)
    .join(', ')
// the record filter narrows one resource's records: with any other choice it has nothing to name
const oneResource = computed(() => filters.value.resources.length === 1)
watch(oneResource, one => { if (!one) filters.value.record = '' })

function toggle(id: number) {
    const next = new Set(open.value)
    if (next.has(id)) next.delete(id)
    else next.add(id)
    open.value = next
}

useHead({ title: () => t('audit.title') })
</script>

<template>
    <div>
        <h1 class="text-h4 mb-4">{{ t('audit.title') }}</h1>
        <v-alert v-if="refused" type="warning" variant="tonal" :text="t('audit.noAccess')" data-state="no-access" />
        <template v-else>
            <v-card class="mb-4" variant="outlined">
                <v-card-text>
                    <form class="d-flex flex-wrap align-center ga-3" data-audit-filters @submit.prevent="apply">
                        <v-select
                            v-model="filters.resources"
                            :items="resourceItems"
                            :label="t('audit.filters.resource')"
                            multiple
                            chips
                            closable-chips
                            density="compact"
                            hide-details
                            data-filter="resource"
                            style="min-width: 14rem; max-width: 24rem"
                        />
                        <v-text-field
                            v-model="filters.record"
                            :label="t('audit.filters.record')"
                            :disabled="!oneResource"
                            :hint="oneResource ? undefined : t('audit.filters.recordNeedsResource')"
                            :persistent-hint="!oneResource"
                            density="compact"
                            data-filter="record"
                            style="max-width: 12rem"
                        />
                        <v-combobox
                            v-model="filters.events"
                            :items="AUDIT_EVENTS"
                            :label="t('audit.filters.event')"
                            multiple
                            chips
                            closable-chips
                            density="compact"
                            hide-details
                            data-filter="event"
                            style="min-width: 12rem; max-width: 22rem"
                        />
                        <v-text-field v-model="filters.actor" :label="t('audit.filters.actor')" density="compact" hide-details data-filter="actor" style="max-width: 10rem" />
                        <v-text-field v-model="filters.origin" :label="t('audit.filters.origin')" density="compact" hide-details data-filter="origin" style="max-width: 10rem" />
                        <v-text-field v-model="filters.from" type="date" :label="t('audit.filters.from')" density="compact" hide-details data-filter="from" style="max-width: 11rem" />
                        <v-text-field v-model="filters.to" type="date" :label="t('audit.filters.to')" density="compact" hide-details data-filter="to" style="max-width: 11rem" />
                        <v-checkbox v-model="filters.impersonated" :label="t('audit.filters.impersonated')" density="compact" hide-details data-filter="impersonated" />
                        <v-btn type="submit" color="primary" variant="flat" data-audit-apply>{{ t('audit.filters.apply') }}</v-btn>
                        <v-btn variant="text" data-audit-clear @click="clear">{{ t('audit.filters.clear') }}</v-btn>
                    </form>
                </v-card-text>
            </v-card>

            <v-alert v-if="error" type="error" variant="tonal" class="mb-4" :text="error" />
            <v-progress-linear v-if="loading && !loaded" indeterminate color="primary" :aria-label="t('audit.loading')" />
            <p v-else-if="loaded && rows.length === 0" class="text-medium-emphasis" data-state="empty">{{ t('audit.empty') }}</p>

            <v-table v-else-if="loaded && mdAndUp" density="compact" data-audit-layout="table">
                <thead>
                    <tr>
                        <th scope="col" />
                        <th scope="col">{{ t('audit.columns.time') }}</th>
                        <th scope="col">{{ t('audit.columns.actor') }}</th>
                        <th scope="col">{{ t('audit.columns.resource') }}</th>
                        <th scope="col">{{ t('audit.columns.record') }}</th>
                        <th scope="col">{{ t('audit.columns.event') }}</th>
                        <th scope="col">{{ t('audit.columns.origin') }}</th>
                        <th scope="col">{{ t('audit.columns.fields') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <template v-for="entry in rows" :key="entry.id">
                        <tr :data-audit-entry="entry.id">
                            <td>
                                <v-btn
                                    :icon="open.has(entry.id) ? 'mdi-chevron-up' : 'mdi-chevron-down'"
                                    size="x-small"
                                    variant="text"
                                    :aria-label="open.has(entry.id) ? t('audit.hideChanges') : t('audit.showChanges')"
                                    :aria-expanded="open.has(entry.id)"
                                    data-audit-toggle
                                    @click="toggle(entry.id)"
                                />
                            </td>
                            <td class="text-no-wrap">{{ formatDateTime(entry.createdAt) }}</td>
                            <td data-audit-actor>
                                {{ auditActor(entry) }}
                                <span v-if="entry.impersonatorId" class="text-medium-emphasis">{{ t('record.audit.impersonatedBy', { impersonator: auditImpersonator(entry) }) }}</span>
                            </td>
                            <td>{{ resourceLabel(entry.resource) }}</td>
                            <td data-audit-record>
                                <NuxtLink v-if="entry.linked" :to="recordLink(entry)">{{ entry.recordId }}</NuxtLink>
                                <span v-else :title="resourceOf(entry.resource) ? t('audit.recordGone') : undefined">{{ entry.recordId }}</span>
                            </td>
                            <td><v-chip size="x-small" variant="tonal" label data-audit-event>{{ entry.event }}</v-chip></td>
                            <td>
                                <v-chip v-if="entry.origin" size="x-small" variant="tonal" :data-audit-origin="entry.origin">{{ auditOrigin(entry.origin) }}</v-chip>
                            </td>
                            <td class="text-medium-emphasis">{{ changed(entry) }}</td>
                        </tr>
                        <tr v-if="open.has(entry.id)" :data-audit-detail="entry.id">
                            <td />
                            <td colspan="7" class="py-2">
                                <VxAuditChanges :entry="entry" :resource="resourceOf(entry.resource)" />
                            </td>
                        </tr>
                    </template>
                </tbody>
            </v-table>

            <div v-else-if="loaded" class="d-flex flex-column ga-3" data-audit-layout="cards">
                <v-card v-for="entry in rows" :key="entry.id" variant="outlined" :data-audit-entry="entry.id">
                    <v-card-text>
                        <div class="d-flex align-center flex-wrap ga-2 mb-1">
                            <v-chip size="x-small" variant="tonal" label data-audit-event>{{ entry.event }}</v-chip>
                            <v-chip v-if="entry.origin" size="x-small" variant="tonal" :data-audit-origin="entry.origin">{{ auditOrigin(entry.origin) }}</v-chip>
                            <span class="text-medium-emphasis text-caption">{{ formatDateTime(entry.createdAt) }}</span>
                        </div>
                        <div class="text-body-2">
                            {{ resourceLabel(entry.resource) }}
                            <NuxtLink v-if="entry.linked" :to="recordLink(entry)" data-audit-record>#{{ entry.recordId }}</NuxtLink>
                            <span v-else data-audit-record>#{{ entry.recordId }}</span>
                        </div>
                        <div class="text-body-2" data-audit-actor>
                            {{ auditActor(entry) }}
                            <span v-if="entry.impersonatorId" class="text-medium-emphasis">{{ t('record.audit.impersonatedBy', { impersonator: auditImpersonator(entry) }) }}</span>
                        </div>
                        <v-btn
                            size="small"
                            variant="text"
                            class="px-0 mt-1"
                            :prepend-icon="open.has(entry.id) ? 'mdi-chevron-up' : 'mdi-chevron-down'"
                            :aria-expanded="open.has(entry.id)"
                            data-audit-toggle
                            @click="toggle(entry.id)"
                        >{{ open.has(entry.id) ? t('audit.hideChanges') : t('audit.showChanges') }}</v-btn>
                        <VxAuditChanges v-if="open.has(entry.id)" :entry="entry" :resource="resourceOf(entry.resource)" class="mt-2" />
                    </v-card-text>
                </v-card>
            </div>

            <div v-if="nextCursor !== null && loaded" class="d-flex justify-center mt-4">
                <v-btn variant="tonal" :loading="loading" data-audit-more @click="load(true)">{{ t('audit.loadMore') }}</v-btn>
            </div>
        </template>
    </div>
</template>
