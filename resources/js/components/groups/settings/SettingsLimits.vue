<script setup lang="ts">
import { computed, ref } from 'vue'
import Avatar from '@/components/Avatar.vue'
import GroupLimitsModal from '@/components/groups/settings/GroupLimitsModal.vue'
import { useGroupLimits } from '@/composables/useGroupAdmin'
import type { Group, GroupLimitEntry, GroupLimits } from '@/types/groups'

const props = defineProps<{
  group: Group
}>()

const limits = useGroupLimits(() => props.group.id)
const editing = ref<GroupLimitEntry | null>(null)

const list = computed(() => limits.data.value ?? [])

function summary(value: GroupLimits): string {
  const blocked = [
    !value.can_post ? 'post' : null,
    !value.can_comment ? 'comment' : null,
    !value.can_like ? 'like' : null,
  ].filter(Boolean)
  return blocked.length ? `Cannot ${blocked.join(', ')}` : 'No limits'
}
</script>

<template>
  <div class="flex flex-col gap-5">
    <p class="text-[15px] text-pretty text-ink-soft">
      Limit what a member can do without removing them. Set limits from a member's options on the Members page.
    </p>

    <div v-if="limits.isPending.value" class="flex flex-col gap-4" aria-busy="true">
      <div v-for="index in 3" :key="index" class="flex items-center gap-3">
        <span class="size-10 rounded-full bg-tile" />
        <span class="h-3.5 w-40 rounded-full bg-tile" />
      </div>
    </div>

    <p v-else-if="limits.isError.value" class="py-6 text-mute">Limits did not load.</p>

    <p v-else-if="list.length === 0" class="rounded-tile bg-tile px-5 py-8 text-center text-mute">
      No members have limits right now.
    </p>

    <ul v-else class="flex flex-col">
      <li
        v-for="entry in list"
        :key="entry.account.id"
        class="flex min-h-16 items-center gap-3 border-b border-line py-2"
      >
        <Avatar :src="entry.account.avatar" :name="entry.account.username" :size="40" />
        <span class="flex min-w-0 flex-1 flex-col leading-[1.3]">
          <span class="truncate font-semibold">{{ entry.account.acct }}</span>
          <span class="truncate text-small text-mute">{{ summary(entry.limits) }}</span>
        </span>
        <button
          type="button"
          class="inline-flex h-9 shrink-0 items-center rounded-full border border-edge px-4 text-small font-semibold"
          @click="editing = entry"
        >
          Edit
        </button>
      </li>
    </ul>

    <GroupLimitsModal
      v-if="editing"
      :group-id="group.id"
      :account="editing.account"
      :limits="editing.limits"
      @close="editing = null"
    />
  </div>
</template>
