<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import AppIcon from '@/components/AppIcon.vue'
import GroupAvatar from '@/components/groups/GroupAvatar.vue'
import type { GroupNotificationGroup, GroupNotificationKind, GroupNotificationSummary } from '@/types/groups'
import { notifyKinds } from '@/utils/groupNotifications'

const SHOWN = 8

const props = defineProps<{
  summary: GroupNotificationSummary | undefined
  kind: GroupNotificationKind | null
  group: string | null
}>()

const emit = defineEmits<{
  kind: [kind: GroupNotificationKind | null]
  group: [group: string | null]
}>()

const { t } = useI18n()
const expanded = ref(false)

const kinds = computed(() =>
  notifyKinds(t).filter((item) => item.key !== 'requests' || props.summary?.staff || props.kind === 'requests'),
)
const groups = computed<GroupNotificationGroup[]>(() => props.summary?.groups ?? [])
const shown = computed(() => {
  if (expanded.value || groups.value.length <= SHOWN) {
    return groups.value
  }
  const first = groups.value.slice(0, SHOWN)
  const picked = groups.value.find((item) => item.group.id === props.group)
  return picked && !first.includes(picked) ? [...first, picked] : first
})

function count(key: GroupNotificationKind | null): number {
  return props.summary?.kinds[key ?? 'all'] ?? 0
}

const item = 'flex h-10 w-full items-center gap-2.5 rounded-xl px-2.5 text-left text-[14px] hover:bg-hover'
const on = 'bg-screen font-semibold'
</script>

<template>
  <aside
    class="flex w-[300px] flex-col gap-4"
    :aria-label="t('webui.groups.group_notifications_sidebar.label')"
    data-group-notify-sidebar
  >
    <nav
      class="flex flex-col gap-0.5 rounded-tile bg-tile px-2.5 pt-4 pb-2.5"
      :aria-label="t('webui.groups.group_notifications_sidebar.kinds_label')"
    >
      <h2 class="px-2.5 pb-2 font-display text-[17px] font-bold tracking-[-0.02em]">
        {{ t('webui.common.show') }}
      </h2>
      <button
        v-for="entry in kinds"
        :key="entry.key ?? 'all'"
        type="button"
        :class="[item, kind === entry.key ? on : 'font-medium']"
        :aria-pressed="kind === entry.key"
        :data-notify-kind="entry.key ?? 'all'"
        @click="emit('kind', entry.key)"
      >
        <span class="flex size-7 items-center justify-center"><AppIcon :name="entry.icon" :size="18" /></span>
        <span class="min-w-0 flex-1 truncate">{{ entry.label }}</span>
        <span v-if="count(entry.key)" class="text-caption font-semibold text-mute">{{ count(entry.key) }}</span>
      </button>
    </nav>

    <nav
      class="flex flex-col gap-0.5 rounded-tile bg-tile px-2.5 pt-4 pb-2.5"
      :aria-label="t('webui.groups.group_notifications_sidebar.groups')"
    >
      <h2 class="px-2.5 pb-2 font-display text-[17px] font-bold tracking-[-0.02em]">
        {{ t('webui.groups.group_notifications_sidebar.groups') }}
      </h2>
      <button
        type="button"
        :class="[item, group === null ? on : 'font-medium']"
        :aria-pressed="group === null"
        data-notify-group="all"
        @click="emit('group', null)"
      >
        <span class="flex size-7 items-center justify-center"><AppIcon name="people-outline" :size="18" /></span>
        <span class="min-w-0 flex-1 truncate">{{ t('webui.groups.group_notifications_sidebar.all_groups') }}</span>
      </button>
      <div v-if="!summary" class="flex flex-col gap-1.5 px-2.5 py-1" aria-busy="true">
        <span v-for="index in 3" :key="index" class="h-8 rounded-lg bg-hover" />
      </div>
      <button
        v-for="entry in shown"
        :key="entry.group.id"
        type="button"
        :class="[item, group === entry.group.id ? on : 'font-medium']"
        :aria-pressed="group === entry.group.id"
        :data-notify-group="entry.group.id"
        @click="emit('group', entry.group.id)"
      >
        <GroupAvatar :src="entry.group.avatar" :name="entry.group.name" :size="28" />
        <span class="min-w-0 flex-1 truncate" :class="entry.level === 'off' ? 'text-mute' : ''">
          {{ entry.group.name }}
        </span>
        <span v-if="entry.unread" class="text-caption font-semibold text-mute">{{ entry.unread }}</span>
        <AppIcon
          v-if="entry.level === 'off'"
          name="notifications-off-outline"
          :size="16"
          class="text-mute"
          :aria-label="t('webui.common.turned_off')"
        />
      </button>
      <button
        v-if="groups.length > SHOWN"
        type="button"
        class="h-10 px-2.5 text-left text-small font-semibold text-accent"
        @click="expanded = !expanded"
      >
        {{
          expanded
            ? t('webui.groups.group_notifications_sidebar.show_fewer')
            : t('webui.groups.group_notifications_sidebar.show_all', { count: groups.length })
        }}
      </button>
    </nav>

    <RouterLink
      :to="{ name: 'settingsGroupNotifications' }"
      class="flex h-11 items-center gap-2.5 px-5 text-[14px] font-semibold hover:underline"
    >
      <AppIcon name="settings-outline" :size="18" />
      {{ t('webui.groups.group_notifications_sidebar.settings_link') }}
    </RouterLink>
  </aside>
</template>
