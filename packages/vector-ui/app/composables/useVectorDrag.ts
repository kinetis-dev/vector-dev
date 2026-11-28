/** A direction the keyboard moves a picked-up item in. */
export type VectorDragStep = 'up' | 'down' | 'left' | 'right'

export interface VectorDragOptions<Item, Target> {
    /** Whether $item may be dragged at all: false leaves the pointer and the keys alone. */
    enabled: (item: Item) => boolean
    /** The drop target under a viewport point while $item is dragged, or null for none there. */
    hitTest: (x: number, y: number, item: Item) => Target | null
    /** Drops $item on $target. */
    drop: (item: Item, target: Target) => void
    /** The containers that scroll when the pointer nears their edges, under a viewport point. */
    scrollers?: (x: number, y: number) => (HTMLElement | null | undefined)[]
    /** Where a picked-up item goes on an arrow key from $target, or null to stay. */
    step?: (target: Target, direction: VectorDragStep, item: Item) => Target | null
    /** How long a touch rests before it drags instead of scrolling, in milliseconds. */
    longPress?: number
}

/** How far a touch may wander while it rests, and a mouse travels before it drags, in pixels. */
const TOUCH_SLOP = 10
const MOUSE_THRESHOLD = 4
/** How close to a scroller's edge the pointer scrolls it, and how fast at the edge itself (pixels per frame). */
const EDGE = 48
const SPEED = 18

/**
 * Drag and drop on pointer events, for the board's cards and the
 * calendar's events: a mouse drags once it moves a few pixels, a touch
 * after resting for a long press (so a swipe still scrolls), a pen like
 * a mouse. While dragging, a ghost of the item follows the pointer, the
 * target under it is found by `hitTest`, containers near whose edge the
 * pointer is scroll, Escape cancels, and the release drops where the
 * pointer last moved to. A drag
 * suppresses the click its release would make.
 *
 * The keyboard does the same without a pointer: Space picks a focused
 * item up at the target it is on, the arrow keys move it through `step`,
 * Enter or Space drops it, Escape puts it back, and so does focus leaving
 * it or a press anywhere.
 *
 * Native HTML drag and drop is not used: it has no touch support.
 */
