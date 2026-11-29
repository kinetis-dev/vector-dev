<script setup lang="ts">
import type { VectorAuditEntry, VectorField, VectorResource } from '#vector/app/types/vector'

// What one audit entry changed, field by field: every value on a create,
// the earlier and the later value otherwise. Each value is drawn by its
// field's own cell, as the list and the record page draw it; a field the
// resource no longer has, or an entry of no resource, shows its value as
// text. Shared by a record's audit and the audit page.
const props = defineProps<{ entry: Pick<VectorAuditEntry, 'event' | 'changes'>, resource: VectorResource | null }>()
const { t } = useVectorT()

type Side = 'from' | 'to' | 'value'

const whole = computed(() => props.entry.event === 'create')
const names = computed(() => Object.keys(props.entry.changes))
const fieldOf = (name: string): VectorField | null => props.resource?.fields.find(f => f.name === name) ?? null

/** One value of a field, as the entry recorded it. */
function value(name: string, side: Side): unknown {
    const change = (props.entry.changes as Record<string, unknown>)[name]
    if (side === 'value') return change
    return change && typeof change === 'object' && side in change ? (change as Record<string, unknown>)[side] : null
}

/** A side of the entry as a record, so a cell that reads another field (a money field's currency) finds it. */
function record(side: Side): Record<string, unknown> {
    return Object.fromEntries(names.value.map(name => [name, value(name, side)]))
}

const absent = (v: unknown) => v === null || v === undefined

/**
 * Field types whose value no cell draws here: a to-many relation, whose
 * entry (an attach or a detach) records the related ids rather than the
 * count its cell shows, and a file or an image, whose cell reads the
 * stored document through the record it belongs to, not the value the
 * entry recorded.
 */
const UNCELLED = ['hasMany', 'manyToMany', 'file', 'image']

/** Whether a field's value is drawn by its cell: not for a field the resource does not publish, nor for an UNCELLED type. */
const celled = (name: string) => props.resource !== null && fieldOf(name) !== null && !UNCELLED.includes(fieldOf(name)!.type)

/** A value no cell draws: a list of ids joined, anything else as displayValue() writes it. */
const text = (v: unknown) => (Array.isArray(v) && v.every(id => typeof id !== 'object') ? v.join(', ') : displayValue(v))
</script>

<template>
    <ul v-if="names.length" class="vx-audit-changes text-body-2 ps-0">
        <li v-for="name in names" :key="name" class="d-flex flex-wrap align-center ga-1 mb-1" :data-audit-field="name">
            <span class="text-medium-emphasis">{{ fieldOf(name)?.label ?? name }}:</span>
            <template v-for="side in (whole ? ['value'] : ['from', 'to']) as Side[]" :key="side">
                <span v-if="side === 'to'" aria-hidden="true">→</span>
                <span :data-audit-side="side">
                    <span v-if="absent(value(name, side))" class="text-disabled">{{ t('common.none') }}</span>
                    <VxCell v-else-if="celled(name)" :field="fieldOf(name)!" :value="value(name, side)" :record="record(side)" :resource="resource!" context="index" />
                    <span v-else>{{ text(value(name, side)) }}</span>
                </span>
            </template>
        </li>
    </ul>
    <p v-else class="text-medium-emphasis text-body-2 mb-0">{{ t('record.audit.noChanges') }}</p>
</template>

<style scoped>
.vx-audit-changes {
    list-style: none;
}
</style>
