<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import GroupPostCard from '@/components/groups/GroupPostCard.vue'
import GroupPostRow from '@/components/groups/GroupPostRow.vue'
import GroupPostTile from '@/components/groups/GroupPostTile.vue'
import { useInfiniteScroll } from '@/composables/useInfiniteScroll'
import type { GroupMediaLayout, GroupPost } from '@/types/groups'
import type { CursorPage } from '@/types/pixelfed'
import { groupPostPreview, type GroupPostPreview } from '@/utils/groups'

const props = withDefaults(
  defineProps<{
    pages: CursorPage<GroupPost>[] | undefined
    pending: boolean
    error: boolean
    hasNext: boolean
    fetchingNext: boolean
    canInteract?: boolean
    canModerate?: boolean
    showGroup?: boolean
    empty?: string
    layout?: GroupMediaLayout | null
    canComment?: boolean
    variant?: 'full' | 'compact' | 'cards'
  }>(),
  {
    layout: null,
    variant: 'full',
    canComment: false,
    canInteract: false,
    canModerate: false,
    showGroup: false,
    empty: undefined,
  },
)

const emit = defineEmits<{
  more: []
}>()

const { t } = useI18n()
const sentinel = ref<HTMLElement | null>(null)
const posts = computed(() => props.pages?.flatMap((page) => page.data) ?? [])

function estimate(preview: GroupPostPreview): number {
  const lines = (text: string, per: number, max: number) => Math.min(max, Math.ceil(text.length / per))
  if (preview.image) {
    return 120 + 440 / preview.aspect + lines(preview.headline, 42, 3) * 22 + (preview.excerpt ? 40 : 0)
  }
  return 110 + lines(preview.headline, 34, 4) * 25 + lines(preview.excerpt, 52, 6) * 22
}

const columns = computed(() => {
  const lists: GroupPost[][] = [[], []]
  const heights = [0, 0]
  for (const post of posts.value) {
    const preview = groupPostPreview(post)
    const side = heights[0] <= heights[1] ? 0 : 1
    lists[side].push(post)
    heights[side] += estimate(preview)
  }
  return lists
})

useInfiniteScroll(sentinel, () => {
  if (props.hasNext && !props.fetchingNext) {
    emit('more')
  }
})
</script>

<template>
  <div class="flex flex-col">
    <div
      v-if="pending && variant === 'compact'"
      class="flex flex-col gap-2"
      aria-busy="true"
      :aria-label="t('webui.groups.group_post_list.loading_label')"
    >
      <div v-for="index in 5" :key="index" class="flex items-center gap-3.5 p-3">
        <span class="size-11 shrink-0 self-start rounded-xl bg-tile" />
        <span class="flex flex-1 flex-col gap-2">
          <span class="h-3 w-40 rounded-full bg-tile" />
          <span class="h-4 w-4/5 rounded-full bg-tile" />
          <span class="h-3 w-2/5 rounded-full bg-tile" />
        </span>
      </div>
    </div>

    <div
      v-else-if="pending && variant === 'cards'"
      class="grid grid-cols-2 gap-5"
      aria-busy="true"
      :aria-label="t('webui.groups.group_post_list.loading_label')"
    >
      <div v-for="index in 4" :key="index" class="flex flex-col gap-3 rounded-[22px] bg-tile p-5">
        <span class="aspect-[16/10] rounded-xl bg-screen" />
        <span class="h-4 w-4/5 rounded-full bg-screen" />
        <span class="h-3 w-2/5 rounded-full bg-screen" />
      </div>
    </div>

    <div
      v-else-if="pending"
      class="flex flex-col gap-8"
      aria-busy="true"
      :aria-label="t('webui.groups.group_post_list.loading_label')"
    >
      <div v-for="index in 3" :key="index" class="flex flex-col gap-3">
        <div class="flex items-center gap-3">
          <span class="size-10 rounded-full bg-tile" />
          <span class="flex flex-col gap-1.5">
            <span class="h-3.5 w-28 rounded-full bg-tile" />
            <span class="h-3 w-16 rounded-full bg-tile" />
          </span>
        </div>
        <span class="h-3.5 w-4/5 rounded-full bg-tile" />
        <span class="h-3.5 w-3/5 rounded-full bg-tile" />
      </div>
    </div>

    <p v-else-if="error" class="py-10 text-center text-mute">
      {{ t('webui.groups.group_post_list.load_failed') }}
    </p>

    <div v-else-if="posts.length === 0" class="py-10 text-center text-mute">
      <slot name="empty">{{ empty ?? t('webui.common.no_posts_yet') }}</slot>
    </div>

    <div
      v-else-if="variant === 'compact'"
      class="@container -mx-3 flex flex-col gap-0.5"
      data-group-feed-variant="compact"
    >
      <GroupPostRow v-for="post in posts" :key="post.id" :post="post" />
      <p v-if="fetchingNext" class="py-6 text-center text-small text-mute">
        {{ t('webui.common.loading_more') }}
      </p>
    </div>

    <div v-else-if="variant === 'cards'" class="flex flex-col" data-group-feed-variant="cards">
      <div class="flex items-start gap-5">
        <div v-for="(list, side) in columns" :key="side" class="flex min-w-0 flex-1 flex-col gap-5">
          <GroupPostTile v-for="post in list" :key="post.id" :post="post" />
        </div>
      </div>
      <p v-if="fetchingNext" class="py-6 text-center text-small text-mute">
        {{ t('webui.common.loading_more') }}
      </p>
    </div>

    <template v-else>
      <GroupPostCard
        v-for="(post, index) in posts"
        :key="post.id"
        :post="post"
        :can-interact="canInteract"
        :can-moderate="canModerate"
        :show-group="showGroup"
        :layout="layout"
        :can-comment="canComment"
        :class="index < posts.length - 1 ? 'mb-5 border-b border-line pb-5' : ''"
      />
      <p v-if="fetchingNext" class="py-6 text-center text-small text-mute">
        {{ t('webui.common.loading_more') }}
      </p>
    </template>

    <div ref="sentinel" class="h-px" />
  </div>
</template>
