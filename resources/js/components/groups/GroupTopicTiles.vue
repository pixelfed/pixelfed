<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import AppIcon from '@/components/AppIcon.vue'
import type { GroupDiscoverTopic } from '@/types/groups'
import { formatCount } from '@/utils/format'
import { FEATURED_TOPICS, topicIcon, topicRoute } from '@/utils/groupTopics'
const { t } = useI18n()

const props = withDefaults(
  defineProps<{
    topics: GroupDiscoverTopic[]
    loading?: boolean
  }>(),
  {
    loading: false,
  },
)

const expanded = ref(false)
const extra = computed(() => Math.max(0, props.topics.length - FEATURED_TOPICS))
const shown = computed(() => (expanded.value ? props.topics : props.topics.slice(0, FEATURED_TOPICS)))
</script>

<template>
  <div class="@container" data-group-topics>
    <div v-if="loading" class="grid grid-cols-2 gap-2.5 @2xl:grid-cols-3 @2xl:gap-3" aria-busy="true">
      <span v-for="index in FEATURED_TOPICS" :key="index" class="h-16 rounded-[20px] bg-tile @2xl:h-[76px]" />
    </div>

    <div v-else class="grid grid-cols-2 gap-2.5 @2xl:grid-cols-3 @2xl:gap-3">
      <RouterLink
        v-for="topic in shown"
        :key="topic.id"
        :to="topicRoute(topic.slug)"
        class="flex h-16 min-w-0 items-center gap-3 rounded-[20px] bg-tile px-3.5 hover:bg-hover @2xl:h-[76px] @2xl:px-[18px]"
        :data-group-topic="topic.slug"
      >
        <span
          class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-surface @2xl:size-[42px] dark:bg-screen"
        >
          <AppIcon :name="topicIcon(topic.slug)" :size="20" />
        </span>
        <span class="flex min-w-0 flex-col leading-[1.25]">
          <span class="line-clamp-2 text-[13.5px] font-semibold @2xl:text-[15px]">{{ topic.name }}</span>
          <span class="text-caption text-mute">
            {{ t('webui.groups.group_topic_tiles.group_count', { count: formatCount(topic.count) }, topic.count) }}
          </span>
        </span>
      </RouterLink>

      <button
        v-if="extra > 0"
        type="button"
        class="col-span-full flex h-[52px] items-center justify-center gap-2.5 rounded-[20px] ring-1 ring-line ring-inset hover:bg-tile @2xl:h-14"
        :aria-expanded="expanded"
        data-group-topics-toggle
        @click="expanded = !expanded"
      >
        <AppIcon name="apps-outline" :size="17" />
        <span class="text-[14.5px] font-semibold">
          {{ expanded ? t('webui.groups.group_topic_tiles.fewer') : t('webui.groups.group_topic_tiles.all') }}
        </span>
        <span v-if="!expanded" class="text-caption text-mute">
          {{ t('webui.groups.group_topic_tiles.more_count', { count: extra }) }}
        </span>
        <AppIcon :name="expanded ? 'chevron-up' : 'chevron-down'" :size="15" class="text-mute" />
      </button>
    </div>
  </div>
</template>
