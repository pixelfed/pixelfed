<script setup lang="ts">
import { computed, ref } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import { useGroupAdminSummary, useUpdateGroupSettings } from '@/composables/useGroupAdmin'
import { appConfig } from '@/lib/config'
import { getErrorMessage } from '@/lib/http'
import type { Group, GroupMembership } from '@/types/groups'
import { primaryButton } from '@/utils/form'
import { pluralize } from '@/utils/format'
import { membershipIcon } from '@/utils/groups'

const props = defineProps<{
  group: Group
}>()

const update = useUpdateGroupSettings(() => props.group.id)
const summary = useGroupAdminSummary(() => props.group.id)

const membership = ref<GroupMembership>(props.group.membership)
const saved = ref(false)

const options = computed<{ value: GroupMembership; title: string; text: string }[]>(() => [
  { value: 'public', title: 'Public', text: 'Anyone can join and see posts' },
  { value: 'local', title: 'This server only', text: `Only people on ${appConfig.domain} can join and see posts` },
  { value: 'private', title: 'Private', text: 'Admins approve requests and only members see posts' },
])

const pending = computed(() => summary.data.value?.requests ?? 0)
const opening = computed(() => props.group.membership === 'private' && membership.value !== 'private')
const closing = computed(() => props.group.membership !== 'private' && membership.value === 'private')
const dirty = computed(() => membership.value !== props.group.membership)

function submit() {
  if (!dirty.value || update.isPending.value) {
    return
  }
  saved.value = false
  update.mutate(
    { membership: membership.value },
    {
      onSuccess: () => {
        saved.value = true
      },
    },
  )
}
</script>

<template>
  <form class="flex flex-col gap-5" @submit.prevent="submit">
    <fieldset class="flex flex-col gap-2">
      <legend class="pb-2 text-[15px] text-ink-soft">Choose who can join and who can see posts.</legend>
      <label
        v-for="option in options"
        :key="option.value"
        class="flex min-h-[68px] cursor-pointer items-center gap-3.5 rounded-2xl px-4 py-3 has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-ink"
        :class="membership === option.value ? 'border-[1.5px] border-ink' : 'border border-edge'"
      >
        <input v-model="membership" type="radio" name="settings-membership" :value="option.value" class="sr-only" />
        <span
          aria-hidden="true"
          class="size-5 shrink-0 rounded-full"
          :class="membership === option.value ? 'border-[6px] border-ink' : 'border-[1.5px] border-edge'"
        />
        <AppIcon :name="membershipIcon(option.value)" :size="22" class="text-ink-soft" />
        <span class="flex min-w-0 flex-col leading-[1.3]">
          <span class="font-semibold">{{ option.title }}</span>
          <span class="text-small text-mute">{{ option.text }}</span>
        </span>
      </label>
    </fieldset>

    <p v-if="opening && pending" class="rounded-2xl bg-tile px-4 py-3 text-small text-pretty text-ink-soft">
      {{ pluralize(pending, 'pending request', 'pending requests') }} will be approved when you save.
    </p>
    <p v-else-if="closing" class="rounded-2xl bg-tile px-4 py-3 text-small text-pretty text-ink-soft">
      Current members stay in the group. New people will need an admin to approve them.
    </p>

    <p v-if="update.isError.value" class="text-small text-like" role="alert">
      {{ getErrorMessage(update.error.value, 'Your changes were not saved.') }}
    </p>

    <div class="flex items-center gap-3">
      <button type="submit" :class="primaryButton" :disabled="!dirty || update.isPending.value">
        {{ update.isPending.value ? 'Saving' : 'Save changes' }}
      </button>
      <span v-if="saved && !dirty" class="flex items-center gap-1.5 text-small text-mute" role="status">
        <AppIcon name="checkmark" :size="16" />
        Saved
      </span>
    </div>
  </form>
</template>
