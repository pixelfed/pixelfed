<script setup lang="ts">
import { nextTick, ref, watch } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import CircleAvatars from '@/components/CircleAvatars.vue'
import { useCircleSeen } from '@/composables/useCircles'
import type { Circle } from '@/types/pixelfed'
import { circleSubtitle } from '@/utils/circles'

const props = withDefaults(
  defineProps<{
    circles: Circle[]
    active: string | null
    loading?: boolean
    panel: string
    compact?: boolean
  }>(),
  {
    loading: false,
    compact: false,
  },
)

const emit = defineEmits<{
  select: [id: string]
  about: [circle: Circle]
  create: []
}>()

const { isNew } = useCircleSeen()
const scroller = ref<HTMLElement | null>(null)
const list = ref<HTMLElement | null>(null)

function tabs(): HTMLButtonElement[] {
  return Array.from(list.value?.querySelectorAll<HTMLButtonElement>('[role="tab"]') ?? [])
}

function reveal(id: string | null) {
  const el = scroller.value
  const tab = tabs().find((item) => item.dataset.circle === id)
  if (!el || !tab) {
    return
  }
  const start = tab.offsetLeft
  const end = start + tab.offsetWidth
  if (start < el.scrollLeft) {
    el.scrollTo({ left: start })
  } else if (end > el.scrollLeft + el.clientWidth) {
    el.scrollTo({ left: end - el.clientWidth })
  }
}

function onKeydown(event: KeyboardEvent) {
  const items = tabs()
  const current = items.indexOf(document.activeElement as HTMLButtonElement)
  if (current < 0) {
    return
  }
  const rtl = getComputedStyle(list.value as HTMLElement).direction === 'rtl'
  const step = { ArrowRight: rtl ? -1 : 1, ArrowLeft: rtl ? 1 : -1 }[event.key]
  let target = -1
  if (step) {
    target = (current + step + items.length) % items.length
  } else if (event.key === 'Home') {
    target = 0
  } else if (event.key === 'End') {
    target = items.length - 1
  }
  if (target < 0) {
    return
  }
  event.preventDefault()
  items[target].focus()
}

function choose(circle: Circle) {
  if (circle.id === props.active) {
    emit('about', circle)
    return
  }
  emit('select', circle.id)
}

watch(
  () => [props.active, props.circles.length] as const,
  async ([id]) => {
    await nextTick()
    reveal(id)
  },
  { immediate: true },
)
</script>

<template>
  <div>
    <div
      v-if="loading"
      role="status"
      aria-label="Loading circles"
      class="flex overflow-hidden"
      :class="compact ? 'gap-2' : 'gap-2.5'"
    >
      <span
        v-for="(width, index) in compact ? [64, 112, 112, 112] : [96, 132, 132, 132]"
        :key="index"
        aria-hidden="true"
        class="shrink-0 animate-pulse bg-tile motion-reduce:animate-none"
        :class="compact ? 'h-[100px] rounded-[18px]' : 'h-[124px] rounded-[20px]'"
        :style="{ width: `${width}px` }"
      />
    </div>

    <div
      v-else
      ref="scroller"
      class="relative flex [scrollbar-width:none] overflow-x-auto [&::-webkit-scrollbar]:hidden"
      :class="compact ? 'gap-2' : 'gap-2.5'"
      data-circle-strip
    >
      <button
        type="button"
        :aria-label="compact ? 'New circle' : undefined"
        class="flex shrink-0 flex-col items-center justify-center gap-2 border-[1.5px] border-dashed border-edge font-semibold hover:bg-tile"
        :class="compact ? 'h-[100px] w-16 rounded-[18px] text-[11px]' : 'h-[124px] w-24 rounded-[20px] text-[13px]'"
        @click="emit('create')"
      >
        <span
          class="flex items-center justify-center rounded-full bg-tile"
          :class="compact ? 'size-7' : 'size-9'"
          aria-hidden="true"
        >
          <AppIcon name="add" :size="compact ? 16 : 20" />
        </span>
        {{ compact ? 'New' : 'New circle' }}
      </button>

      <div
        ref="list"
        role="tablist"
        aria-label="Your circles"
        class="flex"
        :class="compact ? 'gap-2' : 'gap-2.5'"
        @keydown="onKeydown"
      >
        <button
          v-for="circle in circles"
          :key="circle.id"
          type="button"
          role="tab"
          :data-circle="circle.id"
          :aria-selected="circle.id === active"
          :aria-controls="panel"
          :aria-label="isNew(circle) ? `${circle.name}, new posts` : undefined"
          :tabindex="circle.id === active ? 0 : -1"
          :title="circle.id === active ? `About ${circle.name}` : circle.name"
          class="relative flex shrink-0 flex-col justify-between text-left"
          :class="[
            compact ? 'h-[100px] w-28 rounded-[18px] p-2.5' : 'h-[124px] w-[132px] rounded-[20px] p-3',
            circle.id === active ? 'bg-primary text-on-primary' : 'bg-tile hover:bg-hover',
            circle.muted && circle.id !== active ? 'opacity-60' : '',
          ]"
          @click="choose(circle)"
        >
          <span
            v-if="isNew(circle)"
            aria-hidden="true"
            class="absolute top-3 right-3 size-[9px] rounded-full bg-accent"
            data-circle-new
          />
          <CircleAvatars
            :avatars="circle.avatars"
            :size="compact ? 26 : 30"
            :ring="circle.id === active ? 'border-ink' : 'border-tile'"
          />
          <span class="flex min-w-0 flex-col gap-px">
            <span class="truncate font-semibold" :class="compact ? 'text-[13px]' : 'text-[14px]'">
              {{ circle.name }}
            </span>
            <span
              class="truncate"
              :class="[compact ? 'text-[11px]' : 'text-caption', circle.id === active ? 'opacity-75' : 'text-mute']"
            >
              {{ circleSubtitle(circle, compact) }}
            </span>
          </span>
        </button>
      </div>
    </div>
  </div>
</template>
