<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppIcon from '@/components/AppIcon.vue'
import GroupAvatar from '@/components/groups/GroupAvatar.vue'
import GroupCover from '@/components/groups/GroupCover.vue'
import LinkCardJoin from '@/components/linkcards/LinkCardJoin.vue'
import type { Group } from '@/types/groups'
import { formatCount } from '@/utils/format'
import { groupMeta } from '@/utils/linkCards'

const props = withDefaults(
  defineProps<{
    group: Group
    sheet?: boolean
  }>(),
  {
    sheet: false,
  },
)

const { t } = useI18n()

const DAY = 86_400_000

const handle = computed(() => {
  const value = props.group.remote ? props.group.acct : props.group.handle
  return value ? `!${value}` : null
})

const meta = computed(() => {
  const group = props.group
  if (group.remote) {
    return [
      t('webui.groups.group_mention_card.member_count', { count: formatCount(group.member_count) }, group.member_count),
      group.remote.software,
      group.remote.host,
    ]
      .filter(Boolean)
      .join(' · ')
  }
  const age = group.last_active_at ? Date.now() - new Date(group.last_active_at).getTime() : Number.POSITIVE_INFINITY
  const active =
    age < DAY
      ? t('webui.groups.group_mention_card.active_today')
      : age < 7 * DAY
        ? t('webui.groups.group_mention_card.active_this_week')
        : null
  return [groupMeta(group), active].filter(Boolean).join(' · ')
})
</script>

<template>
  <div
    class="flex flex-col overflow-hidden text-left text-ink normal-case"
    :class="sheet ? 'w-full' : 'w-[320px] rounded-[20px] border border-line bg-surface shadow-dock'"
    data-group-mention-card
  >
    <div class="relative h-[88px] shrink-0 bg-tile" :class="sheet ? 'overflow-hidden rounded-[18px]' : ''">
      <GroupCover :id="group.id" :src="group.header" class="h-full" />
    </div>
    <div class="relative flex flex-col gap-2.5" :class="sheet ? 'pt-8' : 'px-4 pt-8 pb-4'">
      <span class="absolute -top-[26px] rounded-[14px] ring-[3px] ring-surface" :class="sheet ? 'left-3' : 'left-4'">
        <GroupAvatar :src="group.avatar" :name="group.name" :size="52" />
      </span>
      <span class="flex min-w-0 flex-col leading-[1.3]">
        <b class="truncate text-[17px] font-semibold tracking-[-0.01em]">{{ group.name }}</b>
        <span v-if="handle" class="truncate text-small text-mute">{{ handle }}</span>
      </span>
      <p v-if="group.description" class="line-clamp-2 text-[14px] leading-[1.45] wrap-anywhere">
        {{ group.description }}
      </p>
      <span class="flex min-w-0 items-center gap-1.5 text-small text-mute">
        <AppIcon v-if="group.membership === 'private'" name="lock-closed-outline" :size="12" class="shrink-0" />
        <AppIcon v-else-if="group.remote" name="globe-outline" :size="12" class="shrink-0" />
        <span class="truncate">{{ meta }}</span>
      </span>
      <span class="flex items-center gap-2">
        <LinkCardJoin :group="group" />
        <RouterLink
          :to="{ name: 'group', params: { id: group.id } }"
          class="inline-flex h-9 items-center rounded-full bg-tile px-4 text-[14px] font-semibold hover:bg-hover"
        >
          {{ t('webui.common.open_group') }}
        </RouterLink>
      </span>
    </div>
  </div>
</template>
