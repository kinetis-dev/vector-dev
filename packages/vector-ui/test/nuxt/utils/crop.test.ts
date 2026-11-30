import { describe, expect, it } from 'vitest'
import { croppable, initialBox, moveBox, pixelBox, ratioLabel, resizeBox } from '#vector/app/utils/crop'

describe('ratioLabel', () => {
    it('writes a ratio as the closest simple fraction', () => {
        expect(ratioLabel(1)).toBe('1:1')
        expect(ratioLabel(4 / 3)).toBe('4:3')
        expect(ratioLabel(1.3333)).toBe('4:3')
        expect(ratioLabel(16 / 9)).toBe('16:9')
        expect(ratioLabel(1.7777)).toBe('16:9')
        expect(ratioLabel(0.5625)).toBe('9:16')
        expect(ratioLabel(0.75)).toBe('3:4')
        expect(ratioLabel(2)).toBe('2:1')
        expect(ratioLabel(3 / 2)).toBe('3:2')
        expect(ratioLabel(21 / 9)).toBe('7:3')
    })

    it('falls back to a short decimal when no fraction with small terms is close', () => {
        expect(ratioLabel((1 + Math.sqrt(5)) / 2)).toBe('1.62')
        expect(ratioLabel(1.85)).toBe('1.85')
        expect(ratioLabel(2.39)).toBe('2.39')
        expect(ratioLabel(100)).toBe('100')
        expect(ratioLabel(0.01)).toBe('0.01')
    })
})

