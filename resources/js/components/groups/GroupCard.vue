<script setup lang="ts">
import { computed } from 'vue'
import GroupCover from '@/components/groups/GroupCover.vue'
import GroupJoinButton from '@/components/groups/GroupJoinButton.vue'
import { appConfig } from '@/lib/config'
import type { Group } from '@/types/groups'
import { pluralize } from '@/utils/format'
import { groupRoute, membershipLabel } from '@/utils/groups'

const props = defineProps<{
  group: Group
}>()

const guest = appConfig.guest
const route = computed(() => groupRoute(props.group.id))
const meta = computed(() =>
  [pluralize(props.group.member_count, 'member', 'members'), membershipLabel(props.group.membership)].join(' · '),
)
</script>

<template>
  <article class="flex min-w-0 flex-col gap-2.5">
    <RouterLink :to="route" tabindex="-1" aria-hidden="true" class="block">
      <GroupCover :id="group.id" :src="group.header ?? group.avatar" class="aspect-[16/10] rounded-[20px]" />
    </RouterLink>
    <div class="flex items-start gap-3">
      <div class="flex min-w-0 flex-1 flex-col gap-0.5">
        <RouterLink :to="route" class="truncate text-[16px] font-semibold hover:underline">{{ group.name }}</RouterLink>
        <span class="text-small text-mute">{{ meta }}</span>
        <span v-if="group.description" class="truncate text-body text-ink-soft">{{ group.description }}</span>
      </div>
      <GroupJoinButton v-if="!guest" :group="group" size="sm" tone="outline" :menu="false" />
    </div>
  </article>
</template>
