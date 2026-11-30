<script setup lang="ts">
import { useDisplay } from 'vuetify'
import type { CropBox, CropCorner } from '#vector/app/utils/crop'

// Crops a picked image before it uploads: a box over the image, moved by
// dragging it or with the arrow keys, resized from its corners, at the
// chosen ratio when it has one. A field that offers several ratios shows
// them as a row of buttons, the first chosen; choosing another starts the
// box over. Apply hands back the box drawn at the image's natural
// resolution, in the picked file's format and name. A cropped file the
// field turns down (too large) comes back as `rejected`, shown in the dialog.
// The image is shown from a data: URL, which the hosted shell's CSP admits.
// On a small screen the dialog is fullscreen and its text scrolls, so
// Cancel and Apply stay in view below a tall image.
const props = defineProps<{ file: File, aspectRatios: (number | null)[], label: string, rejected?: string | null }>()
const emit = defineEmits<{ apply: [file: File], cancel: [] }>()

const { t } = useVectorT()
const { smAndDown } = useDisplay()
const corners: CropCorner[] = ['nw', 'ne', 'sw', 'se']
// the smallest side the box is resized to, in screen pixels (room for two handles)
const MIN_SIZE = 40

const src = ref<string | null>(null)
const image = shallowRef<HTMLImageElement | null>(null)
const box = ref<CropBox | null>(null)
const stage = ref<HTMLElement | null>(null)
const error = ref<string | null>(null)
const applying = ref(false)
const message = computed(() => error.value ?? props.rejected ?? null)
// the index of the chosen entry of aspectRatios
const chosen = ref(0)
const ratio = computed(() => props.aspectRatios[chosen.value] ?? null)
const choices = computed(() => props.aspectRatios.map((value, index) => ({ index, label: value === null ? t('fields.upload.crop.free') : ratioLabel(value) })))

// another ratio starts the box over, as it would open at that ratio
watch(ratio, (value) => {
    if (image.value) box.value = initialBox(image.value.naturalWidth, image.value.naturalHeight, value)
})

onMounted(async () => {
    try {
        src.value = await dataUrl(props.file)
        image.value = await loadImage(src.value)
        box.value = initialBox(image.value.naturalWidth, image.value.naturalHeight, ratio.value)
    } catch {
        error.value = t('fields.upload.crop.unreadable')
    }
})

const boxStyle = computed(() => {
    if (!box.value || !image.value) return {}
    const { naturalWidth: w, naturalHeight: h } = image.value

    return { left: `${box.value.x / w * 100}%`, top: `${box.value.y / h * 100}%`, width: `${box.value.width / w * 100}%`, height: `${box.value.height / h * 100}%` }
})

let drag: { mode: 'move' | CropCorner, x: number, y: number, from: CropBox, scale: number } | null = null

function start(mode: 'move' | CropCorner, event: PointerEvent) {
    if (!box.value || !image.value || !stage.value) return
    event.preventDefault()
    const width = stage.value.getBoundingClientRect().width
    drag = { mode, x: event.clientX, y: event.clientY, from: { ...box.value }, scale: width > 0 ? image.value.naturalWidth / width : 1 }
    ;(event.currentTarget as Element | null)?.setPointerCapture?.(event.pointerId)
}

function move(event: PointerEvent) {
    if (!drag || !image.value) return
    const { naturalWidth: w, naturalHeight: h } = image.value
    const dx = (event.clientX - drag.x) * drag.scale
    const dy = (event.clientY - drag.y) * drag.scale
    box.value = drag.mode === 'move'
        ? moveBox(drag.from, dx, dy, w, h)
        : resizeBox(drag.from, drag.mode, dx, dy, { imageWidth: w, imageHeight: h, ratio: ratio.value, minSize: MIN_SIZE * drag.scale })
}

function end() {
    drag = null
}

const keys: Record<string, [number, number]> = { ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, -1], ArrowDown: [0, 1] }

// an arrow moves the box by 1% of the image, 10% with Shift
function nudge(event: KeyboardEvent) {
    const direction = keys[event.key]
    if (!direction || !box.value || !image.value) return
    event.preventDefault()
    const { naturalWidth: w, naturalHeight: h } = image.value
    const step = Math.max(1, Math.round(Math.max(w, h) / 100)) * (event.shiftKey ? 10 : 1)
    box.value = moveBox(box.value, direction[0] * step, direction[1] * step, w, h)
}

// a click outside keeps the dialog (persistent), Escape cancels it
function escape(event: KeyboardEvent) {
    if (event.key === 'Escape') emit('cancel')
}

