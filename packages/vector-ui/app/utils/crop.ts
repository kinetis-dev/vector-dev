/**
 * The geometry of the image cropper: a crop box in the image's own
 * (natural) pixels, kept inside the image and, when a ratio is set, at
 * that width / height ratio.
 */
export interface CropBox {
    x: number
    y: number
    width: number
    height: number
}

export type CropCorner = 'nw' | 'ne' | 'sw' | 'se'

/** The media types the cropper draws back in their own format; any other (gif, avif) uploads uncropped. */
export const CROPPABLE_TYPES = ['image/png', 'image/jpeg', 'image/webp'] as const

export function croppable(type: string): boolean {
    return (CROPPABLE_TYPES as readonly string[]).includes(type)
}

const clamp = (value: number, min: number, max: number) => Math.min(Math.max(value, min), max)

// the largest term ratioLabel writes as W:H, and how close (relative) the fraction must be
const LABEL_MAX_TERM = 32
const LABEL_TOLERANCE = 0.001

/**
 * A ratio as people write it: the fraction W:H with the smallest terms
 * (up to 32) that matches it within 0.1%, such as 1:1, 4:3, 16:9 or
 * 9:16, or else the number to two decimals. A free crop (null) has no
 * ratio to write; the cropper labels it itself.
 */
export function ratioLabel(ratio: number): string {
    if (!Number.isFinite(ratio) || ratio <= 0) return String(ratio)

    for (let height = 1; height <= LABEL_MAX_TERM; height++) {
        const width = Math.round(ratio * height)
        if (width >= 1 && width <= LABEL_MAX_TERM && Math.abs(width / height - ratio) <= ratio * LABEL_TOLERANCE) return `${width}:${height}`
    }

    return String(Number(ratio.toFixed(2)))
}

/** The largest box at the ratio, centred; the whole image when the crop is free. */
export function initialBox(imageWidth: number, imageHeight: number, ratio: number | null): CropBox {
    if (ratio === null) return { x: 0, y: 0, width: imageWidth, height: imageHeight }

    const width = Math.min(imageWidth, imageHeight * ratio)
    const height = width / ratio

    return { x: (imageWidth - width) / 2, y: (imageHeight - height) / 2, width, height }
}

/** The box moved by (dx, dy), stopped at the image's edges. */
export function moveBox(box: CropBox, dx: number, dy: number, imageWidth: number, imageHeight: number): CropBox {
    return { ...box, x: clamp(box.x + dx, 0, imageWidth - box.width), y: clamp(box.y + dy, 0, imageHeight - box.height) }
}

/** What a resize keeps to: the image's size, the box's ratio (null for free), and the smallest side. */
export interface ResizeLimits {
    imageWidth: number
    imageHeight: number
    ratio: number | null
    minSize: number
}

/**
 * The box with one corner dragged by (dx, dy) while the opposite corner
 * stays put. It keeps the ratio when one is set (following whichever
 * side the pointer moved further), stays inside the image, and no side
 * shrinks below minSize.
 */
export function resizeBox(box: CropBox, corner: CropCorner, dx: number, dy: number, { imageWidth, imageHeight, ratio, minSize }: ResizeLimits): CropBox {
    const east = corner === 'ne' || corner === 'se'
    const south = corner === 'sw' || corner === 'se'
    const anchorX = east ? box.x : box.x + box.width
    const anchorY = south ? box.y : box.y + box.height
    const maxWidth = east ? imageWidth - anchorX : anchorX
    const maxHeight = south ? imageHeight - anchorY : anchorY
    let width = box.width + (east ? dx : -dx)
    let height = box.height + (south ? dy : -dy)

    if (ratio === null) {
        width = clamp(width, Math.min(minSize, maxWidth), maxWidth)
        height = clamp(height, Math.min(minSize, maxHeight), maxHeight)
    } else {
        const minWidth = ratio >= 1 ? minSize * ratio : minSize
        const fit = Math.min(maxWidth, maxHeight * ratio)
        // the width follows the pointer's larger movement, the vertical one weighed by the ratio
        const driven = Math.abs(dx) >= Math.abs(dy) * ratio ? width : height * ratio
        width = clamp(driven, Math.min(minWidth, fit), fit)
        height = width / ratio
    }

    return { x: east ? anchorX : anchorX - width, y: south ? anchorY : anchorY - height, width, height }
}

/** The box in whole pixels, at least one wide and high and inside the image, as a canvas draws it. */
export function pixelBox(box: CropBox, imageWidth: number, imageHeight: number): CropBox {
    const x = clamp(Math.round(box.x), 0, imageWidth - 1)
    const y = clamp(Math.round(box.y), 0, imageHeight - 1)

    return { x, y, width: clamp(Math.round(box.width), 1, imageWidth - x), height: clamp(Math.round(box.height), 1, imageHeight - y) }
}

/** An image element for a `data:` URL, once its pixels are decoded. */
export function loadImage(src: string): Promise<HTMLImageElement> {
    return new Promise((resolve, reject) => {
        const image = new Image()
        image.onload = () => resolve(image)
        image.onerror = () => reject(new Error('The image could not be read'))
        image.src = src
    })
}

/**
 * The box of the image drawn at its natural resolution and encoded in
 * the given media type (jpeg and webp at quality 0.92), as a File under
 * the original name.
 */
export function cropToFile(image: HTMLImageElement, box: CropBox, type: string, name: string): Promise<File> {
    const area = pixelBox(box, image.naturalWidth, image.naturalHeight)
    const canvas = document.createElement('canvas')
    canvas.width = area.width
    canvas.height = area.height
    const context = canvas.getContext('2d')
    if (!context) return Promise.reject(new Error('The browser cannot draw the image'))
    context.drawImage(image, area.x, area.y, area.width, area.height, 0, 0, area.width, area.height)

    return new Promise((resolve, reject) => {
        canvas.toBlob((blob) => {
            if (blob) resolve(new File([blob], name, { type }))
            else reject(new Error('The browser could not encode the image'))
        }, type, 0.92)
    })
}
