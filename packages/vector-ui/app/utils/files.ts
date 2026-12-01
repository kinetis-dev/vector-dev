/**
 * A file's bytes as a `data:` URL, for an <img>. The hosted shell's strict
 * Content Security Policy admits `data:` images (`img-src 'self' data: https:`)
 * but not `blob:` ones, so every image the admin fetches with its credentials
 * is shown this way; a download may still use a blob link.
 */
export function dataUrl(blob: Blob): Promise<string> {
    return new Promise((resolve, reject) => {
        const reader = new FileReader()
        reader.onload = () => {
            if (typeof reader.result === 'string') resolve(reader.result)
            else reject(new Error('The file was not read as a data URL'))
        }
        reader.onerror = () => reject(reader.error ?? new Error('The file could not be read'))
        reader.readAsDataURL(blob)
    })
}

/**
 * The file name a Content-Disposition header gives: the UTF-8 one
 * (`filename*=UTF-8''…`) when there is one, else the quoted ASCII
 * fallback with its quoted-pairs (`\"`, `\\`) read back. Undefined when
 * the header names none.
 */
export function filenameOf(disposition: string | null): string | undefined {
    const encoded = disposition?.match(/filename\*=UTF-8''([^;\s]+)/i)?.[1]

    if (encoded !== undefined) {
        try {
            return decodeURIComponent(encoded)
        } catch {
            // a malformed encoding: the ASCII fallback below
        }
    }

    return disposition?.match(/filename="((?:[^"\\]|\\.)*)"/)?.[1]?.replace(/\\(.)/g, '$1')
}

/** Hands a blob to the browser as a download named $filename. */
export function saveBlob(blob: Blob, filename: string): void {
    if (!import.meta.client) return

    const url = URL.createObjectURL(blob)
    const link = document.createElement('a')
    link.href = url
    link.download = filename
    document.body.appendChild(link)
    link.click()
    link.remove()
    setTimeout(() => URL.revokeObjectURL(url), 1000)
}
