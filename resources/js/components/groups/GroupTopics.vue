<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppIcon from '@/components/AppIcon.vue'
import GroupPostList from '@/components/groups/GroupPostList.vue'
import { useGroupTopicPosts, useGroupTopics } from '@/composables/useGroups'
import type { Group } from '@/types/groups'
import { formatCount } from '@/utils/format'
import { canInteractIn, groupRoute, groupTopicRoute } from '@/utils/groups'
const { t } = useI18n()

const props = withDefaults(
  defineProps<{
    group: Group
    tag?: string | null
  }>(),
  {
    tag: null,
  },
)

const topics = useGroupTopics(
  () => props.group.id,
  () => !props.tag,
)
const posts = useGroupTopicPosts(
  () => props.group.id,
  () => props.tag ?? '',
)

const list = computed(() => topics.data.value ?? [])
const canInteract = computed(() => canInteractIn(props.group))
const canModerate = computed(() => !!props.group.self?.can_moderate)
</script>

<template>
  <div v-if="tag" class="flex flex-col gap-5">
    <div class="flex flex-col gap-1">
      <RouterLink
        :to="groupRoute(group.id, 'topics')"
        class="inline-flex min-h-8 items-center gap-1 self-start text-[14px] font-semibold text-mute hover:text-ink"
        data-page-back
      >
        <AppIcon name="chevron-back" :size="16" />
        {{ t('webui.groups.group_topics.all') }}
      </RouterLink>
      <h2 class="font-display text-title wrap-anywhere">#{{ tag }}</h2>
    </div>

    <GroupPostList
      :pages="posts.data.value?.pages"
      :pending="posts.isPending.value"
      :error="posts.isError.value"
      :has-next="posts.hasNextPage.value"
      :fetching-next="posts.isFetchingNextPage.value"
      :can-interact="canInteract"
      :can-comment="canInteract && !!group.self?.can_comment"
      :can-moderate="canModerate"
      :layout="group.media_layout"
      :empty="t('webui.groups.group_topics.empty_topic')"
      @more="posts.fetchNextPage()"
    />
  </div>

  <div v-else class="flex flex-col gap-3">
    <div v-if="topics.isPending.value" class="flex flex-wrap gap-2" aria-busy="true">
      <span v-for="index in 6" :key="index" class="h-14 w-40 rounded-2xl bg-tile" />
    </div>

    <p v-else-if="topics.isError.value" class="py-10 text-center text-mute">
      {{ t('webui.groups.group_topics.load_failed') }}
    </p>

    <div v-else-if="list.length === 0" class="flex flex-col items-center gap-2 py-12 text-center">
      <AppIcon name="pricetag-outline" :size="32" class="text-mute" />
      <p class="font-semibold">{{ t('webui.groups.group_topics.empty_title') }}</p>
      <p class="max-w-[320px] text-small text-pretty text-mute">
        {{ t('webui.groups.group_topics.empty_hint') }}
      </p>
    </div>

    <ul v-else class="grid gap-2 @xl:grid-cols-2">
      <li v-for="topic in list" :key="topic.name">
        <RouterLink
          :to="groupTopicRoute(group.id, topic.name)"
          class="flex min-h-16 items-center gap-3 rounded-2xl bg-tile px-4 hover:bg-screen"
        >
          <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-surface dark:bg-screen">
            <AppIcon name="pricetag-outline" :size="18" />
          </span>
          <span class="flex min-w-0 flex-1 flex-col">
            <span class="truncate font-semibold">#{{ topic.name }}</span>
            <span class="text-small text-mute">
              {{ t('webui.groups.group_topics.post_count', { count: formatCount(topic.count) }, topic.count) }}
            </span>
          </span>
          <AppIcon name="chevron-forward" :size="18" class="text-mute" />
        </RouterLink>
      </li>
    </ul>
  </div>
</template>
