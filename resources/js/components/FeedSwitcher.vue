<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { FEEDS, type FeedType } from '@/api/timelines'
import AppIcon from '@/components/AppIcon.vue'
import FollowedTagsModal from '@/components/FollowedTagsModal.vue'
import { useFeed } from '@/composables/useFeed'
import { useFollowedTags } from '@/composables/useFollowedTags'
import { useSession } from '@/composables/useSession'
import type { IconName } from '@/utils/ionicons'

const props = withDefaults(
  defineProps<{
    size?: 'md' | 'sm'
    align?: 'start' | 'center'
  }>(),
  {
    size: 'md',
    align: 'start',
  },
)

const FEED_ICONS: Record<FeedType, IconName> = {
  home: 'home-outline',
  local: 'people-outline',
  public: 'earth-outline',
}

const PREVIEW = 3

const { feed, setFeed } = useFeed()
const { user } = useSession()
const open = ref(false)
const opened = ref(false)
const showAll = ref(false)
const root = ref<HTMLElement | null>(null)
const { query: tagQuery, tags } = useFollowedTags(() => opened.value && !!user.value)

const preview = computed(() => tags.value.slice(0, PREVIEW))
const moreLabel = computed(() => {
  if (tagQuery.hasNextPage.value) {
    return 'See all'
  }
  const rest = tags.value.length - PREVIEW
  return rest > 0 ? `+${rest} more` : ''
})

const options = computed(() =>
  (Object.keys(FEEDS) as FeedType[]).map((key) => ({ key, label: FEEDS[key].label, icon: FEED_ICONS[key] })),
)

const label = computed(() => FEEDS[feed.value].label)

function choose(key: FeedType) {
  setFeed(key)
  open.value = false
}

function toggle() {
  open.value = !open.value
  if (open.value) {
    opened.value = true
  }
}

function seeAll() {
  open.value = false
  showAll.value = true
}

function onDocumentClick(event: MouseEvent) {
  if (root.value && !root.value.contains(event.target as Node)) {
    open.value = false
  }
}

onMounted(() => document.addEventListener('click', onDocumentClick))
onBeforeUnmount(() => document.removeEventListener('click', onDocumentClick))
</script>

<template>
  <div ref="root" class="relative" @keydown.esc="open = false">
    <button
      type="button"
      :aria-label="`${label} feed, switch feed`"
      aria-haspopup="menu"
      :aria-expanded="open"
      class="inline-flex min-h-touch items-center gap-1.5 font-display"
      :class="props.size === 'sm' ? 'text-title-sm' : 'text-title'"
      @click="toggle"
    >
      {{ label }}
      <AppIcon name="chevron-down" :size="props.size === 'sm' ? 15 : 16" />
    </button>

    <div
      v-if="open"
      role="menu"
      class="absolute top-full z-20 mt-1 flex w-70 flex-col rounded-2xl border border-line bg-surface p-1.5 shadow-dock"
      :class="props.align === 'center' ? 'left-1/2 -translate-x-1/2' : 'left-0'"
    >
      <button
        v-for="option in options"
        :key="option.key"
        type="button"
        role="menuitemradio"
        :aria-checked="option.key === feed"
        class="flex min-h-touch items-center gap-3 rounded-xl px-3 text-left text-body hover:bg-tile"
        :class="option.key === feed ? 'font-semibold' : ''"
        @click="choose(option.key)"
      >
        <AppIcon :name="option.icon" :size="20" />
        <span class="flex-1">{{ option.label }}</span>
        <AppIcon v-if="option.key === feed" name="checkmark" :size="18" />
      </button>

      <template v-if="user">
        <div role="separator" class="mx-3 my-1.5 h-px bg-line" />
        <p class="px-3 pt-1 pb-1.5 text-caption font-semibold text-mute">Followed hashtags</p>

        <div
          v-if="tagQuery.isPending.value"
          role="status"
          aria-label="Loading followed hashtags"
          class="flex flex-wrap gap-1.5 px-3 pb-2.5"
        >
          <span
            v-for="width in [76, 120, 104]"
            :key="width"
            aria-hidden="true"
            class="h-[30px] animate-pulse rounded-full bg-tile motion-reduce:animate-none"
            :style="{ width: `${width}px` }"
          />
        </div>

        <p v-else-if="tagQuery.isError.value" class="px-3 pb-2.5 text-small text-mute">
          Hashtags didn't load.
          <button type="button" class="font-semibold text-accent" @click="tagQuery.refetch()">Try again</button>
        </p>

        <p v-else-if="!tags.length" class="px-3 pb-2.5 text-small leading-[1.45] text-mute">
          Hashtags you follow show up here.
          <RouterLink :to="{ name: 'search' }" class="font-semibold text-accent" @click="open = false">
            Find hashtags
          </RouterLink>
        </p>

        <div v-else class="flex flex-wrap gap-1.5 px-3 pb-2.5">
          <RouterLink
            v-for="tag in preview"
            :key="tag.name"
            role="menuitem"
            :to="{ name: 'tag', params: { name: tag.name } }"
            :title="`#${tag.name}`"
            class="inline-flex h-[30px] max-w-full items-center rounded-full bg-tile px-[11px] text-small font-semibold hover:bg-hover"
            @click="open = false"
          >
            <span class="truncate">#{{ tag.name }}</span>
          </RouterLink>
          <button
            v-if="moreLabel"
            type="button"
            role="menuitem"
            class="inline-flex h-[30px] items-center rounded-full border border-edge px-[11px] text-small font-semibold hover:bg-tile"
            @click="seeAll"
          >
            {{ moreLabel }}
          </button>
        </div>
      </template>
    </div>

    <FollowedTagsModal v-if="showAll" @close="showAll = false" />
  </div>
</template>
