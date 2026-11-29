<script setup lang="ts">
import { useDisplay } from 'vuetify'
import type { VectorListMode } from '#vector/app/types/vector'
import { listModesOf, locationFrom, locationQuery, type VectorListLocation } from '#vector/app/utils/internal/listModes'

// The list's mode, calendar grid and day live in the URL, so a link or a
// reload opens the list as it was: a new query must not remount the page.
definePageMeta({ layout: 'vector', middleware: 'vector-auth', key: route => route.path })

const route = useRoute()
const router = useRouter()
const { load, resource: find } = useVectorSchema()
await load()

const { t, noun } = useVectorT()
const appConfig = useAppConfig()
const { smAndDown } = useDisplay()
const slug = computed(() => String(route.params.resource))
const resource = computed(() => find(slug.value))

const modes = computed(() => resource.value ? listModesOf(resource.value) : [])
const location = computed(() => locationFrom(route.query, resource.value!, smAndDown.value))
const MODE_ICONS: Record<VectorListMode, string> = { table: 'mdi-table', calendar: 'mdi-calendar-month-outline', board: 'mdi-view-column-outline' }

/** Moves the list to $next, keeping any other query parameter; a new mode is a new history entry, a new day or grid is not. */
function relocate(next: VectorListLocation) {
    const rest = Object.fromEntries(Object.entries(route.query).filter(([key]) => !['view', 'calendar', 'date'].includes(key)))
    const to = { query: { ...rest, ...locationQuery(next) } }
    const navigation = next.mode === location.value.mode ? router.replace(to) : router.push(to)
    navigation.catch(() => undefined)
}

useHead({ title: () => resource.value?.label ?? '' })
</script>

<template>
    <div v-if="resource">
        <div class="d-flex align-center flex-wrap ga-2 mb-4">
            <v-icon v-if="resource.icon" :icon="resource.icon" class="me-1" />
            <h1 class="text-h4">{{ resource.label }}</h1>
            <v-spacer />
            <v-btn-toggle
                v-if="modes.length > 1"
                :model-value="location.mode"
                mandatory
                divided
                variant="outlined"
                density="compact"
                :aria-label="t('list.modes.label')"
                @update:model-value="(mode: VectorListMode) => relocate({ ...location, mode })"
            >
                <v-btn v-for="mode in modes" :key="mode" :value="mode" :aria-label="t(`list.modes.${mode}`)">
                    <v-icon :icon="MODE_ICONS[mode]" :start="!smAndDown" />
                    <span v-if="!smAndDown">{{ t(`list.modes.${mode}`) }}</span>
                </v-btn>
            </v-btn-toggle>
            <v-btn v-if="resource.permissions.create" :to="`${appConfig.vector.basePath}/r/${resource.slug}/create`" prepend-icon="mdi-plus" color="primary">
                {{ t('list.page.create', { noun: noun(resource.labelSingular) }) }}
            </v-btn>
        </div>
        <VxResourceTable :key="resource.slug" :resource="resource" :location="location" @update:location="relocate" />
    </div>
    <v-empty-state v-else icon="mdi-help-circle-outline" :title="t('list.page.unknown')" :text="t('list.page.unknownText', { slug })" />
</template>
