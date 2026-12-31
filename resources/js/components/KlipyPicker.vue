<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { fetchKlipy, type KlipyItem, type KlipyType } from '@/api/klipy'
import AppIcon from '@/components/AppIcon.vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import { getErrorMessage, getErrorStatus } from '@/lib/http'

const TYPES: { key: KlipyType; label: string; noun: string }[] = [
  { key: 'gifs', label: 'GIFs', noun: 'GIFs' },
  { key: 'stickers', label: 'Stickers', noun: 'stickers' },
  { key: 'memes', label: 'Memes', noun: 'memes' },
  { key: 'clips', label: 'Clips', noun: 'clips' },
]

const TOPICS = ['Trending', 'Happy', 'Love', 'LOL', 'Thank you', 'Yes', 'No', 'Wow', 'Sad', 'Hello', 'Party']

const props = withDefaults(
  defineProps<{
    title?: string
    types?: KlipyType[]
  }>(),
  {
    title: 'Add a GIF',
    types: () => ['gifs', 'stickers', 'memes', 'clips'],
  },
)

const emit = defineEmits<{
  pick: [item: KlipyItem]
  close: []
}>()

const tabs = computed(() => TYPES.filter((tab) => props.types.includes(tab.key)))
const type = ref<KlipyType>(props.types[0] ?? 'gifs')
const query = ref('')
const term = ref('')
const items = ref<KlipyItem[]>([])
const page = ref(0)
const hasNext = ref(true)
const loading = ref(false)
const error = ref('')
const limited = ref(false)
const picking = ref(false)
const field = ref<HTMLInputElement | null>(null)
const scroller = ref<HTMLElement | null>(null)

let controller: AbortController | null = null
let timer = 0

const noun = computed(() => TYPES.find((tab) => tab.key === type.value)?.noun ?? 'GIFs')
const activeTopic = computed(() =>
  term.value === '' ? 'Trending' : (TOPICS.find((topic) => topic === term.value) ?? ''),
)
const empty = computed(() => !loading.value && !error.value && items.value.length === 0 && page.value > 0)

async function load(reset = false) {
  if (loading.value && !reset) {
    return
  }
  if (reset) {
    controller?.abort()
    items.value = []
    page.value = 0
    hasNext.value = true
    error.value = ''
    limited.value = false
    scroller.value?.scrollTo({ top: 0 })
  }
  if (!hasNext.value) {
    return
  }
  const current = new AbortController()
  controller = current
  loading.value = true
  try {
    const result = await fetchKlipy(type.value, term.value, page.value + 1, current.signal)
    if (controller !== current) {
      return
    }
    const seen = new Set(items.value.map((item) => item.slug))
    items.value = [...items.value, ...result.items.filter((item) => !seen.has(item.slug))]
    page.value = result.page || page.value + 1
    hasNext.value = result.has_next && result.items.length > 0
  } catch (failure) {
    if (controller !== current || current.signal.aborted) {
      return
    }
    limited.value = getErrorStatus(failure) === 429
    error.value = limited.value
      ? 'Slow down a moment, then try again.'
      : getErrorMessage(failure, 'KLIPY could not be reached. Try again in a moment.')
    page.value = Math.max(page.value, 1)
  } finally {
    if (controller === current) {
      loading.value = false
      await nextTick()
      fill()
    }
  }
}

function fill() {
  const box = scroller.value
  if (
    box &&
    hasNext.value &&
    !error.value &&
    !loading.value &&
    box.scrollHeight - box.scrollTop - box.clientHeight < 400
  ) {
    load()
  }
}

function search(value: string) {
  term.value = value.trim()
}

function onInput() {
  window.clearTimeout(timer)
  timer = window.setTimeout(() => search(query.value), 450)
}

function submit() {
  window.clearTimeout(timer)
  search(query.value)
}

function clear() {
  query.value = ''
  window.clearTimeout(timer)
  search('')
  field.value?.focus()
}

function topic(name: string) {
  window.clearTimeout(timer)
  query.value = name === 'Trending' ? '' : name
  search(query.value)
}

function pick(item: KlipyItem) {
  if (picking.value) {
    return
  }
  picking.value = true
  emit('pick', item)
}

function ratio(item: KlipyItem): string {
  const width = item.preview.width || item.width
  const height = item.preview.height || item.height
  if (!width || !height) {
    return '1 / 1'
  }
  return `${width} / ${Math.min(Math.max(height, width * 0.5), width * 1.8)}`
}

watch([type, term], () => load(true))

onMounted(() => {
  load(true)
  if (window.matchMedia('(hover: hover)').matches) {
    field.value?.focus()
  }
})

onBeforeUnmount(() => {
  controller?.abort()
  window.clearTimeout(timer)
})
</script>

