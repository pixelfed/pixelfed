<script setup lang="ts">
import { computed, ref } from 'vue'
import { I18nT, useI18n } from 'vue-i18n'
import Avatar from '@/components/Avatar.vue'
import { useGroupActivity } from '@/composables/useGroupAdmin'
import { useInfiniteScroll } from '@/composables/useInfiniteScroll'
import type { Group } from '@/types/groups'
import { timeAgo } from '@/utils/format'
import { activityParts } from '@/utils/groups'
const { t } = useI18n()

const props = defineProps<{
  group: Group
}>()

const activity = useGroupActivity(() => props.group.id)
const sentinel = ref<HTMLElement | null>(null)

const list = computed(() =>
  (activity.data.value?.pages.flatMap((page) => page.data) ?? []).map((entry) => ({
    entry,
    parts: activityParts(entry),
  })),
)

useInfiniteScroll(sentinel, () => {
  if (activity.hasNextPage.value && !activity.isFetchingNextPage.value) {
    activity.fetchNextPage()
  }
})
</script>

<template>
  <div class="flex flex-col gap-4">
    <p class="text-[15px] text-pretty text-ink-soft">
      {{ t('webui.groups.settings_activity.intro') }}
    </p>

    <div v-if="activity.isPending.value" class="flex flex-col gap-4" aria-busy="true">
      <div v-for="index in 6" :key="index" class="flex items-center gap-3">
        <span class="size-9 rounded-full bg-tile" />
        <span class="h-3.5 w-3/5 rounded-full bg-tile" />
      </div>
    </div>

    <p v-else-if="activity.isError.value" class="py-6 text-mute">
      {{ t('webui.groups.settings_activity.load_failed') }}
    </p>

    <p v-else-if="list.length === 0" class="rounded-tile bg-tile px-5 py-8 text-center text-mute">
      {{ t('webui.groups.settings_activity.empty') }}
    </p>

    <ol v-else class="flex flex-col">
      <li v-for="{ entry, parts } in list" :key="entry.id" class="flex items-start gap-3 border-b border-line py-3">
        <Avatar :src="entry.account.avatar" :name="entry.account.username" :size="36" />
        <span class="flex min-w-0 flex-1 flex-col gap-0.5 leading-[1.35]">
          <span v-if="!parts.key" class="text-[15px] text-pretty wrap-anywhere">
            <strong class="font-semibold">{{ entry.account.acct }}</strong>
            {{ parts.verb }}
            <strong v-if="entry.target" class="font-semibold">{{ entry.target.acct }}</strong>
          </span>
          <I18nT v-else :keypath="parts.key" tag="span" scope="global" class="text-[15px] text-pretty wrap-anywhere">
            <template #actor>
              <strong class="font-semibold">{{ entry.account.acct }}</strong>
            </template>
            <template #target>
              <strong v-if="entry.target" class="font-semibold">{{ entry.target.acct }}</strong>
            </template>
            <template #settings>{{ parts.settings }}</template>
          </I18nT>
          <time :datetime="entry.created_at" class="text-caption text-mute">{{ timeAgo(entry.created_at) }}</time>
        </span>
      </li>
    </ol>

    <p v-if="activity.isFetchingNextPage.value" class="py-4 text-center text-small text-mute">
      {{ t('webui.common.loading_more') }}
    </p>
    <div ref="sentinel" class="h-px" />
  </div>
</template>
