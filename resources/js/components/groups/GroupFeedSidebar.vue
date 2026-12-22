<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import AppIcon from '@/components/AppIcon.vue'
import GroupAvatar from '@/components/groups/GroupAvatar.vue'
import GroupJoinButton from '@/components/groups/GroupJoinButton.vue'
import type { Group } from '@/types/groups'
import { formatCount } from '@/utils/format'
import { groupRoute } from '@/utils/groups'

const SHOWN = 8

const props = defineProps<{
  groups: Group[]
  popular: Group[]
  selected: string | null
  loading?: boolean
}>()

const emit = defineEmits<{
  select: [group: string | null]
}>()

const { t } = useI18n()
const expanded = ref(false)

const shown = computed(() => {
  if (expanded.value || props.groups.length <= SHOWN) {
    return props.groups
  }
  const first = props.groups.slice(0, SHOWN)
  const picked = props.groups.find((item) => item.id === props.selected)
  return picked && !first.includes(picked) ? [...first, picked] : first
})

const item = 'flex h-10 w-full items-center gap-2.5 rounded-xl px-2.5 text-left text-[14px] hover:bg-hover'
const on = 'bg-screen font-semibold'
const heading = 'px-2.5 pb-2 font-display text-[17px] font-bold tracking-[-0.02em]'
</script>

<template>
  <aside
    class="flex w-[300px] flex-col gap-4"
    :aria-label="t('webui.groups.group_feed_sidebar.your_groups')"
    data-group-feed-sidebar
  >
    <nav
      class="flex flex-col gap-0.5 rounded-tile bg-tile px-2.5 pt-4 pb-2.5"
      :aria-label="t('webui.groups.group_feed_sidebar.filter_label')"
    >
      <h2 :class="heading">{{ t('webui.groups.group_feed_sidebar.your_groups') }}</h2>
      <button
        type="button"
        :class="[item, selected === null ? on : 'font-medium']"
        :aria-pressed="selected === null"
        data-feed-group="all"
        @click="emit('select', null)"
      >
        <span class="flex size-7 items-center justify-center"><AppIcon name="people-outline" :size="18" /></span>
        <span class="min-w-0 flex-1 truncate">{{ t('webui.groups.group_feed_sidebar.all_groups') }}</span>
      </button>
      <div v-if="loading && !groups.length" class="flex flex-col gap-1.5 px-2.5 py-1" aria-busy="true">
        <span v-for="index in 3" :key="index" class="h-8 rounded-lg bg-hover" />
      </div>
      <button
        v-for="group in shown"
        :key="group.id"
        type="button"
        :class="[item, selected === group.id ? on : 'font-medium']"
        :aria-pressed="selected === group.id"
        :data-feed-group="group.id"
        @click="emit('select', group.id)"
      >
        <GroupAvatar :src="group.avatar" :name="group.name" :size="28" />
        <span class="min-w-0 flex-1 truncate">
          {{ group.name }}
          <span v-if="group.remote" class="font-normal text-mute">{{ group.remote.host }}</span>
        </span>
      </button>
      <button
        v-if="groups.length > SHOWN"
        type="button"
        class="h-10 px-2.5 text-left text-small font-semibold text-accent"
        @click="expanded = !expanded"
      >
        {{
          expanded
            ? t('webui.groups.group_feed_sidebar.show_fewer')
            : t('webui.groups.group_feed_sidebar.show_all', { count: groups.length })
        }}
      </button>
    </nav>

    <section
      v-if="popular.length"
      class="flex flex-col gap-1 rounded-tile bg-tile px-2.5 pt-4 pb-3"
      aria-labelledby="group-feed-popular"
      data-group-feed-popular
    >
      <h2 id="group-feed-popular" :class="heading">{{ t('webui.groups.group_feed_sidebar.popular_groups') }}</h2>
      <div v-for="group in popular" :key="group.id" class="flex items-center gap-2.5 px-2.5 py-1.5">
        <RouterLink :to="groupRoute(group.id)" tabindex="-1" aria-hidden="true" class="shrink-0">
          <GroupAvatar :src="group.avatar" :name="group.name" :size="36" />
        </RouterLink>
        <span class="flex min-w-0 flex-1 flex-col leading-[1.3]">
          <RouterLink :to="groupRoute(group.id)" class="truncate text-[14px] font-semibold hover:underline">
            {{ group.name }}
          </RouterLink>
          <span class="truncate text-caption text-mute">
            {{
              t(
                'webui.groups.group_feed_sidebar.member_count',
                { count: formatCount(group.member_count) },
                group.member_count,
              )
            }}
          </span>
        </span>
        <GroupJoinButton :group="group" size="sm" tone="outline" :menu="false" />
      </div>
    </section>
  </aside>
</template>
