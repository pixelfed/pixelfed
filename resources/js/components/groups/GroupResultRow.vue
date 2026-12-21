<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppIcon from '@/components/AppIcon.vue'
import GroupAvatar from '@/components/groups/GroupAvatar.vue'
import GroupJoinButton from '@/components/groups/GroupJoinButton.vue'
import type { Group } from '@/types/groups'
import { formatCount } from '@/utils/format'
import { groupRoute, membershipLabel } from '@/utils/groups'

const props = withDefaults(
  defineProps<{
    group: Group
    join?: boolean
    link?: boolean
  }>(),
  {
    join: false,
    link: true,
  },
)

const { t } = useI18n()

const members = computed(() =>
  t(
    'webui.groups.group_result_row.member_count',
    { count: formatCount(props.group.member_count) },
    props.group.member_count,
  ),
)
const meta = computed(() =>
  props.group.remote
    ? [props.group.remote.host, props.group.remote.software, members.value].filter(Boolean).join(' · ')
    : [
        t('webui.groups.group_result_row.membership_group', { membership: membershipLabel(props.group.membership) }),
        members.value,
      ].join(' · '),
)
</script>

<template>
  <div class="flex min-w-0 items-center gap-3.5" data-group-result>
    <component
      :is="link ? 'RouterLink' : 'div'"
      :to="link ? groupRoute(group.id) : undefined"
      class="flex min-w-0 flex-1 items-center gap-3.5"
    >
      <GroupAvatar :src="group.avatar" :name="group.name" :size="48" />
      <span class="flex min-w-0 flex-col gap-0.5 leading-[1.3]">
        <span class="truncate text-[16px] font-semibold">{{ group.name }}</span>
        <span v-if="group.acct" class="truncate text-small text-ink-soft">!{{ group.acct }}</span>
        <span class="flex min-w-0 items-center gap-1 text-small text-mute">
          <AppIcon v-if="group.remote" name="globe-outline" :size="12" class="shrink-0" />
          <span class="truncate">{{ meta }}</span>
        </span>
      </span>
    </component>
    <GroupJoinButton v-if="join" :group="group" size="sm" :menu="false" />
  </div>
</template>
