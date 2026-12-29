import { describe, expect, it } from 'vitest'
import { idempotencyHeaders, multipartBody, submissionKey } from '#vector/app/utils/internal/idempotency'

const UUID = /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/

describe('submissionKey', () => {
    it('repeats the key while the same thing is sent', () => {
        const submission = submissionKey()
        const key = submission.keyFor({ name: 'Sale' })

        expect(key).toMatch(UUID)
        expect(submission.keyFor({ name: 'Sale' })).toBe(key)
    })

    it('draws a new key for something edited in between', () => {
        const submission = submissionKey()
        const first = submission.keyFor({ name: 'Sale' })

        expect(submission.keyFor({ name: 'Sales' })).not.toBe(first)
    })

    it('draws a new key once the submission is done', () => {
        const submission = submissionKey()
        const first = submission.keyFor({ name: 'Sale' })
        submission.done()

        expect(submission.keyFor({ name: 'Sale' })).not.toBe(first)
    })

    it('keeps the keys of two forms apart', () => {
        expect(submissionKey().keyFor({ name: 'Sale' })).not.toBe(submissionKey().keyFor({ name: 'Sale' }))
    })
})

describe('idempotencyHeaders', () => {
    it('sends the key as one quoted Structured Field string', () => {
        expect(idempotencyHeaders('8e03978e-40d5-43e8-bc93-6894a57f9324')).toEqual({ 'Idempotency-Key': '"8e03978e-40d5-43e8-bc93-6894a57f9324"' })
    })

    it('sends nothing without a key', () => {
        expect(idempotencyHeaders(undefined)).toEqual({})
    })
})

describe('multipartBody', () => {
    const key = '8e03978e-40d5-43e8-bc93-6894a57f9324'
    const file = () => new File(['sku,name\nA-1,Mug\n'], 'my "list".csv', { type: 'text/csv' })

    it('writes the same bytes for the same fields and key', async () => {
        const first = multipartBody(key, [['file', file()], ['mode', 'create']])
        const again = multipartBody(key, [['file', file()], ['mode', 'create']])

        expect(first.contentType).toBe(`multipart/form-data; boundary=vector-${key}`)
        expect(again.contentType).toBe(first.contentType)
        expect(await again.body.text()).toBe(await first.body.text())
    })

    it('writes each field as RFC 7578 has it, a file with its escaped name and type', async () => {
        const { body } = multipartBody(key, [['file', file()], ['mode', 'upsert']])
        const boundary = `--vector-${key}`

        expect(await body.text()).toBe([
            boundary,
            'Content-Disposition: form-data; name="file"; filename="my %22list%22.csv"',
            'Content-Type: text/csv',
            '',
            'sku,name\nA-1,Mug\n',
            boundary,
            'Content-Disposition: form-data; name="mode"',
            '',
            'upsert',
            `${boundary}--`,
            '',
        ].join('\r\n'))
    })
})