describe('crop geometry', () => {
    it('starts with the whole image when free, and with the largest centred box at a ratio', () => {
        expect(initialBox(800, 600, null)).toEqual({ x: 0, y: 0, width: 800, height: 600 })
        expect(initialBox(800, 600, 1)).toEqual({ x: 100, y: 0, width: 600, height: 600 })
        expect(initialBox(800, 600, 16 / 9)).toEqual({ x: 0, y: 75, width: 800, height: 450 })
        expect(initialBox(300, 900, 2)).toEqual({ x: 0, y: 375, width: 300, height: 150 })
    })

    it('moves the box but stops it at the image edges', () => {
        const box = { x: 100, y: 100, width: 200, height: 100 }
        expect(moveBox(box, 50, -20, 800, 600)).toEqual({ x: 150, y: 80, width: 200, height: 100 })
        expect(moveBox(box, -500, 900, 800, 600)).toEqual({ x: 0, y: 500, width: 200, height: 100 })
        expect(moveBox(box, 900, -900, 800, 600)).toEqual({ x: 600, y: 0, width: 200, height: 100 })
    })

    it('resizes a free box from a corner, keeping the opposite corner and the image edges', () => {
        const box = { x: 100, y: 100, width: 200, height: 100 }
        expect(resizeBox(box, 'se', 50, 30, { imageWidth: 800, imageHeight: 600, ratio: null, minSize: 10 })).toEqual({ x: 100, y: 100, width: 250, height: 130 })
        expect(resizeBox(box, 'nw', -50, 20, { imageWidth: 800, imageHeight: 600, ratio: null, minSize: 10 })).toEqual({ x: 50, y: 120, width: 250, height: 80 })
        // dragged past the image: stopped at its edges
        expect(resizeBox(box, 'se', 9000, 9000, { imageWidth: 800, imageHeight: 600, ratio: null, minSize: 10 })).toEqual({ x: 100, y: 100, width: 700, height: 500 })
        expect(resizeBox(box, 'nw', -9000, -9000, { imageWidth: 800, imageHeight: 600, ratio: null, minSize: 10 })).toEqual({ x: 0, y: 0, width: 300, height: 200 })
        // dragged past the opposite corner: stopped at the smallest size
        expect(resizeBox(box, 'ne', -500, 500, { imageWidth: 800, imageHeight: 600, ratio: null, minSize: 10 })).toEqual({ x: 100, y: 190, width: 10, height: 10 })
    })

    it('keeps the ratio while resizing, following the side the pointer moved further', () => {
        const box = { x: 100, y: 100, width: 200, height: 200 }
        expect(resizeBox(box, 'se', 100, 10, { imageWidth: 800, imageHeight: 600, ratio: 1, minSize: 10 })).toEqual({ x: 100, y: 100, width: 300, height: 300 })
        expect(resizeBox(box, 'se', 10, 100, { imageWidth: 800, imageHeight: 600, ratio: 1, minSize: 10 })).toEqual({ x: 100, y: 100, width: 300, height: 300 })
        expect(resizeBox(box, 'nw', 50, 50, { imageWidth: 800, imageHeight: 600, ratio: 1, minSize: 10 })).toEqual({ x: 150, y: 150, width: 150, height: 150 })

        // the image's bottom edge bounds a square grown from (100, 100)
        expect(resizeBox(box, 'se', 9000, 0, { imageWidth: 800, imageHeight: 600, ratio: 1, minSize: 10 })).toEqual({ x: 100, y: 100, width: 500, height: 500 })

        // a drag along one axis shrinks or grows the box, from any corner
        expect(resizeBox(box, 'se', -50, 0, { imageWidth: 800, imageHeight: 600, ratio: 1, minSize: 10 })).toEqual({ x: 100, y: 100, width: 150, height: 150 })
        expect(resizeBox(box, 'se', 0, -50, { imageWidth: 800, imageHeight: 600, ratio: 1, minSize: 10 })).toEqual({ x: 100, y: 100, width: 150, height: 150 })
        expect(resizeBox(box, 'se', 50, 0, { imageWidth: 800, imageHeight: 600, ratio: 1, minSize: 10 })).toEqual({ x: 100, y: 100, width: 250, height: 250 })
        expect(resizeBox(box, 'se', 0, 50, { imageWidth: 800, imageHeight: 600, ratio: 1, minSize: 10 })).toEqual({ x: 100, y: 100, width: 250, height: 250 })
        expect(resizeBox(box, 'nw', 0, 50, { imageWidth: 800, imageHeight: 600, ratio: 1, minSize: 10 })).toEqual({ x: 150, y: 150, width: 150, height: 150 })
        // a 2:1 box weighs the vertical movement by the ratio
        expect(resizeBox({ x: 100, y: 100, width: 200, height: 100 }, 'se', -30, 20, { imageWidth: 800, imageHeight: 600, ratio: 2, minSize: 10 })).toEqual({ x: 100, y: 100, width: 240, height: 120 })

        // near the image's edges each corner grows only as far as the image allows
        expect(resizeBox({ x: 20, y: 20, width: 200, height: 200 }, 'nw', -100, 0, { imageWidth: 800, imageHeight: 600, ratio: 1, minSize: 10 })).toEqual({ x: 0, y: 0, width: 220, height: 220 })
        expect(resizeBox({ x: 580, y: 20, width: 200, height: 200 }, 'ne', 100, 0, { imageWidth: 800, imageHeight: 600, ratio: 1, minSize: 10 })).toEqual({ x: 580, y: 0, width: 220, height: 220 })
        expect(resizeBox({ x: 20, y: 380, width: 200, height: 200 }, 'sw', 0, 100, { imageWidth: 800, imageHeight: 600, ratio: 1, minSize: 10 })).toEqual({ x: 0, y: 380, width: 220, height: 220 })

        const wide = resizeBox({ x: 0, y: 0, width: 160, height: 90 }, 'se', 9000, 9000, { imageWidth: 800, imageHeight: 600, ratio: 16 / 9, minSize: 10 })
        expect(wide.width).toBe(800)
        expect(wide.width / wide.height).toBeCloseTo(16 / 9)
        const small = resizeBox({ x: 0, y: 0, width: 160, height: 90 }, 'se', -9000, -9000, { imageWidth: 800, imageHeight: 600, ratio: 16 / 9, minSize: 10 })
        expect(small.height).toBeCloseTo(10)
        expect(small.width / small.height).toBeCloseTo(16 / 9)
    })

    it('rounds the box to whole pixels inside the image for the canvas', () => {
        expect(pixelBox({ x: 0.4, y: 74.6, width: 799.7, height: 450.2 }, 800, 600)).toEqual({ x: 0, y: 75, width: 800, height: 450 })
        expect(pixelBox({ x: 799.9, y: 0, width: 0.2, height: 600 }, 800, 600)).toEqual({ x: 799, y: 0, width: 1, height: 600 })
    })

    it('crops png, jpeg and webp only', () => {
        expect(['image/png', 'image/jpeg', 'image/webp', 'image/gif', 'image/avif', 'application/pdf'].map(croppable)).toEqual([true, true, true, false, false, false])
    })
})
