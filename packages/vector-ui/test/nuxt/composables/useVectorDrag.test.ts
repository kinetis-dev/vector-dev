import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { effectScope } from 'vue'
import { useVectorDrag } from '#vector/app/composables/useVectorDrag'

// The shared drag of the board and the calendar: a mouse drags once it
// moves, a touch only after a long press (a quick swipe scrolls), Escape
// cancels, the release drops on the target under it, and the keyboard
// picks up, steps and drops without a pointer.

function pointer(type: string, x: number, y: number, pointerType = 'mouse') {
    return new PointerEvent(type, { clientX: x, clientY: y, pointerId: 1, pointerType, button: 0, bubbles: true, cancelable: true })
}

describe('useVectorDrag', () => {
    let element: HTMLElement
    let scope: ReturnType<typeof effectScope>

    beforeEach(() => {
        vi.useFakeTimers()
        element = document.createElement('div')
        element.textContent = 'Card'
        document.body.appendChild(element)
        scope = effectScope()
    })

    afterEach(() => {
        scope.stop()
        element.remove()
        // a drop's click guard comes off on the next tick
        vi.runAllTimers()
        vi.useRealTimers()
    })

    /** A drag whose targets are columns 100 pixels wide: x 0-99 is column 0, 100-199 column 1. */
    function setup(enabled = true) {
        const drop = vi.fn()
        const drag = scope.run(() => useVectorDrag<string, number>({
            enabled: () => enabled,
            hitTest: x => x >= 0 && x < 300 ? Math.floor(x / 100) : null,
            drop,
            step: (column, direction) => direction === 'right' ? column + 1 : direction === 'left' ? column - 1 : null,
        }))!

        return { drag, drop }
    }

    it('drags with a mouse once it moves, follows with a ghost and drops on the target under the release', () => {
        const { drag, drop } = setup()
        drag.press(pointer('pointerdown', 10, 10), 'card', element)
        expect(drag.dragging.value).toBeNull()

        window.dispatchEvent(pointer('pointermove', 12, 11))
        expect(drag.dragging.value, 'a few pixels are still a click').toBeNull()

        window.dispatchEvent(pointer('pointermove', 150, 20))
        expect(drag.dragging.value).toBe('card')
        expect(drag.target.value).toBe(1)
        expect(document.querySelector('.vx-drag-ghost')).not.toBeNull()

        window.dispatchEvent(pointer('pointermove', 250, 20))
        window.dispatchEvent(pointer('pointerup', 0, 0))
        expect(drop, 'where it last moved: a touch\'s release may carry no position').toHaveBeenCalledWith('card', 2)
        expect(drag.dragging.value).toBeNull()
        expect(document.querySelector('.vx-drag-ghost')).toBeNull()
    })

    it('swallows the click a drag\'s release makes, and leaves a plain click alone', () => {
        const { drag } = setup()
        const clicked = vi.fn()
        element.addEventListener('click', clicked)

        drag.press(pointer('pointerdown', 10, 10), 'card', element)
        window.dispatchEvent(pointer('pointerup', 10, 10))
        element.click()
        expect(clicked).toHaveBeenCalledTimes(1)

        drag.press(pointer('pointerdown', 10, 10), 'card', element)
        window.dispatchEvent(pointer('pointermove', 150, 10))
        window.dispatchEvent(pointer('pointerup', 150, 10))
        element.click()
        expect(clicked).toHaveBeenCalledTimes(1)
    })

    it('starts a touch drag only after a long press, and lets a moving touch scroll', () => {
        const { drag, drop } = setup()

        // a swipe: the touch moves before the long press, so it scrolls
        drag.press(pointer('pointerdown', 10, 10, 'touch'), 'card', element)
        window.dispatchEvent(pointer('pointermove', 10, 60, 'touch'))
        vi.advanceTimersByTime(500)
        expect(drag.dragging.value).toBeNull()

        // a long press: resting, then the drag starts and the touch moves it
        drag.press(pointer('pointerdown', 10, 10, 'touch'), 'card', element)
        vi.advanceTimersByTime(200)
        expect(drag.dragging.value).toBeNull()
        vi.advanceTimersByTime(200)
        expect(drag.dragging.value).toBe('card')

        const touchmove = new Event('touchmove', { cancelable: true })
        window.dispatchEvent(touchmove)
        expect(touchmove.defaultPrevented, 'the page does not scroll under a drag').toBe(true)

        window.dispatchEvent(pointer('pointermove', 120, 10, 'touch'))
        window.dispatchEvent(pointer('pointerup', 120, 10, 'touch'))
        expect(drop).toHaveBeenCalledWith('card', 1)
    })

    it('cancels on Escape and on a cancelled pointer without dropping', () => {
        const { drag, drop } = setup()
        drag.press(pointer('pointerdown', 10, 10), 'card', element)
        window.dispatchEvent(pointer('pointermove', 150, 10))
        expect(drag.dragging.value).toBe('card')

        window.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }))
        expect(drag.dragging.value).toBeNull()
        window.dispatchEvent(pointer('pointerup', 150, 10))
        expect(drop).not.toHaveBeenCalled()

        drag.press(pointer('pointerdown', 10, 10, 'touch'), 'card', element)
        vi.advanceTimersByTime(400)
        window.dispatchEvent(pointer('pointercancel', 10, 10, 'touch'))
        expect(drag.dragging.value).toBeNull()
        expect(drop).not.toHaveBeenCalled()
    })

    it('drops nothing outside every target', () => {
        const { drag, drop } = setup()
        drag.press(pointer('pointerdown', 10, 10), 'card', element)
        window.dispatchEvent(pointer('pointermove', 500, 10))
        expect(drag.target.value).toBeNull()
        window.dispatchEvent(pointer('pointerup', 500, 10))
        expect(drop).not.toHaveBeenCalled()
    })

    it('does nothing for an item that may not move', () => {
        const { drag } = setup(false)
        drag.press(pointer('pointerdown', 10, 10), 'card', element)
        window.dispatchEvent(pointer('pointermove', 150, 10))
        expect(drag.dragging.value).toBeNull()
        expect(drag.keydown(new KeyboardEvent('keydown', { key: ' ' }), 'card', () => 0)).toBe(false)
    })

    it('picks up with Space, steps with the arrows, drops with Enter and puts back with Escape', () => {
        const { drag, drop } = setup()
        const key = (k: string) => drag.keydown(new KeyboardEvent('keydown', { key: k, cancelable: true }), 'card', () => 0)

        expect(key('ArrowRight'), 'arrows mean nothing before a pick-up').toBe(false)
        expect(key(' ')).toBe(true)
        expect(drag.byKeyboard.value).toBe(true)
        expect(drag.target.value).toBe(0)
        key('ArrowRight')
        key('ArrowRight')
        key('ArrowLeft')
        expect(drag.target.value).toBe(1)
        key('Enter')
        expect(drop).toHaveBeenCalledWith('card', 1)
        expect(drag.dragging.value).toBeNull()

        key(' ')
        key('ArrowRight')
        key('Escape')
        expect(drop).toHaveBeenCalledTimes(1)
        expect(drag.dragging.value).toBeNull()
    })
})
