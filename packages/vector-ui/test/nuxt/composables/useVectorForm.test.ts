import { describe, expect, it } from 'vitest'
import { applyViolations, initialValue } from '#vector/app/composables/useVectorForm'
import { field } from '../fixtures'

describe('initialValue', () => {
    it('is the field default when it has one', () => {
        expect(initialValue(field({ name: 'status', type: 'select', hasDefault: true, default: 'draft' }))).toBe('draft')
        expect(initialValue(field({ name: 'isFeatured', type: 'boolean', hasDefault: true, default: true }))).toBe(true)
    })

    it('is the type\'s empty value otherwise', () => {
        expect(initialValue(field({ name: 'isFeatured', type: 'boolean' }))).toBe(false)
        expect(initialValue(field({ name: 'tags', type: 'manyToMany' }))).toEqual([])
        expect(initialValue(field({ name: 'name' }))).toBeNull()
    })

    it('is every flag of a flag group, off unless its default turns it on', () => {
        const options = [{ value: 'email', label: 'Email', color: null }, { value: 'sms', label: 'SMS', color: null }]

        expect(initialValue(field({ name: 'notify', type: 'booleanGroup', nullable: false, options }))).toEqual({ email: false, sms: false })
        expect(initialValue(field({ name: 'notify', type: 'booleanGroup', nullable: false, options, hasDefault: true, default: { sms: true, gone: true } }))).toEqual({ email: false, sms: true })
        expect(initialValue(field({ name: 'notify', type: 'booleanGroup', nullable: true, options, hasDefault: true, default: { email: true } }))).toEqual({ email: true, sms: false })
    })

    it('is both ends of a date range, empty, which bulk edit and an action dialog start from', () => {
        const promotion = field({ name: 'promotion', type: 'dateRange', range: { kind: 'date', from: 'promotionStartsOn', to: 'promotionEndsOn' } })

        expect(initialValue(promotion)).toEqual({ from: null, to: null })
        // a fresh object each time: two forms never share one
        expect(initialValue(promotion)).not.toBe(initialValue(promotion))
        expect(initialValue({ ...promotion, hasDefault: true, default: { from: '2026-12-01', to: '2026-12-24' } })).toEqual({ from: '2026-12-01', to: '2026-12-24' })
    })

    it('is null for a nullable flag group without a default', () => {
        const options = [{ value: 'email', label: 'Email', color: null }]

        expect(initialValue(field({ name: 'notify', type: 'booleanGroup', nullable: true, options }))).toBeNull()
    })
})

describe('applyViolations', () => {
    it('shows a date range\'s refusal on the range, in the UI\'s language', () => {
        const errors: Record<string, string[]> = {}

        applyViolations({ status: 422, data: { errors: [{ path: ['promotion', 'to'], message: 'must not be before the start of the range.', code: 'range_reversed' }] } }, { promotion: { from: '2026-12-02', to: '2026-12-01' } }, errors)

        expect(errors).toEqual({ promotion: ['The end must not be before the start'] })
    })

    const unprocessable = (errors: { path: (string | number)[], message: string }[]) => ({ status: 422, data: { errors } })

    it('puts each violation on the field it names, capitalised', () => {
        const errors: Record<string, string[]> = {}

        const general = applyViolations(unprocessable([
            { path: ['name'], message: 'this value is too long.' },
            { path: ['name'], message: 'this value is already used.' },
            { path: ['color'], message: 'this value should not be blank.' },
        ]), { name: 'x', color: '' }, errors)

        expect(general).toBeNull()
        expect(errors).toEqual({
            name: ['This value is too long.', 'This value is already used.'],
            color: ['This value should not be blank.'],
        })
    })

    it('returns a violation that names no field of the form', () => {
        const errors: Record<string, string[]> = {}

        expect(applyViolations(unprocessable([{ path: [], message: 'The record changed meanwhile.' }]), { name: 'x' }, errors)).toBe('The record changed meanwhile.')
        expect(applyViolations(unprocessable([{ path: ['secret'], message: 'Nope.' }]), { name: 'x' }, errors)).toBe('Nope.')
        expect(errors).toEqual({})
    })

    it('shows a violation inside a field\'s value on that field: its inputs take no deeper key', () => {
        const errors: Record<string, string[]> = {}

        expect(applyViolations(unprocessable([{ path: ['tags', 2], message: 'this value is too long.' }, { path: ['options', 'colors', 0, 'hex'], message: 'this value is not valid.' }]), { tags: [], options: {} }, errors)).toBeNull()
        expect(errors).toEqual({ tags: ['This value is too long.'], options: ['This value is not valid.'] })
    })

    it('says the server rejected the request when a 422 carries no violation', () => {
        expect(applyViolations(unprocessable([]), {}, {})).toBe('The server rejected the request.')
    })

    it('reads the status from ofetch\'s statusCode too', () => {
        const errors: Record<string, string[]> = {}
        applyViolations({ statusCode: 422, data: { errors: [{ path: ['name'], message: 'bad' }] } }, { name: '' }, errors)
        expect(errors.name).toEqual(['Bad'])
    })

    it('ignores an entry that is not a violation', () => {
        const errors: Record<string, string[]> = {}

        const general = applyViolations({ status: 422, data: { errors: [
            null,
            'name is bad',
            { message: 'no path' },
            { path: 'name', message: 'path not a list' },
            { path: ['name', { deep: true }], message: 'segment not a name or an index' },
            { path: ['name', 1.5], message: 'segment not an index' },
            { path: ['name'], message: 42 },
            { path: ['name'], message: 'this value is too long.' },
        ] } }, { name: 'x' }, errors)

        expect(general).toBeNull()
        expect(errors).toEqual({ name: ['This value is too long.'] })
        expect(applyViolations({ status: 422, data: { errors: [{ path: ['name'] }] } }, { name: 'x' }, {})).toBe('The server rejected the request.')
    })

    it('capitalizes a violation shown alone as it does one shown on its field', () => {
        const errors: Record<string, string[]> = {}

        expect(applyViolations({ status: 422, data: { errors: [{ path: ['hidden'], message: 'must be a valid email address.' }] } }, { name: 'x' }, errors)).toBe('Must be a valid email address.')
        expect(errors).toEqual({})
    })

    it('shows any other failure as its message, or that the server rejected it', () => {
        expect(applyViolations({ status: 403, data: { error: 'You may not edit this record.' } }, {}, {})).toBe('You may not edit this record.')
        expect(applyViolations(new Error('Network down'), {}, {})).toBe('The server rejected the request.')
    })
})
