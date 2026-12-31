<script setup lang="ts">
import { nextTick, ref, watch } from 'vue'
import AppIcon from '@/components/AppIcon.vue'

const props = defineProps<{
  tags: string[]
  active: string | null
  loading?: boolean
  panel: string
}>()

const emit = defineEmits<{
  select: [name: string]
  all: []
}>()

const FADE = 68

const list = ref<HTMLElement | null>(null)

function chips(): HTMLButtonElement[] {
  return Array.from(list.value?.querySelectorAll<HTMLButtonElement>('[role="tab"]') ?? [])
}

function reveal(name: string | null, behavior: ScrollBehavior = 'auto') {
  const el = list.value
  const chip = chips().find((item) => item.dataset.tag === name)
  if (!el || !chip) {
    return
  }
  const start = chip.offsetLeft
  const end = start + chip.offsetWidth + FADE
  if (start < el.scrollLeft) {
    el.scrollTo({ left: start, behavior })
  } else if (end > el.scrollLeft + el.clientWidth) {
    el.scrollTo({ left: end - el.clientWidth, behavior })
  }
}

function onKeydown(event: KeyboardEvent) {
  const items = chips()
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
  reveal(items[target].dataset.tag ?? null)
}

watch(
  () => [props.active, props.tags.length] as const,
  async ([name]) => {
    await nextTick()
    reveal(name)
  },
  { immediate: true },
)
</script>

<template>
  <div class="relative">
    <div v-if="loading" role="status" aria-label="Loading followed hashtags" class="flex gap-1.5 overflow-hidden pr-11">
      <span
        v-for="width in [92, 128, 112, 80, 120]"
        :key="width"
        aria-hidden="true"
        class="h-[34px] shrink-0 animate-pulse rounded-full bg-tile motion-reduce:animate-none"
        :style="{ width: `${width}px` }"
      />
    </div>

    <div
      v-else
      ref="list"
      role="tablist"
      aria-label="Followed hashtags"
      class="relative flex [scrollbar-width:none] gap-1.5 overflow-x-auto pr-11 [&::-webkit-scrollbar]:hidden"
      @keydown="onKeydown"
    >
      <button
        v-for="name in tags"
        :key="name"
        type="button"
        role="tab"
        :data-tag="name"
        :aria-selected="name === active"
        :aria-controls="panel"
        :tabindex="name === active ? 0 : -1"
        :title="`#${name}`"
        class="inline-flex h-[34px] max-w-60 shrink-0 items-center rounded-full px-3.5 text-[14px] font-semibold"
        :class="name === active ? 'bg-primary text-on-primary' : 'bg-tile hover:bg-hover'"
        @click="emit('select', name)"
      >
        <span class="truncate">#{{ name }}</span>
      </button>
    </div>

    <div
      class="pointer-events-none absolute inset-y-0 right-0 flex items-center bg-linear-to-r from-transparent to-bg to-40% pl-7"
    >
      <button
        type="button"
        aria-label="All followed hashtags"
        class="pointer-events-auto flex size-[34px] items-center justify-center rounded-full border border-edge bg-bg hover:bg-tile"
        @click="emit('all')"
      >
        <AppIcon name="ellipsis-horizontal" :size="16" />
      </button>
    </div>
  </div>
</template>
