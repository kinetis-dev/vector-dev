// A new record's starting values from the create page's URL: the board's
// "+" names the column's value, the calendar the day or slot clicked.
// Nested under utils/ so Nuxt does not auto-import them: they are not
// part of the layer's public API.
import type { VectorField, VectorResource } from '#vector/app/types/vector'
import { isDay } from '#vector/app/utils/internal/listModes'

/** The field types a URL may give a starting value: a single select, a date and a datetime. */
const PREFILLABLE = new Set(['select', 'date', 'datetime'])

const KEY = /^prefill\[([^\]]+)\]$/

/** The create page's query that starts a new record with $values: `prefill[field]=value`. */
export function prefillQuery(values: Record<string, string | number>): Record<string, string> {
    return Object.fromEntries(Object.entries(values).map(([name, value]) => [`prefill[${name}]`, String(value)]))
}

/** A field's starting value from text, as the form holds it; undefined when the text is not one of its values. */
function valueFor(field: VectorField, text: string): unknown {
    if (field.type === 'select') {
        if (field.multiple) return undefined
        return field.options?.find(o => String(o.value) === text)?.value
    }

    if (field.type === 'date') return isDay(text) ? text : undefined

    const moment = new Date(text)

    return /^\d{4}-\d{2}-\d{2}T/.test(text) && !Number.isNaN(moment.getTime()) ? moment.toISOString() : undefined
}

/**
 * The starting values a create page's query names, held to the
 * descriptor: only fields this user may write on create, of a type a URL
 * can carry, with a value that field accepts. Anything else is dropped.
 */
export function prefillFrom(query: Record<string, unknown>, resource: VectorResource, editable: (field: VectorField, operation: 'create') => boolean): Record<string, unknown> {
    const values: Record<string, unknown> = {}

    for (const [key, raw] of Object.entries(query)) {
        const name = KEY.exec(key)?.[1]
        const field = name ? resource.fields.find(f => f.name === name) : undefined
        const text = Array.isArray(raw) ? raw[0] : raw
        if (!field || typeof text !== 'string' || !PREFILLABLE.has(field.type) || !editable(field, 'create')) continue

        const value = valueFor(field, text)
        if (value !== undefined) values[field.name] = value
    }

    return values
}
