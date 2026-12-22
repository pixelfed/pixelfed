<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppIcon from '@/components/AppIcon.vue'
import DropdownItem from '@/components/DropdownItem.vue'
import DropdownMenu from '@/components/DropdownMenu.vue'
import GroupAvatar from '@/components/groups/GroupAvatar.vue'
import GroupJoinButton from '@/components/groups/GroupJoinButton.vue'
import { useHideDiscoverGroup } from '@/composables/useGroups'
import { appConfig } from '@/lib/config'
import type { Group, GroupRanking } from '@/types/groups'
import { formatCount } from '@/utils/format'
import { groupRoute, membershipLabel } from '@/utils/groups'

const props = withDefaults(
  defineProps<{
    group: Group
    rank?: number | null
    by?: GroupRanking | null
    describe?: boolean
  }>(),
  {
    rank: null,
    by: null,
    describe: false,
  },
)

const { t } = useI18n()
const guest = appConfig.guest
const hide = useHideDiscoverGroup()
const route = computed(() => groupRoute(props.group.id))
const joined = computed(() => !!props.group.self?.is_member)
const meta = computed(() => {
  const members = t(
    'webui.groups.group_discover_row.member_count',
    { count: formatCount(props.group.member_count) },
    props.group.member_count,
  )
  if (joined.value) {
    return `${t('webui.groups.group_discover_row.youre_in')} · ${members}`
  }
  return props.group.remote
    ? `${props.group.remote.host} · ${members}`
    : `${members} · ${membershipLabel(props.group.membership)}`
})
const stat = computed(() => {
  if (!props.by) {
    return null
  }
  const stats = props.group.stats ?? { posts: 0, members: 0 }
  if (props.by === 'posts') {
    return stats.posts > 0
      ? {
          text: t('webui.groups.group_discover_row.posts_this_week', { count: formatCount(stats.posts) }, stats.posts),
          icon: 'images-outline' as const,
          up: false,
        }
      : { text: t('webui.groups.group_discover_row.no_posts'), icon: null, up: false }
  }
  if (stats.members === 0) {
    return { text: t('webui.groups.group_discover_row.no_members'), icon: null, up: false }
  }
  const count = `+${formatCount(stats.members)}`
  return {
    text: props.group.remote
      ? t('webui.groups.group_discover_row.from_here', { count })
      : t('webui.groups.group_discover_row.members_this_week', { count }),
    icon: 'trending-up-outline' as const,
    up: true,
  }
})
</script>

<template>
  <div class="flex items-center gap-3 py-3" :data-discover-group="group.id">
    <span
      v-if="rank !== null"
      class="w-[22px] shrink-0 text-center font-display text-[20px] font-bold text-mute tabular-nums"
      aria-hidden="true"
    >
      {{ rank }}
    </span>
    <RouterLink :to="route" tabindex="-1" aria-hidden="true" class="relative shrink-0">
      <GroupAvatar :src="group.avatar" :name="group.name" :size="rank !== null ? 46 : 52" />
      <span
        v-if="joined"
        class="absolute -right-1 -bottom-1 flex size-5 items-center justify-center rounded-full bg-accent text-on-accent ring-2 ring-bg"
        data-discover-joined
      >
        <AppIcon name="checkmark" :size="13" />
      </span>
    </RouterLink>
    <div class="flex min-w-0 flex-1 flex-col gap-0.5 leading-[1.3]">
      <RouterLink :to="route" class="flex min-w-0 items-center gap-1.5 text-[15px] font-semibold hover:underline">
        <span v-if="rank !== null" class="sr-only">{{ rank }}.</span>
        <span class="truncate">{{ group.name }}</span>
        <AppIcon v-if="group.membership === 'private'" name="lock-closed-outline" :size="12" class="text-mute" />
      </RouterLink>
      <span class="flex min-w-0 items-center gap-1 text-caption text-mute">
        <AppIcon v-if="group.remote" name="globe-outline" :size="12" class="shrink-0" />
        <span class="truncate">{{ meta }}</span>
      </span>
      <span v-if="describe && group.description" class="truncate text-small text-ink-soft">
        {{ group.description }}
      </span>
      <span
        v-if="stat"
        class="flex items-center gap-1 text-caption font-semibold"
        :class="stat.up ? 'text-[#1f8a4c] dark:text-[#3ccf7a]' : stat.icon ? 'text-ink-soft' : 'font-normal text-mute'"
        data-discover-stat
      >
        <AppIcon v-if="stat.icon" :name="stat.icon" :size="13" />
        {{ stat.text }}
      </span>
    </div>
    <RouterLink
      v-if="joined"
      :to="route"
      :aria-label="t('webui.groups.group_discover_row.open_named', { name: group.name })"
      class="inline-flex h-9 shrink-0 items-center rounded-full bg-tile px-4 text-[14px] font-semibold hover:bg-hover"
      data-discover-open
    >
      {{ t('webui.common.open') }}
    </RouterLink>
    <GroupJoinButton v-else-if="!guest" :group="group" size="sm" tone="outline" :menu="false" />
    <DropdownMenu
      v-if="!guest"
      :label="t('webui.groups.group_discover_row.more_for', { name: group.name })"
      align="end"
      :width="220"
    >
      <template #trigger="{ toggle, expanded }">
        <button
          type="button"
          :aria-label="t('webui.groups.group_discover_row.more_for', { name: group.name })"
          aria-haspopup="menu"
          :aria-expanded="expanded"
          class="-mr-1.5 flex size-8 shrink-0 items-center justify-center rounded-full text-mute hover:bg-tile hover:text-ink"
          :class="expanded ? 'bg-tile text-ink' : ''"
          data-discover-more
          @click="toggle"
        >
          <AppIcon name="ellipsis-horizontal" :size="16" />
        </button>
      </template>
      <DropdownItem v-if="!joined" icon="eye-off-outline" @select="hide.mutate(group)">
        {{ t('webui.common.not_interested') }}
      </DropdownItem>
      <DropdownItem icon="people-outline" :to="route">{{ t('webui.common.open_group') }}</DropdownItem>
    </DropdownMenu>
  </div>
</template>
