<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import EmojiText from '@/components/EmojiText.vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import { useLandingCreatorSearch } from '@/composables/useAdminServer'
import type { LandingCreatorRow } from '@/types/admin'
import { formatCount } from '@/utils/format'
import { primaryButton } from '@/utils/form'

const props = defineProps<{
  info: Map<string, LandingCreatorRow>
  max: number
}>()

const emit = defineEmits<{
  close: []
  found: [row: LandingCreatorRow]
}>()

const model = defineModel<string[]>({ required: true })

const query = ref('')
const term = ref('')
const dragging = ref<number | null>(null)
let termTimer: ReturnType<typeof setTimeout> | undefined

watch(query, (value) => {
  clearTimeout(termTimer)
  termTimer = setTimeout(() => (term.value = value), 250)
})

onBeforeUnmount(() => clearTimeout(termTimer))

const search = useLandingCreatorSearch(term)

const full = computed(() => model.value.length >= props.max)
const results = computed(() => (query.value.trim() ? (search.data.value ?? []) : []))
const rows = computed(() =>
  model.value.map(
    (id) => props.info.get(id) ?? { id, username: id, display_name: id, avatar: null, posts: 0, problem: null },
  ),
)

function resultLabel(row: LandingCreatorRow): string {
  if (model.value.includes(row.id)) {
    return 'Added'
  }
  if (row.problem) {
    return row.problem
  }
  return full.value ? 'List is full' : 'Add'
}

function add(row: LandingCreatorRow) {
  if (row.problem || full.value || model.value.includes(row.id)) {
    return
  }
  emit('found', row)
  model.value = [...model.value, row.id]
  query.value = ''
  term.value = ''
}

function remove(id: string) {
  model.value = model.value.filter((item) => item !== id)
}

function move(from: number, to: number) {
  if (to < 0 || to >= model.value.length || from === to) {
    return
  }
  const list = [...model.value]
  const [item] = list.splice(from, 1)
  list.splice(to, 0, item)
  model.value = list
}

async function onKey(event: KeyboardEvent, id: string) {
  if (event.key !== 'ArrowUp' && event.key !== 'ArrowDown') {
    return
  }
  event.preventDefault()
  const from = model.value.indexOf(id)
  move(from, from + (event.key === 'ArrowUp' ? -1 : 1))
  await nextTick()
  document.querySelector<HTMLElement>(`[data-creator-handle="${id}"]`)?.focus()
}

function onDrop(index: number) {
  if (dragging.value !== null) {
    move(dragging.value, index)
  }
  dragging.value = null
}
</script>

<template>
  <ModalShell label="Featured Creators" panel="w-full max-w-[560px]" @close="emit('close')">
    <div class="flex max-h-full w-full flex-col overflow-hidden rounded-tile bg-surface">
      <header class="flex h-16 shrink-0 items-center justify-between gap-3 border-b border-line pr-3 pl-7">
        <h2 class="truncate font-display text-title-sm">Featured Creators</h2>
        <IconButton icon="close" label="Close" @click="emit('close')" />
      </header>
      <div class="flex min-h-0 flex-col gap-2.5 overflow-y-auto px-7 py-5">
        <p class="m-0 text-small text-mute">
          Up to {{ max }} people, shared by every layout. Each shows with their newest public photo and skips the like
          minimum.
        </p>

        <label class="relative flex items-center">
          <span class="sr-only">Find an account to feature</span>
          <AppIcon name="search-outline" :size="18" class="pointer-events-none absolute left-3.5 text-mute" />
          <input
            v-model="query"
            type="search"
            placeholder="Find an account on this server"
            autocomplete="off"
            :disabled="full"
            class="h-11 w-full rounded-xl border border-edge bg-surface pr-3.5 pl-10 text-[15px] outline-none focus-visible:border-ink disabled:opacity-60"
          />
        </label>

        <ul
          v-if="results.length"
          aria-label="Accounts"
          class="flex flex-col rounded-2xl border border-line bg-surface p-1.5"
        >
          <li v-for="row in results" :key="row.id" class="flex items-center gap-3 rounded-[10px] px-2.5 py-2">
            <Avatar :src="row.avatar" :name="row.username" :size="32" />
            <span class="flex min-w-0 flex-1 flex-col">
              <span class="truncate text-[14px] font-semibold">
                <EmojiText :text="row.display_name" :emojis="row.emojis" />
              </span>
              <span class="truncate text-caption text-mute">@{{ row.username }}</span>
            </span>
            <button
              v-if="resultLabel(row) === 'Add'"
              type="button"
              class="flex min-h-touch items-center px-2 text-small font-semibold text-accent"
              :aria-label="`Feature @${row.username}`"
              @click="add(row)"
            >
              Add
            </button>
            <span v-else class="px-2 text-small text-mute">{{ resultLabel(row) }}</span>
          </li>
        </ul>
        <p v-else-if="query.trim() && search.isFetched.value && !search.isFetching.value" class="text-small text-mute">
          No accounts match.
        </p>

        <div class="flex items-baseline justify-between gap-3 pt-2">
          <h3 class="text-[15px] font-semibold">Your list</h3>
          <span class="text-small text-mute tabular-nums">{{ model.length }} of {{ max }}</span>
        </div>
        <p v-if="!rows.length" class="py-2 text-small text-mute">No one is featured yet.</p>
        <ol v-else aria-label="Featured Creators" class="flex flex-col">
          <li
            v-for="(row, index) in rows"
            :key="row.id"
            draggable="true"
            class="flex items-center gap-3 border-t border-line py-2.5 first:border-t-0"
            :class="dragging === index ? 'opacity-50' : ''"
            @dragstart="dragging = index"
            @dragend="dragging = null"
            @dragover.prevent
            @drop.prevent="onDrop(index)"
          >
            <button
              type="button"
              :data-creator-handle="row.id"
              class="flex size-9 shrink-0 cursor-grab items-center justify-center rounded-lg text-mute hover:bg-hover"
              :aria-label="`Move @${row.username}, position ${index + 1} of ${rows.length}. Use the arrow keys.`"
              @keydown="onKey($event, row.id)"
            >
              <AppIcon name="menu-outline" :size="18" />
            </button>
            <Avatar :src="row.avatar" :name="row.username" :size="40" />
            <span class="flex min-w-0 flex-1 flex-col">
              <span class="truncate font-semibold">
                <EmojiText :text="row.display_name" :emojis="row.emojis" />
              </span>
              <span class="truncate text-small text-mute">
                @{{ row.username }} · {{ formatCount(row.posts) }} posts
              </span>
              <span v-if="row.problem" class="text-small text-like">
                {{ row.problem }}, not shown on the landing page
              </span>
            </span>
            <button
              type="button"
              class="flex size-9 shrink-0 items-center justify-center rounded-lg text-mute hover:bg-hover"
              :aria-label="`Remove @${row.username}`"
              @click="remove(row.id)"
            >
              <AppIcon name="close" :size="18" />
            </button>
          </li>
        </ol>
        <p v-if="rows.length > 1" class="text-small text-mute">
          Drag to change the order, or use the arrow keys on a handle.
        </p>
      </div>
      <footer class="flex shrink-0 items-center justify-between gap-3 border-t border-line px-7 py-4">
        <span class="text-small text-mute">Changes save with the rest of your settings.</span>
        <button type="button" :class="primaryButton" @click="emit('close')">Done</button>
      </footer>
    </div>
  </ModalShell>
</template>
