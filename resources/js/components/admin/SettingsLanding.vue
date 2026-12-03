<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import AdminSwitchRow from '@/components/admin/AdminSwitchRow.vue'
import { useLandingCreatorSearch, useLandingQualifying } from '@/composables/useAdminServer'
import type { LandingCreatorRow, SettingsLanding } from '@/types/admin'
import { formatCount } from '@/utils/format'

const props = defineProps<{
  known: LandingCreatorRow[]
  max: number
  mosaicMinimum: number
  likesValid: boolean
}>()

const model = defineModel<SettingsLanding>({ required: true })

const info = ref(new Map<string, LandingCreatorRow>())
const query = ref('')
const term = ref('')
const likes = ref(model.value.min_likes)
const dragging = ref<number | null>(null)
let likesTimer: ReturnType<typeof setTimeout> | undefined
let termTimer: ReturnType<typeof setTimeout> | undefined

watch(
  () => props.known,
  (rows) => {
    for (const row of rows) {
      info.value.set(row.id, row)
    }
  },
  { immediate: true },
)

watch(
  () => model.value.min_likes,
  (value) => {
    clearTimeout(likesTimer)
    likesTimer = setTimeout(() => (likes.value = value), 400)
  },
)

watch(query, (value) => {
  clearTimeout(termTimer)
  termTimer = setTimeout(() => (term.value = value), 250)
})

onBeforeUnmount(() => {
  clearTimeout(likesTimer)
  clearTimeout(termTimer)
})

const qualifying = useLandingQualifying(likes, () => model.value.show_popular && props.likesValid)
const search = useLandingCreatorSearch(term)

const full = computed(() => model.value.creators.length >= props.max)
const results = computed(() => (query.value.trim() ? (search.data.value ?? []) : []))
const rows = computed(() =>
  model.value.creators.map(
    (id) => info.value.get(id) ?? { id, username: id, display_name: id, avatar: null, posts: 0, problem: null },
  ),
)

const qualifyingText = computed(() => {
  const count = qualifying.data.value?.count
  if (count === undefined) {
    return ''
  }
  const base = `${formatCount(count)} ${count === 1 ? 'photo qualifies' : 'photos qualify'} right now.`
  return count < props.mosaicMinimum
    ? `${base} The mosaic needs ${props.mosaicMinimum}, so the page shows your banner or a gradient until then.`
    : base
})

function resultLabel(row: LandingCreatorRow): string {
  if (model.value.creators.includes(row.id)) {
    return 'Added'
  }
  if (row.problem) {
    return row.problem
  }
  return full.value ? 'List is full' : 'Add'
}

function add(row: LandingCreatorRow) {
  if (row.problem || full.value || model.value.creators.includes(row.id)) {
    return
  }
  info.value.set(row.id, row)
  model.value.creators = [...model.value.creators, row.id]
  query.value = ''
  term.value = ''
}

function remove(id: string) {
  model.value.creators = model.value.creators.filter((item) => item !== id)
}

function move(from: number, to: number) {
  if (to < 0 || to >= model.value.creators.length || from === to) {
    return
  }
  const list = [...model.value.creators]
  const [item] = list.splice(from, 1)
  list.splice(to, 0, item)
  model.value.creators = list
}

async function onKey(event: KeyboardEvent, id: string) {
  if (event.key !== 'ArrowUp' && event.key !== 'ArrowDown') {
    return
  }
  event.preventDefault()
  const from = model.value.creators.indexOf(id)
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
  <div class="flex flex-col">
    <AdminSwitchRow
      v-model="model.show_popular"
      label="Show popular photos"
      hint="Public photos from people on this server fill the background behind the sign up card. Sensitive posts never show."
    />
    <template v-if="model.show_popular">
      <div class="flex items-center gap-3.5 border-t border-line py-3">
        <label for="st-min-likes" class="flex min-w-0 flex-1 flex-col">
          <span class="font-semibold">Minimum likes</span>
          <span class="text-small text-mute">A photo needs at least this many likes in the past week</span>
        </label>
        <input
          id="st-min-likes"
          v-model.number="model.min_likes"
          type="number"
          min="0"
          max="100000"
          inputmode="numeric"
          class="h-11 w-[96px] rounded-xl border border-edge bg-surface px-3 text-right text-[15px] tabular-nums"
          :aria-invalid="!likesValid"
        />
      </div>
      <p class="mb-3 min-h-lh text-small text-mute" aria-live="polite">{{ likesValid ? qualifyingText : '' }}</p>
    </template>
  </div>

  <div class="flex flex-col gap-2.5 border-t border-line pt-4">
    <div class="flex items-baseline justify-between gap-3">
      <h3 class="text-body-lg font-semibold">Featured Creators</h3>
      <span class="text-small text-mute tabular-nums">{{ model.creators.length }} of {{ max }}</span>
    </div>
    <p class="-mt-1.5 text-small text-mute">
      Shown below the sign up card with their newest public photo. They skip the like minimum.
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
          <span class="truncate text-[14px] font-semibold">{{ row.display_name }}</span>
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
          <span class="truncate font-semibold">{{ row.display_name }}</span>
          <span class="truncate text-small text-mute">@{{ row.username }} · {{ formatCount(row.posts) }} posts</span>
          <span v-if="row.problem" class="text-small text-like">{{ row.problem }}, not shown on the landing page</span>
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
</template>