export function useVectorDrag<Item, Target>(options: VectorDragOptions<Item, Target>) {
    /** The item being dragged, by pointer or keyboard; null when none is. */
    const dragging = shallowRef<Item | null>(null)
    /** The target the item would drop on now. */
    const target = shallowRef<Target | null>(null)
    /** Whether the drag is the keyboard's. */
    const byKeyboard = ref(false)

    let pending: { item: Item, element: HTMLElement, pointerId: number, x: number, y: number, touch: boolean } | null = null
    let timer: ReturnType<typeof setTimeout> | null = null
    let ghost: HTMLElement | null = null
    let offset = { x: 0, y: 0 }
    let point = { x: 0, y: 0 }
    let frame: number | null = null

    /** Starts watching a press on $element: it becomes a drag once it moves (a mouse) or rests (a touch). */
    function press(event: PointerEvent, item: Item, element: HTMLElement) {
        if (dragging.value !== null || !options.enabled(item)) return
        if (event.pointerType === 'mouse' && event.button !== 0) return

        const touch = event.pointerType === 'touch'
        pending = { item, element, pointerId: event.pointerId, x: event.clientX, y: event.clientY, touch }
        point = { x: event.clientX, y: event.clientY }
        listen(true)

        if (touch) timer = setTimeout(() => begin(), options.longPress ?? 350)
    }

    function onMove(event: PointerEvent) {
        if (pending === null || event.pointerId !== pending.pointerId) return
        point = { x: event.clientX, y: event.clientY }

        if (dragging.value === null) {
            const distance = Math.hypot(event.clientX - pending.x, event.clientY - pending.y)
            // a touch that moves before the long press is a scroll; a mouse that moves is a drag
            if (pending.touch) {
                if (distance > TOUCH_SLOP) reset()
            } else if (distance > MOUSE_THRESHOLD) {
                begin()
            }
            return
        }

        event.preventDefault()
        follow()
    }

    function onUp(event: PointerEvent) {
        if (pending === null || event.pointerId !== pending.pointerId) return
        if (dragging.value === null) {
            reset()
            return
        }

        // where the pointer was last seen moving: a touch's release need not carry its position
        const item = dragging.value
        const at = options.hitTest(point.x, point.y, item)
        swallowClick()
        reset()
        if (at !== null) options.drop(item, at)
    }

    function onCancel(event: PointerEvent) {
        if (pending !== null && event.pointerId === pending.pointerId) reset()
    }

    function onKey(event: KeyboardEvent) {
        if (event.key === 'Escape' && dragging.value !== null && !byKeyboard.value) {
            event.preventDefault()
            reset()
        }
    }

    /** A touch that drags must not scroll the page, nor open the long press's context menu. */
    function holdStill(event: Event) {
        if (dragging.value !== null) event.preventDefault()
    }

    function begin() {
        if (pending === null) return
        if (timer !== null) clearTimeout(timer)
        timer = null
        dragging.value = pending.item
        byKeyboard.value = false
        pending.element.setPointerCapture?.(pending.pointerId)
        makeGhost(pending.element)
        follow()
        navigator.vibrate?.(10)
        frame = requestAnimationFrame(scrollLoop)
    }

    function makeGhost(element: HTMLElement) {
        const rect = element.getBoundingClientRect()
        offset = { x: point.x - rect.left, y: point.y - rect.top }
        ghost = element.cloneNode(true) as HTMLElement
        ghost.classList.add('vx-drag-ghost')
        ghost.setAttribute('aria-hidden', 'true')
        Object.assign(ghost.style, {
            position: 'fixed', left: '0', top: '0', margin: '0', zIndex: '3000', pointerEvents: 'none',
            width: `${rect.width}px`, height: `${rect.height}px`, opacity: '0.95', boxShadow: '0 8px 24px rgba(0, 0, 0, 0.25)',
        })
        document.body.appendChild(ghost)
    }

    /** Moves the ghost to the pointer and finds the target under it. */
    function follow() {
        if (dragging.value === null) return
        if (ghost) ghost.style.transform = `translate(${point.x - offset.x}px, ${point.y - offset.y}px) rotate(1.5deg)`
        target.value = options.hitTest(point.x, point.y, dragging.value)
    }

    /** Scrolls each scroller whose edge the pointer is near, faster the nearer, and finds the target again. */
    function scrollLoop() {
        if (dragging.value === null || byKeyboard.value) return
        let moved = false

        for (const scroller of options.scrollers?.(point.x, point.y) ?? []) {
            if (!scroller) continue
            const rect = scroller.getBoundingClientRect()
            const dx = edgeSpeed(point.x, rect.left, rect.right)
            const dy = edgeSpeed(point.y, rect.top, rect.bottom)
            if (dx !== 0 && scroller.scrollWidth > scroller.clientWidth) { scroller.scrollLeft += dx; moved = true }
            if (dy !== 0 && scroller.scrollHeight > scroller.clientHeight) { scroller.scrollTop += dy; moved = true }
        }

        if (moved) follow()
        frame = requestAnimationFrame(scrollLoop)
    }

    /** After a drag, the click its release makes would open the item: it is swallowed. */
    function swallowClick() {
        const swallow = (event: Event) => { event.stopPropagation(); event.preventDefault() }
        window.addEventListener('click', swallow, { capture: true, once: true })
        setTimeout(() => window.removeEventListener('click', swallow, { capture: true }), 0)
    }

    function listen(on: boolean) {
        const method = on ? 'addEventListener' : 'removeEventListener'
        window[method]('pointermove', onMove as EventListener, { passive: false } as AddEventListenerOptions)
        window[method]('pointerup', onUp as EventListener)
        window[method]('pointercancel', onCancel as EventListener)
        window[method]('keydown', onKey as EventListener)
        window[method]('touchmove', holdStill, { passive: false } as AddEventListenerOptions)
        window[method]('contextmenu', holdStill)
    }

    /** The item a keyboard drag picked up, watched for focus leaving it. */
    let held: HTMLElement | null = null

    /** Focus leaving the picked-up item (to anything outside it) puts it back. */
    function onFocusOut(event: FocusEvent) {
        const to = event.relatedTarget
        if (!(to instanceof Node && held?.contains(to))) reset()
    }

    /**
     * A press anywhere puts a keyboard pick-up back, before the press
     * reaches its target, so the press can start a pointer drag of its own.
     */
    function onPressElsewhere() {
        reset()
    }

    function hold(element: HTMLElement | null) {
        held = element
        held?.addEventListener('focusout', onFocusOut)
        window.addEventListener('pointerdown', onPressElsewhere, { capture: true })
    }

    function release() {
        held?.removeEventListener('focusout', onFocusOut)
        held = null
        window.removeEventListener('pointerdown', onPressElsewhere, { capture: true })
    }

    /** Ends any drag without dropping. */
    function reset() {
        release()
        if (timer !== null) clearTimeout(timer)
        if (frame !== null) cancelAnimationFrame(frame)
        timer = null
        frame = null
        ghost?.remove()
        ghost = null
        if (pending !== null) listen(false)
        pending = null
        dragging.value = null
        target.value = null
        byKeyboard.value = false
    }

    /**
     * The keyboard's drag on a focused item: Space picks it up at $start,
     * the arrows step it, Enter or Space drops it, Escape puts it back.
     * Returns whether the key was the drag's.
     */
    function keydown(event: KeyboardEvent, item: Item, start: () => Target): boolean {
        if (!byKeyboard.value) {
            if (event.key !== ' ' || dragging.value !== null || !options.enabled(item)) return false
            event.preventDefault()
            dragging.value = item
            target.value = start()
            byKeyboard.value = true
            // without a pointer, nothing else would end it once focus moves on
            hold(event.currentTarget instanceof HTMLElement ? event.currentTarget : null)
            return true
        }

        const directions: Record<string, VectorDragStep> = { ArrowUp: 'up', ArrowDown: 'down', ArrowLeft: 'left', ArrowRight: 'right' }
        const direction = directions[event.key]

        if (direction && target.value !== null) {
            event.preventDefault()
            target.value = options.step?.(target.value, direction, item) ?? target.value
            return true
        }

        if (event.key === 'Enter' || event.key === ' ') {
            event.preventDefault()
            const at = target.value
            reset()
            if (at !== null) options.drop(item, at)
            return true
        }

        if (event.key === 'Escape') {
            event.preventDefault()
            reset()
            return true
        }

        return false
    }

    if (getCurrentScope()) onScopeDispose(reset)

    return { dragging, target, byKeyboard, press, keydown, cancel: reset }
}

/** How far to scroll toward an edge the point is within EDGE pixels of: negative toward the start. */
function edgeSpeed(at: number, start: number, end: number): number {
    if (at < start + EDGE) return -Math.ceil(SPEED * Math.min(1, (start + EDGE - at) / EDGE))
    if (at > end - EDGE) return Math.ceil(SPEED * Math.min(1, (at - (end - EDGE)) / EDGE))
    return 0
}
