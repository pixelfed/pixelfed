<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppIcon from '@/components/AppIcon.vue'
import GroupCover from '@/components/groups/GroupCover.vue'
import GroupJoinButton from '@/components/groups/GroupJoinButton.vue'
import { appConfig } from '@/lib/config'
import type { Group } from '@/types/groups'
import { formatCount } from '@/utils/format'
import { groupRoute, membershipLabel } from '@/utils/groups'

const props = withDefaults(
  defineProps<{
    group: Group
    stacked?: boolean
  }>(),
  {
    stacked: false,
  },
)

const { t } = useI18n()
const guest = appConfig.guest
const route = computed(() => groupRoute(props.group.id))
const meta = computed(() =>
  [
    t(
      'webui.groups.group_card.member_count',
      { count: formatCount(props.group.member_count) },
      props.group.member_count,
    ),
    props.group.remote ? null : membershipLabel(props.group.membership),
  ]
    .filter(Boolean)
    .join(' · '),
)
</script>

<template>
  <article class="flex min-w-0 flex-col gap-2.5">
    <RouterLink :to="route" tabindex="-1" aria-hidden="true" class="block">
      <GroupCover :id="group.id" :src="group.header ?? group.avatar" class="aspect-[16/10] rounded-[20px]" />
    </RouterLink>
    <div class="flex gap-3" :class="stacked ? 'flex-col items-start gap-2.5' : 'items-start'">
      <div class="flex min-w-0 flex-col gap-0.5" :class="stacked ? 'w-full' : 'flex-1'">
        <RouterLink :to="route" class="truncate text-[16px] font-semibold hover:underline">{{ group.name }}</RouterLink>
        <span class="flex min-w-0 items-center gap-1 text-small text-mute">
          <AppIcon v-if="group.remote" name="globe-outline" :size="12" class="shrink-0" />
          <span class="truncate">{{ group.remote ? `${group.remote.host} · ${meta}` : meta }}</span>
        </span>
        <span v-if="group.description" class="truncate text-body text-ink-soft">{{ group.description }}</span>
      </div>
      <GroupJoinButton v-if="!guest" :group="group" size="sm" tone="outline" :menu="false" />
    </div>
  </article>
</template>
