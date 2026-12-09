<script setup lang="ts">
import { useQuery } from '@tanstack/vue-query'
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import type { RouteLocationRaw } from 'vue-router'
import { fetchGroup, lookupGroup } from '@/api/groups'
import { keys } from '@/api/keys'
import GroupMentionCard from '@/components/groups/GroupMentionCard.vue'
import ModalShell from '@/components/ModalShell.vue'
import { useLayout } from '@/composables/useLayout'

const props = defineProps<{
  text: string
  to: RouteLocationRaw
  acct: string
  groupId: string | null
  linkClass: string
}>()

const OPEN_DELAY = 500
const CLOSE_DELAY = 150
const PRESS_DELAY = 500
const CARD_WIDTH = 320
const CARD_HEIGHT = 340
const EDGE = 12
const GAP = 8
const SCROLL_GRACE = 200
const MOVE_SLOP = 10

const { isCompact } = useLayout()

const anchor = ref<HTMLElement | null>(null)
const card = ref<HTMLElement | null>(null)
const wanted = ref(false)
const open = ref(false)
const mode = ref<'pop' | 'sheet'>('pop')
const position = ref({ left: 0, top: 0, above: false })

let openedAt = 0
let openTimer: ReturnType<typeof setTimeout> | undefined
let closeTimer: ReturnType<typeof setTimeout> | undefined
let pressTimer: ReturnType<typeof setTimeout> | undefined
let pressStart: { x: number; y: number } | null = null
let pressed = false

const query = useQuery({
  queryKey: computed(() => (props.groupId ? keys.group(props.groupId) : keys.groupLookup(props.acct))),
  queryFn: () => (props.groupId ? fetchGroup(props.groupId) : lookupGroup(props.acct)),
  enabled: wanted,
  staleTime: 60_000,
  retry: false,
})

const group = computed(() => query.data.value ?? null)
const label = computed(() => (group.value ? `${props.text}, ${group.value.name}` : props.text))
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
  const left = Math.min(Math.max(rect.left - 16, EDGE), window.innerWidth - CARD_WIDTH - EDGE)
  const above = window.innerHeight - rect.bottom < CARD_HEIGHT + GAP && rect.top > CARD_HEIGHT + GAP
  position.value = { left, top: above ? rect.top - GAP : rect.bottom + GAP, above }
}

function show(next: 'pop' | 'sheet') {
  clearTimeout(openTimer)
  clearTimeout(closeTimer)
  wanted.value = true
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
  if (open.value && mode.value === 'pop') {
    scheduleClose()
  }
}

function onPressStart(event: PointerEvent) {
  if (event.pointerType === 'mouse' || !isCompact.value) {
    return
  }
  pressed = false
  pressStart = { x: event.clientX, y: event.clientY }
  clearTimeout(pressTimer)
  pressTimer = setTimeout(() => {
    pressed = true
    show('sheet')
  }, PRESS_DELAY)
}

function onPressMove(event: PointerEvent) {
  if (pressStart && Math.hypot(event.clientX - pressStart.x, event.clientY - pressStart.y) > MOVE_SLOP) {
    clearTimeout(pressTimer)
    pressStart = null
  }
}

function onPressEnd() {
  clearTimeout(pressTimer)
  pressStart = null
}

function onClick(event: MouseEvent, navigate: (event?: MouseEvent) => unknown) {
  if (pressed) {
    event.preventDefault()
    pressed = false
    return
  }
  close()
  navigate(event)
}

function onKeydown(event: KeyboardEvent) {
  if (event.key === 'Escape') {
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
  if (performance.now() - openedAt > SCROLL_GRACE) {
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

watch(
  () => query.isError.value,
  (failed) => {
    if (failed) {
      close()
    }
  },
)

onBeforeUnmount(() => {
  clearTimeout(openTimer)
  clearTimeout(closeTimer)
  clearTimeout(pressTimer)
  document.removeEventListener('pointerdown', onOutside, true)
  window.removeEventListener('scroll', onScroll, true)
  window.removeEventListener('resize', close)
  window.removeEventListener('keydown', onKeydown)
})
</script>

<template>
  <RouterLink v-slot="{ href, navigate }" :to="to" custom>
    <a
      ref="anchor"
      :href="href"
      :class="linkClass"
      class="[-webkit-touch-callout:none]"
      :aria-label="label"
      :aria-expanded="open"
      data-group-mention
      :data-acct="acct"
      @click="onClick($event, navigate)"
      @pointerenter="onEnter"
      @pointerleave="onLeave"
      @pointerdown="onPressStart"
      @pointermove="onPressMove"
      @pointerup="onPressEnd"
      @pointercancel="onPressEnd"
      @contextmenu="isCompact && $event.preventDefault()"
    >
      {{ text }}
    </a>
  </RouterLink>

  <Teleport v-if="open && mode === 'pop' && !query.isError.value" to="body">
    <div
      ref="card"
      role="dialog"
      :aria-label="group ? group.name : 'Loading group'"
      class="fixed z-[70]"
      :style="cardStyle"
      @pointerenter="keepOpen"
      @pointerleave="scheduleClose"
    >
      <GroupMentionCard v-if="group" :group="group" />
      <div
        v-else
        class="flex w-[320px] flex-col gap-3 rounded-[20px] border border-line bg-surface p-4 shadow-dock"
        aria-busy="true"
        data-group-mention-loading
      >
        <span class="h-[72px] rounded-xl bg-tile" />
        <span class="h-4 w-40 rounded-full bg-tile" />
        <span class="h-3 w-28 rounded-full bg-tile" />
        <span class="h-3 w-64 rounded-full bg-tile" />
        <span class="flex gap-2">
          <span class="h-9 w-16 rounded-full bg-tile" />
          <span class="h-9 w-28 rounded-full bg-tile" />
        </span>
      </div>
    </div>
  </Teleport>

  <ModalShell
    v-if="open && mode === 'sheet' && group"
    :label="group.name"
    padding="p-0"
    panel="w-full self-end"
    @close="close"
  >
    <div class="w-full rounded-t-[28px] bg-surface px-5 pt-3 pb-8">
      <span aria-hidden="true" class="mx-auto mb-3 block h-[5px] w-10 rounded-full bg-edge" />
      <GroupMentionCard :group="group" sheet />
    </div>
  </ModalShell>
</template>