<template>
  <ModalShell
    :label="title"
    padding="p-0 sm:p-6"
    panel="mt-auto h-[calc(100%-40px)] w-full sm:mt-0 sm:h-[min(680px,100%)] sm:max-w-[600px]"
    @close="emit('close')"
  >
    <div
      data-klipy-picker
      class="flex size-full flex-col overflow-hidden rounded-t-[22px] bg-surface sm:rounded-[24px]"
      :aria-busy="loading || picking"
    >
      <header class="flex shrink-0 flex-col gap-3 px-4 pt-4 sm:px-5">
        <div class="flex items-center justify-between gap-3">
          <h2 class="font-display text-title-sm">{{ title }}</h2>
          <span class="-mr-2">
            <IconButton icon="close" label="Close" :size="20" @click="emit('close')" />
          </span>
        </div>
        <div class="flex flex-wrap items-center gap-2">
          <form class="relative min-w-[200px] flex-1" role="search" @submit.prevent="submit">
            <span class="pointer-events-none absolute top-1/2 left-3.5 -translate-y-1/2 text-mute">
              <AppIcon name="search-outline" :size="16" />
            </span>
            <input
              ref="field"
              v-model="query"
              type="search"
              enterkeyhint="search"
              autocomplete="off"
              spellcheck="false"
              maxlength="100"
              placeholder="Search KLIPY"
              aria-label="Search KLIPY"
              class="h-10 w-full rounded-full bg-tile pr-10 pl-10 text-[15px] outline-none placeholder:text-mute focus:ring-2 focus:ring-accent [&::-webkit-search-cancel-button]:hidden"
              @input="onInput"
            />
            <button
              v-if="query"
              type="button"
              aria-label="Clear search"
              class="absolute top-1/2 right-2 flex size-7 -translate-y-1/2 items-center justify-center rounded-full text-mute hover:bg-hover hover:text-ink"
              @click="clear"
            >
              <AppIcon name="close" :size="14" />
            </button>
          </form>
          <div
            v-if="tabs.length > 1"
            role="tablist"
            aria-label="What to look for"
            class="flex shrink-0 gap-0.5 rounded-full bg-tile p-[3px]"
          >
            <button
              v-for="tab in tabs"
              :key="tab.key"
              type="button"
              role="tab"
              :aria-selected="type === tab.key"
              :data-klipy-type="tab.key"
              class="h-[34px] rounded-full px-3 text-small font-semibold"
              :class="
                type === tab.key ? 'bg-surface text-ink shadow-[0_1px_2px_rgb(0_0_0/0.14)]' : 'text-mute hover:text-ink'
              "
              @click="type = tab.key"
            >
              {{ tab.label }}
            </button>
          </div>
        </div>
        <div
          class="-mx-4 flex [scrollbar-width:none] gap-1.5 overflow-x-auto px-4 pb-1 sm:-mx-5 sm:px-5 [&::-webkit-scrollbar]:hidden"
          aria-label="Topics"
        >
          <button
            v-for="name in TOPICS"
            :key="name"
            type="button"
            :aria-pressed="activeTopic === name"
            class="flex h-8 shrink-0 items-center rounded-full px-3 text-small font-semibold"
            :class="activeTopic === name ? 'bg-primary text-on-primary' : 'bg-tile hover:bg-hover'"
            @click="topic(name)"
          >
            {{ name }}
          </button>
        </div>
      </header>

      <div
        ref="scroller"
        class="min-h-0 flex-1 overflow-y-auto overscroll-contain px-4 pt-2 pb-3 sm:px-5"
        @scroll.passive="fill"
      >
        <div
          v-if="error && items.length === 0"
          class="flex h-full flex-col items-center justify-center gap-3 py-10 text-center"
        >
          <p role="alert" class="max-w-[300px] text-[15px] text-mute">{{ error }}</p>
          <button
            type="button"
            class="h-9 rounded-full bg-tile px-4 text-small font-semibold hover:bg-hover"
            @click="load(true)"
          >
            Try again
          </button>
        </div>
        <div v-else-if="empty" class="flex h-full flex-col items-center justify-center gap-1 py-10 text-center">
          <p class="text-[15px] font-semibold">No {{ noun }} for “{{ term }}”</p>
          <p class="text-small text-mute">Try another search.</p>
        </div>
        <ul v-else class="columns-2 gap-2 sm:columns-3" :aria-label="term ? `${noun} for ${term}` : `Trending ${noun}`">
          <li v-for="item in items" :key="item.slug" class="mb-2 break-inside-avoid">
            <button
              type="button"
              data-klipy-item
              :aria-label="item.title || 'GIF'"
              :disabled="picking"
              class="relative block w-full overflow-hidden rounded-[10px] bg-tile focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent"
              :style="{ aspectRatio: ratio(item) }"
              @click="pick(item)"
            >
              <img
                :src="item.preview.url"
                :alt="item.title"
                loading="lazy"
                decoding="async"
                referrerpolicy="no-referrer"
                draggable="false"
                class="absolute inset-0 size-full object-cover transition-transform duration-200 hover:scale-[1.03] motion-reduce:transition-none"
                :class="item.type === 'stickers' ? 'object-contain p-1.5' : ''"
              />
              <span
                v-if="item.type === 'clips'"
                class="absolute top-1.5 right-1.5 flex size-6 items-center justify-center rounded-full bg-black/60 text-white"
                aria-hidden="true"
              >
                <AppIcon name="volume-high-outline" :size="13" />
              </span>
            </button>
          </li>
          <template v-if="loading">
            <li
              v-for="n in items.length ? 3 : 9"
              :key="`skeleton-${n}`"
              aria-hidden="true"
              class="mb-2 break-inside-avoid rounded-[10px] bg-tile motion-safe:animate-pulse"
              :style="{ height: `${90 + ((n * 37) % 70)}px` }"
            />
          </template>
        </ul>
        <p v-if="error && items.length > 0" role="alert" class="py-3 text-center text-small text-mute">{{ error }}</p>
      </div>

      <footer class="flex h-9 shrink-0 items-center justify-center border-t border-line">
        <img
          src="/img/klipy/powered-by-black.svg"
          alt="Powered by KLIPY"
          class="h-[11px] w-auto opacity-70 dark:hidden"
        />
        <img src="/img/klipy/powered-by-white.svg" alt="" class="hidden h-[11px] w-auto opacity-70 dark:block" />
      </footer>
    </div>
  </ModalShell>
</template>
