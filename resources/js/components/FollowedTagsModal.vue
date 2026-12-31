<script setup lang="ts">
import { useQueryClient } from '@tanstack/vue-query'
import { computed, nextTick, onBeforeUnmount, reactive, ref, watch } from 'vue'
import { RouterLink, useRoute } from 'vue-router'
import { keys } from '@/api/keys'
import { followTag, unfollowTag } from '@/api/tags'
import AppIcon from '@/components/AppIcon.vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import { useFollowedTags } from '@/composables/useFollowedTags'
import { pluralize } from '@/utils/format'

const props = withDefaults(
  defineProps<{
    pick?: boolean
    active?: string | null
  }>(),
  {
    pick: false,
    active: null,
  },
)

const emit = defineEmits<{
  close: []
  pick: [name: string]
}>()

const route = useRoute()
const queryClient = useQueryClient()
const { query, tags } = useFollowedTags()

const text = ref('')
const scroller = ref<HTMLElement | null>(null)
const unfollowed = reactive(new Set<string>())
const busy = reactive(new Set<string>())
let changed = false

const term = computed(() => text.value.trim().replace(/^#/, '').toLowerCase())
const visible = computed(() =>
  term.value ? tags.value.filter((tag) => tag.name.toLowerCase().includes(term.value)) : tags.value,
)
const countLabel = computed(() => {
  const count = tags.value.length
  return query.hasNextPage.value ? `${count}+ hashtags` : pluralize(count, 'hashtag', 'hashtags')
})

function loadMore() {
  if (query.hasNextPage.value && !query.isFetchingNextPage.value) {
    query.fetchNextPage()
  }
}

function onScroll() {
  const el = scroller.value
  if (el && el.scrollHeight - el.scrollTop - el.clientHeight <= 200) {
    loadMore()
  }
}

async function toggle(name: string) {
  if (busy.has(name)) {
    return
  }
  busy.add(name)
  const following = !unfollowed.has(name)
  try {
    if (following) {
      await unfollowTag(name)
      unfollowed.add(name)
    } else {
      await followTag(name)
      unfollowed.delete(name)
    }
    changed = true
  } catch {
    return
  } finally {
    busy.delete(name)
  }
}

function close() {
  emit('close')
}

function choose(name: string) {
  if (props.pick) {
    emit('pick', name)
    close()
  }
}

watch(
  () => [term.value, tags.value.length, query.hasNextPage.value] as const,
  async ([value]) => {
    if (value) {
      loadMore()
      return
    }
    await nextTick()
    onScroll()
  },
)

watch(
  () => route.fullPath,
  () => close(),
)

onBeforeUnmount(() => {
  if (changed) {
    queryClient.invalidateQueries({ queryKey: keys.followedTags() })
  }
})
</script>

<template>
  <ModalShell label="Followed hashtags" panel="w-full max-w-[420px]" @close="close">
    <div class="flex h-[min(640px,calc(100dvh-3rem))] w-full flex-col overflow-hidden rounded-2xl bg-surface">
      <header class="relative flex h-14 shrink-0 items-center justify-center border-b border-line">
        <h2 class="text-[16px] font-semibold">Followed hashtags</h2>
        <span class="absolute top-1.5 right-1.5">
          <IconButton icon="close" label="Close" @click="close" />
        </span>
      </header>

      <div class="shrink-0 px-4 pt-3 pb-1">
        <label class="flex h-10 items-center gap-2 rounded-full bg-tile px-3.5 text-mute">
          <AppIcon name="search-outline" :size="16" />
          <input
            v-model="text"
            type="search"
            placeholder="Search"
            aria-label="Search followed hashtags"
            class="min-w-0 flex-1 bg-transparent text-[15px] text-ink outline-none placeholder:text-mute [&::-webkit-search-cancel-button]:hidden"
          />
          <button
            v-if="text"
            type="button"
            aria-label="Clear search"
            class="-mr-2 flex size-8 items-center justify-center rounded-full hover:bg-screen"
            @click="text = ''"
          >
            <AppIcon name="close" :size="16" />
          </button>
        </label>
      </div>

      <p v-if="tags.length" class="shrink-0 px-4 pt-1.5 text-caption text-mute">{{ countLabel }}</p>

      <div ref="scroller" class="flex min-h-0 flex-1 flex-col overflow-y-auto px-4 pb-2" @scroll.passive="onScroll">
        <div
          v-if="query.isPending.value"
          class="flex animate-pulse flex-col gap-4 py-3 motion-reduce:animate-none"
          aria-hidden="true"
        >
          <div v-for="n in 6" :key="n" class="flex items-center gap-3">
            <span class="size-10 rounded-lg bg-tile" />
            <span class="h-3.5 flex-1 rounded-full bg-tile" />
          </div>
        </div>

        <div v-else-if="query.isError.value" class="flex flex-col items-center gap-2 py-8 text-center text-mute">
          <p>Hashtags did not load.</p>
          <button type="button" class="min-h-touch font-semibold text-accent" @click="query.refetch()">
            Try again
          </button>
        </div>

        <p v-else-if="!tags.length" class="py-8 text-center text-pretty text-mute">
          You don't follow any hashtags yet.
        </p>

        <p v-else-if="!visible.length && !query.hasNextPage.value" class="py-8 text-center text-pretty text-mute">
          No followed hashtags match “{{ text.trim() }}”.
        </p>

        <ul v-else class="flex flex-col">
          <li v-for="tag in visible" :key="tag.name" class="flex min-h-14 items-center gap-3">
            <component
              :is="props.pick ? 'button' : RouterLink"
              v-bind="
                props.pick
                  ? { type: 'button', 'aria-current': tag.name === props.active ? 'true' : undefined }
                  : { to: { name: 'tag', params: { name: tag.name } } }
              "
              class="flex min-w-0 flex-1 items-center gap-3 text-left"
              @click="choose(tag.name)"
            >
              <span
                aria-hidden="true"
                class="flex size-10 shrink-0 items-center justify-center rounded-lg text-[16px] font-bold"
                :class="props.pick && tag.name === props.active ? 'bg-primary text-on-primary' : 'bg-tile text-mute'"
              >
                #
              </span>
              <span class="truncate font-semibold">#{{ tag.name }}</span>
            </component>
            <button
              type="button"
              :aria-pressed="!unfollowed.has(tag.name)"
              :aria-label="unfollowed.has(tag.name) ? `Follow #${tag.name}` : `Unfollow #${tag.name}`"
              :disabled="busy.has(tag.name)"
              class="h-[34px] shrink-0 rounded-full px-3.5 text-small font-semibold disabled:opacity-50"
              :class="unfollowed.has(tag.name) ? 'bg-primary text-on-primary' : 'border-[1.5px] border-ink'"
              @click="toggle(tag.name)"
            >
              {{ unfollowed.has(tag.name) ? 'Follow' : 'Following' }}
            </button>
          </li>
        </ul>

        <div
          v-if="query.isFetchingNextPage.value"
          role="status"
          aria-label="Loading more"
          class="flex justify-center py-3"
        >
          <span
            aria-hidden="true"
            class="size-[18px] animate-spin rounded-full border-2 border-line border-t-mute motion-reduce:animate-none"
          />
        </div>
      </div>
    </div>
  </ModalShell>
</template>
