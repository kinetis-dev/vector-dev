import { describe, expect, it } from 'vitest'
import { filenameOf } from '#vector/app/utils/files'

// The file name of a download, as the framework's file responses write
// Content-Disposition: an ASCII fallback, quoted with quoted-pairs, and a
// UTF-8 name beside it when the name is not ASCII.
describe('filenameOf', () => {
    it('prefers the UTF-8 name', () => {
        expect(filenameOf('attachment; filename="___.pdf"; filename*=UTF-8\'\'%D7%93%D7%95%D7%97.pdf')).toBe('דוח.pdf')
    })

    it('reads the quoted-pairs of the ASCII name back', () => {
        expect(filenameOf('attachment; filename="say \\"hi\\" \\\\ there.csv"')).toBe('say "hi" \\ there.csv')
    })

    it('falls back to the ASCII name when the UTF-8 one is malformed', () => {
        expect(filenameOf('attachment; filename="report.csv"; filename*=UTF-8\'\'%E0%A4%A.csv')).toBe('report.csv')
    })

    it('answers undefined when the header names no file', () => {
        expect(filenameOf('attachment')).toBeUndefined()
        expect(filenameOf(null)).toBeUndefined()
    })
})