async function apply() {
    if (!box.value || !image.value) return
    applying.value = true
    error.value = null
    try {
        emit('apply', await cropToFile(image.value, box.value, props.file.type, props.file.name))
    } catch {
        error.value = t('fields.upload.crop.failed')
    } finally {
        applying.value = false
    }
}
</script>

<template>
    <v-dialog :model-value="true" :fullscreen="smAndDown" :scrollable="smAndDown" max-width="720" persistent aria-labelledby="vx-cropper-title" @keydown="escape">
        <v-card data-cropper>
            <v-card-title id="vx-cropper-title">{{ t('fields.upload.crop.title', { label }) }}</v-card-title>
            <v-card-text>
                <p id="vx-cropper-hint" class="text-body-2 text-medium-emphasis mb-3">{{ t('fields.upload.crop.hint') }}</p>
                <v-btn-toggle
                    v-if="choices.length > 1"
                    v-model="chosen"
                    mandatory
                    divided
                    variant="outlined"
                    density="compact"
                    class="mb-3"
                    :aria-label="t('fields.upload.crop.ratio')"
                    data-crop-ratios
                >
                    <v-btn v-for="choice in choices" :key="choice.index" :value="choice.index" size="small" :aria-pressed="chosen === choice.index" :data-crop-ratio="choice.index">{{ choice.label }}</v-btn>
                </v-btn-toggle>
                <v-alert v-if="message" type="error" variant="tonal" density="compact" class="mb-3" data-crop-error>{{ message }}</v-alert>
                <div v-if="src && box" class="d-flex justify-center">
                    <div ref="stage" class="vx-cropper">
                        <img :src="src" :alt="t('fields.upload.preview', { label })" class="vx-cropper__image" draggable="false">
                        <!--
                            A focusable group on purpose: the box is a drag handle that moves with the
                            pointer and with the arrow keys (nudge), holding the corner handles. No
                            native element is both, so it takes tabindex, a role and a label itself.
                        -->
                        <div
                            class="vx-cropper__box"
                            :style="boxStyle"
                            tabindex="0"
                            role="group"
                            :aria-label="t('fields.upload.crop.area')"
                            aria-describedby="vx-cropper-hint"
                            data-crop-box
                            @pointerdown="start('move', $event)"
                            @pointermove="move"
                            @pointerup="end"
                            @pointercancel="end"
                            @keydown="nudge"
                        >
                            <span
                                v-for="corner in corners"
                                :key="corner"
                                :class="['vx-cropper__handle', `vx-cropper__handle--${corner}`]"
                                :data-crop-handle="corner"
                                @pointerdown.stop="start(corner, $event)"
                            />
                        </div>
                    </div>
                </div>
                <div v-else-if="!error" class="d-flex justify-center pa-6">
                    <v-progress-circular indeterminate />
                </div>
            </v-card-text>
            <v-card-actions>
                <v-spacer />
                <v-btn variant="text" data-action="crop-cancel" @click="emit('cancel')">{{ t('common.cancel') }}</v-btn>
                <v-btn color="primary" :disabled="!box" :loading="applying" data-action="crop-apply" @click="apply">{{ t('common.apply') }}</v-btn>
            </v-card-actions>
        </v-card>
    </v-dialog>
</template>

<style scoped>
.vx-cropper { position: relative; display: inline-block; max-width: 100%; line-height: 0; overflow: hidden; touch-action: none; user-select: none; }
.vx-cropper__image { display: block; max-width: 100%; max-height: 60vh; }
.vx-cropper__box { position: absolute; cursor: move; border: 2px solid #fff; outline: 1px solid rgba(0, 0, 0, 0.6); box-shadow: 0 0 0 9999px rgba(0, 0, 0, 0.5); }
.vx-cropper__box:focus-visible { outline: 3px solid rgb(var(--v-theme-primary)); outline-offset: 1px; }
.vx-cropper__handle { position: absolute; width: 18px; height: 18px; background: #fff; border: 1px solid rgba(0, 0, 0, 0.6); border-radius: 2px; }
.vx-cropper__handle--nw { top: -2px; left: -2px; cursor: nwse-resize; }
.vx-cropper__handle--ne { top: -2px; right: -2px; cursor: nesw-resize; }
.vx-cropper__handle--sw { bottom: -2px; left: -2px; cursor: nesw-resize; }
.vx-cropper__handle--se { bottom: -2px; right: -2px; cursor: nwse-resize; }
@media (max-width: 959px) { .vx-cropper__image { max-height: 70vh; } }
</style>
