<script setup lang="ts">
import { computed, onBeforeUnmount, ref, useId, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import AppIcon from '@/components/AppIcon.vue'
import CircleLabel from '@/components/CircleLabel.vue'
import ModalShell from '@/components/ModalShell.vue'
import VisibilityCard from '@/components/VisibilityCard.vue'
import { useLayout } from '@/composables/useLayout'
import type { Status } from '@/types/pixelfed'
import { limitedVisibility, visibilityInfo } from '@/utils/visibility'

const props = withDefaults(
  defineProps<{
    status: Status
    variant?: 'caps' | 'inline'
    separator?: boolean
  }>(),
  {
    variant: 'caps',
    separator: true,
  },
)

const OPEN_DELAY = 250
const CLOSE_DELAY = 150
const CARD_WIDTH = 300
const EDGE = 12
const GAP = 8
const ROOM_ABOVE = 220
const SCROLL_GRACE = 200

const { isCompact } = useLayout()
const id = useId()
const kind = computed(() => limitedVisibility(props.status))
const { t } = useI18n()
const meta = computed(() => (kind.value ? visibilityInfo(kind.value, t) : null))

const anchor = ref<HTMLElement | null>(null)
const card = ref<HTMLElement | null>(null)
const open = ref(false)
const pinned = ref(false)
const mode = ref<'pop' | 'sheet'>('pop')
const position = ref({ left: 0, top: 0, above: true })

let openedAt = 0
let openTimer: ReturnType<typeof setTimeout> | undefined
let closeTimer: ReturnType<typeof setTimeout> | undefined

const cardStyle = computed(() => ({
  left: `${position.value.left}px`,
  top: `${position.value.top}px`,
  width: `${CARD_WIDTH}px`,
  transform: position.value.above ? 'translateY(-100%)' : undefined,
}))

function place() {
  const rect = anchor.value?.getBoundingClientRect()
  if (!rect) {
    return
  }
  const left = Math.min(
    Math.max(rect.left + rect.width / 2 - CARD_WIDTH / 2, EDGE),
    window.innerWidth - CARD_WIDTH - EDGE,
  )
  const above = rect.top > ROOM_ABOVE
  position.value = { left, top: above ? rect.top - GAP : rect.bottom + GAP, above }
}

function show(next: 'pop' | 'sheet', pin = false) {
  clearTimeout(openTimer)
  clearTimeout(closeTimer)
  pinned.value = pin
  openedAt = performance.now()
  mode.value = next
  if (next === 'pop') {
    place()
  }
  open.value = true
}

function close() {
  clearTimeout(openTimer)
  clearTimeout(closeTimer)
  open.value = false
  pinned.value = false
}

function keepOpen() {
  clearTimeout(closeTimer)
}

function scheduleClose() {
  clearTimeout(closeTimer)
  closeTimer = setTimeout(close, CLOSE_DELAY)
}

function onEnter(event: PointerEvent) {
  if (event.pointerType !== 'mouse' || isCompact.value) {
    return
  }
  clearTimeout(closeTimer)
  if (!open.value) {
    clearTimeout(openTimer)
    openTimer = setTimeout(() => show('pop'), OPEN_DELAY)
  }
}

function onLeave(event: PointerEvent) {
  if (event.pointerType !== 'mouse') {
    return
  }
  clearTimeout(openTimer)
  if (open.value && mode.value === 'pop' && !pinned.value) {
    scheduleClose()
  }
}

function onClick(event: MouseEvent) {
  event.preventDefault()
  event.stopPropagation()
  if (isCompact.value) {
    show('sheet', true)
    return
  }
  if (open.value && mode.value === 'pop' && pinned.value) {
    close()
    return
  }
  show('pop', true)
}

function onKeydown(event: KeyboardEvent) {
  if (event.key === 'Escape' && open.value && mode.value === 'pop') {
    close()
    anchor.value?.focus()
  }
}

function onOutside(event: PointerEvent) {
  const target = event.target as Node | null
  if (!target || anchor.value?.contains(target) || card.value?.contains(target)) {
    return
  }
  close()
}

function onScroll() {
  if (mode.value === 'pop' && performance.now() - openedAt > SCROLL_GRACE) {
    close()
  }
}

watch(
  () => open.value && mode.value === 'pop',
  (popped) => {
    if (popped) {
      document.addEventListener('pointerdown', onOutside, true)
      window.addEventListener('scroll', onScroll, true)
      window.addEventListener('resize', close)
      window.addEventListener('keydown', onKeydown)
    } else {
      document.removeEventListener('pointerdown', onOutside, true)
      window.removeEventListener('scroll', onScroll, true)
      window.removeEventListener('resize', close)
      window.removeEventListener('keydown', onKeydown)
    }
  },
)

onBeforeUnmount(() => {
  clearTimeout(openTimer)
  clearTimeout(closeTimer)
  document.removeEventListener('pointerdown', onOutside, true)
  window.removeEventListener('scroll', onScroll, true)
  window.removeEventListener('resize', close)
  window.removeEventListener('keydown', onKeydown)
})
</script>

<template>
  <CircleLabel
    v-if="status.circle"
    :circle="status.circle"
    :owner="status.account"
    :variant="variant"
    :separator="separator"
  />
  <span v-else-if="kind && meta" class="inline-flex items-center gap-1.5">
    <span v-if="separator" aria-hidden="true">·</span>
    <button
      ref="anchor"
      type="button"
      class="inline-flex items-center gap-1 [text-transform:inherit] underline decoration-dotted underline-offset-[3px] hover:text-ink"
      :aria-expanded="open"
      :aria-describedby="open && mode === 'pop' ? id : undefined"
      data-visibility-label
      :data-kind="kind"
      @pointerenter="onEnter"
      @pointerleave="onLeave"
      @click="onClick"
    >
      <AppIcon :name="meta.icon" :size="variant === 'caps' ? 12 : 13" class="shrink-0" />
      {{ meta.label }}
    </button>

    <Teleport v-if="open && mode === 'pop'" to="body">
      <div
        :id="id"
        ref="card"
        role="tooltip"
        class="fixed z-[70] rounded-[18px] border border-line bg-surface p-4 normal-case shadow-dock"
        :style="cardStyle"
        @pointerenter="keepOpen"
        @pointerleave="!pinned && scheduleClose()"
      >
        <VisibilityCard :status="status" :kind="kind" />
      </div>
    </Teleport>

    <ModalShell
      v-if="open && mode === 'sheet'"
      :label="meta.label"
      padding="p-0"
      panel="w-full self-end"
      @close="close"
    >
      <div class="w-full rounded-t-[28px] bg-surface px-6 pt-3 pb-8 normal-case">
        <VisibilityCard :status="status" :kind="kind" sheet />
      </div>
    </ModalShell>
  </span>
</template>
