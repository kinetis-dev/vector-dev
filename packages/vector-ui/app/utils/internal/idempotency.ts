// The Idempotency-Key a submission sends. Nested under utils/ so Nuxt
// does not auto-import it: it is not part of the layer's public API.

/**
 * The key of one form's or dialog's submissions. keyFor() answers the
 * same random UUID for as long as what is sent stays the same, so sending
 * a submission again (after a dropped connection, say) repeats its key
 * and the API answers what the first attempt did instead of running it
 * twice; anything edited in between is a new submission with a new key,
 * since the API refuses a used key sent with another body. done() ends
 * the submission once its answer arrived, so the next one draws a new key.
 */
export function submissionKey() {
    let current: { key: string, sent: string } | null = null

    return {
        keyFor(sent: unknown): string {
            const identity = JSON.stringify(sent) ?? ''

            if (current === null || current.sent !== identity) {
                current = { key: crypto.randomUUID(), sent: identity }
            }

            return current.key
        },
        done(): void {
            current = null
        },
    }
}

/** The header carrying a key, as the API reads it: one quoted Structured Field string. */
export function idempotencyHeaders(key: string | undefined): Record<string, string> {
    return key === undefined ? {} : { 'Idempotency-Key': `"${key}"` }
}

/**
 * A multipart/form-data body whose bytes depend on its fields and the
 * key alone. The API compares a repeated request byte for byte, and a
 * FormData body draws a new boundary on every send, so a submission sent
 * again carries this body instead, its boundary drawn from the key.
 */
export function multipartBody(key: string, fields: [name: string, value: string | File][]): { body: Blob, contentType: string } {
    const boundary = `vector-${key.replace(/[^0-9A-Za-z-]/g, '')}`
    const parts: BlobPart[] = []

    for (const [name, value] of fields) {
        parts.push(`--${boundary}\r\nContent-Disposition: form-data; name="${escaped(name)}"`)

        if (typeof value === 'string') {
            parts.push('\r\n\r\n', value, '\r\n')
        } else {
            parts.push(`; filename="${escaped(value.name)}"\r\nContent-Type: ${value.type || 'application/octet-stream'}\r\n\r\n`, value, '\r\n')
        }
    }

    parts.push(`--${boundary}--\r\n`)
    const contentType = `multipart/form-data; boundary=${boundary}`

    return { body: new Blob(parts, { type: contentType }), contentType }
}

/** A name or file name inside a quoted header parameter, escaped as browsers escape it. */
function escaped(value: string): string {
    return value.replace(/\r/g, '%0D').replace(/\n/g, '%0A').replace(/"/g, '%22')
}
