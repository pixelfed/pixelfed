<script setup lang="ts">
import { useQuery } from '@tanstack/vue-query'
import { computed, nextTick, ref } from 'vue'
import { fetchRecentHashtags, type RecentHashtagSet } from '@/api/compose'
import { keys } from '@/api/keys'
import DropdownMenu from '@/components/DropdownMenu.vue'
import { useLayout } from '@/composables/useLayout'
import { formatDate, pluralize, timeAgo } from '@/utils/format'
import { appendTags, missingTags } from '@/utils/recentTags'

const props = defineProps<{
  caption: string
  limit: number
  field: HTMLTextAreaElement | null
}>()

const emit = defineEmits<{
  update: [caption: string]
}>()

interface Row {
  set: RecentHashtagSet
  label: string
  from: string
  when: string
  missing: string[]
  next: string
  reason: string
}

const { isCompact } = useLayout()
const recent = useQuery({
  queryKey: keys.recentHashtags(),
  queryFn: fetchRecentHashtags,
  staleTime: 5 * 60_000,
  retry: false,
})
const announced = ref('')

const rows = computed<Row[]>(() =>
  (recent.data.value ?? []).map((set, index) => {
    const missing = missingTags(props.caption, set.tags)
    const next = missing.length ? appendTags(props.caption, missing) : props.caption
    const reason = !missing.length
      ? 'Already in your caption'
      : next.length > props.limit
        ? 'Too long for your caption'
        : ''
    return {
      set,
      label: index === 0 ? 'Your last post' : formatDate(set.created_at),
      from: index === 0 ? 'your last post' : `your post from ${formatDate(set.created_at)}`,
      when: timeAgo(set.created_at, 'short'),
      missing,
      next,
      reason,
    }
  }),
)

function itemLabel(row: Row): string {
  return row.reason
    ? `${row.set.tags.join(' ')} from ${row.from}. ${row.reason}`
    : `Add ${row.missing.join(' ')} from ${row.from}`
}

async function add(row: Row, close: () => void) {
  if (row.reason) {
    return
  }
  emit('update', row.next)
  close()
  announced.value = `Added ${pluralize(row.missing.length, 'hashtag', 'hashtags')}`
  await nextTick()
  const field = props.field
  if (field) {
    field.focus()
    field.setSelectionRange(field.value.length, field.value.length)
  }
}
</script>

<template>
  <DropdownMenu
    v-if="rows.length"
    label="Hashtags from recent posts"
    title="Hashtags from recent posts"
    align="start"
    :width="360"
  >
    <template #trigger="{ toggle, expanded }">
      <button
        type="button"
        aria-haspopup="menu"
        :aria-expanded="expanded"
        class="flex h-9 shrink-0 items-center gap-1.5 rounded-full pr-3 pl-2.5 text-[13px] font-semibold focus-visible:ring-2 focus-visible:ring-accent focus-visible:outline-none"
        :class="expanded ? 'bg-hover text-ink' : 'text-mute hover:bg-hover hover:text-ink'"
        data-recent-tags
        @click="toggle"
      >
        <span aria-hidden="true" class="text-[18px] leading-none font-bold">#</span>
        Recent tags
      </button>
    </template>
    <template #default="{ close }">
      <p v-if="!isCompact" role="presentation" class="px-2.5 pt-1.5 pb-1 text-small font-semibold text-mute">
        Hashtags from recent posts
      </p>
      <button
        v-for="row in rows"
        :key="row.set.id"
        type="button"
        role="menuitem"
        :disabled="!!row.reason"
        :aria-label="itemLabel(row)"
        class="flex w-full shrink-0 items-start gap-3 rounded-xl p-2.5 text-left outline-none hover:bg-tile focus-visible:bg-tile disabled:opacity-50 disabled:hover:bg-transparent"
        data-recent-tags-set
        @click="add(row, close)"
      >
        <img
          v-if="row.set.thumb"
          :src="row.set.thumb"
          alt=""
          class="size-11 shrink-0 rounded-lg bg-tile object-cover"
          loading="lazy"
        />
        <span
          v-else
          aria-hidden="true"
          class="flex size-11 shrink-0 items-center justify-center rounded-lg bg-tile text-[18px] font-bold text-mute"
        >
          #
        </span>
        <span class="flex min-w-0 flex-1 flex-col gap-0.5">
          <span class="text-caption text-mute">{{ row.label }} · {{ row.when }}</span>
          <span class="text-[14px] leading-[1.45] font-semibold [overflow-wrap:anywhere]">
            <template v-for="tag in row.set.tags" :key="tag">
              <span :class="row.missing.includes(tag) ? 'text-accent' : 'text-mute'">{{ tag }}</span>
              {{ ' ' }}
            </template>
          </span>
          <span v-if="row.reason" class="text-caption text-mute">{{ row.reason }}</span>
        </span>
      </button>
      <p role="presentation" class="px-2.5 pt-1 pb-2 text-caption text-mute">
        Tap a post to add its hashtags. Ones already in your caption are skipped.
      </p>
    </template>
  </DropdownMenu>
  <span class="sr-only" role="status">{{ announced }}</span>
</template>
