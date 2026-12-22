<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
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

const { t } = useI18n()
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

function canAdd(row: LandingCreatorRow): boolean {
  return !model.value.includes(row.id) && !row.problem && !full.value
}

function resultLabel(row: LandingCreatorRow): string {
  if (model.value.includes(row.id)) {
    return t('webui.common.added')
  }
  if (row.problem) {
    return row.problem
  }
  return t('webui.admin.landing_creators_modal.list_full')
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
  <ModalShell
    :label="t('webui.admin.landing_creators_modal.title')"
    panel="w-full max-w-[560px]"
    @close="emit('close')"
  >
    <div class="flex max-h-full w-full flex-col overflow-hidden rounded-tile bg-surface">
      <header class="flex h-16 shrink-0 items-center justify-between gap-3 border-b border-line pr-3 pl-7">
        <h2 class="truncate font-display text-title-sm">{{ t('webui.admin.landing_creators_modal.title') }}</h2>
        <IconButton icon="close" :label="t('webui.common.close')" @click="emit('close')" />
      </header>
      <div class="flex min-h-0 flex-col gap-2.5 overflow-y-auto px-7 py-5">
        <p class="m-0 text-small text-mute">
          {{ t('webui.admin.landing_creators_modal.intro', { max }) }}
        </p>

        <label class="relative flex items-center">
          <span class="sr-only">{{ t('webui.admin.landing_creators_modal.search_label') }}</span>
          <AppIcon name="search-outline" :size="18" class="pointer-events-none absolute left-3.5 text-mute" />
          <input
            v-model="query"
            type="search"
            :placeholder="t('webui.admin.landing_creators_modal.search_placeholder')"
            autocomplete="off"
            :disabled="full"
            class="h-11 w-full rounded-xl border border-edge bg-surface pr-3.5 pl-10 text-[15px] outline-none focus-visible:border-ink disabled:opacity-60"
          />
        </label>

        <ul
          v-if="results.length"
          :aria-label="t('webui.common.accounts')"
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
              v-if="canAdd(row)"
              type="button"
              class="flex min-h-touch items-center px-2 text-small font-semibold text-accent"
              :aria-label="t('webui.admin.landing_creators_modal.feature_label', { username: row.username })"
              @click="add(row)"
            >
              {{ t('webui.common.add') }}
            </button>
            <span v-else class="px-2 text-small text-mute">{{ resultLabel(row) }}</span>
          </li>
        </ul>
        <p v-else-if="query.trim() && search.isFetched.value && !search.isFetching.value" class="text-small text-mute">
          {{ t('webui.admin.landing_creators_modal.no_match') }}
        </p>

        <div class="flex items-baseline justify-between gap-3 pt-2">
          <h3 class="text-[15px] font-semibold">{{ t('webui.admin.landing_creators_modal.your_list') }}</h3>
          <span class="text-small text-mute tabular-nums">
            {{ t('webui.admin.landing_creators_modal.list_count', { count: model.length, max }) }}
          </span>
        </div>
        <p v-if="!rows.length" class="py-2 text-small text-mute">{{ t('webui.admin.landing_creators_modal.empty') }}</p>
        <ol v-else :aria-label="t('webui.admin.landing_creators_modal.title')" class="flex flex-col">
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
              :aria-label="
                t('webui.admin.landing_creators_modal.move_label', {
                  username: row.username,
                  position: index + 1,
                  total: rows.length,
                })
              "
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
                {{
                  t('webui.admin.landing_creators_modal.posts_line', {
                    username: row.username,
                    count: formatCount(row.posts),
                  })
                }}
              </span>
              <span v-if="row.problem" class="text-small text-like">
                {{ t('webui.admin.landing_creators_modal.problem', { problem: row.problem }) }}
              </span>
            </span>
            <button
              type="button"
              class="flex size-9 shrink-0 items-center justify-center rounded-lg text-mute hover:bg-hover"
              :aria-label="t('webui.admin.landing_creators_modal.remove_label', { username: row.username })"
              @click="remove(row.id)"
            >
              <AppIcon name="close" :size="18" />
            </button>
          </li>
        </ol>
        <p v-if="rows.length > 1" class="text-small text-mute">
          {{ t('webui.admin.landing_creators_modal.drag_hint') }}
        </p>
      </div>
      <footer class="flex shrink-0 items-center justify-between gap-3 border-t border-line px-7 py-4">
        <span class="text-small text-mute">{{ t('webui.admin.landing_creators_modal.save_note') }}</span>
        <button type="button" :class="primaryButton" @click="emit('close')">{{ t('webui.common.done') }}</button>
      </footer>
    </div>
  </ModalShell>
</template>
