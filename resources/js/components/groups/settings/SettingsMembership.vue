<script setup lang="ts">
import { computed, ref } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import SwitchRow from '@/components/SwitchRow.vue'
import { useGroupAdminSummary, useUpdateGroupSettings } from '@/composables/useGroupAdmin'
import { useGroupsConfig } from '@/composables/useGroups'
import { appConfig } from '@/lib/config'
import { getErrorMessage } from '@/lib/http'
import type { Group, GroupMembership } from '@/types/groups'
import { primaryButton } from '@/utils/form'
import { pluralize } from '@/utils/format'
import { membershipIcon, privateSoftwareText } from '@/utils/groups'

const props = defineProps<{
  group: Group
}>()

const update = useUpdateGroupSettings(() => props.group.id)
const summary = useGroupAdminSummary(() => props.group.id)
const config = useGroupsConfig()

const membership = ref<GroupMembership>(props.group.membership)
const signedInOnly = ref(!!props.group.signed_in_only)
const hideMembers = ref(!!props.group.members_hidden)
const federated = ref(props.group.membership === 'local' ? true : !!props.group.federated)
const openPosting = ref(props.group.remote_posting === 'anyone')
const openInteractions = ref(!!props.group.open_interactions)
const saved = ref(false)

const options = computed<{ value: GroupMembership; title: string; text: string }[]>(() => [
  { value: 'public', title: 'Public', text: 'Anyone can join' },
  { value: 'local', title: 'This server only', text: `Only people on ${appConfig.domain} can join` },
  { value: 'private', title: 'Private', text: 'Admins approve requests and only members see posts' },
])

const pending = computed(() => summary.data.value?.requests ?? 0)
const opening = computed(() => props.group.membership === 'private' && membership.value !== 'private')
const closing = computed(() => props.group.membership !== 'private' && membership.value === 'private')
const visibilityChanged = computed(() => signedInOnly.value !== !!props.group.signed_in_only)
const membersChanged = computed(() => hideMembers.value !== !!props.group.members_hidden)
const canFederate = computed(() => !!config.data.value?.federation)
const federationChanged = computed(
  () => canFederate.value && membership.value !== 'local' && federated.value !== !!props.group.federated,
)
const remoteMembers = computed(() => summary.data.value?.remote_members ?? 0)
const privateServers = computed(() => privateSoftwareText(config.data.value?.private_software ?? []))
const federatedHint = computed(() => {
  if (!federated.value) {
    return 'Only people on this server can find and join this group'
  }
  return membership.value === 'private'
    ? "People elsewhere can ask to join; posts only go to members' servers"
    : 'People on Mastodon, Lemmy, PieFed and other servers can find, follow and join this group'
})
const closingNote = computed(() =>
  canFederate.value && federated.value && remoteMembers.value
    ? "Current members stay in the group. New people will need an admin to approve them. Members on servers that can't keep posts private stop getting new posts."
    : 'Current members stay in the group. New people will need an admin to approve them.',
)
const showPosting = computed(() => canFederate.value && federated.value && membership.value === 'public')
const postingChanged = computed(
  () => showPosting.value && openPosting.value !== (props.group.remote_posting === 'anyone'),
)
const interactionsChanged = computed(
  () => membership.value !== 'private' && openInteractions.value !== !!props.group.open_interactions,
)
const interactionsHint = computed(() => {
  if (!openInteractions.value) {
    return 'Only members can comment and like'
  }
  return canFederate.value && federated.value && membership.value === 'public'
    ? 'Anyone signed in here or on other servers can comment and like. Posting still needs membership.'
    : 'Anyone signed in can comment and like. Posting still needs membership.'
})
const dirty = computed(
  () =>
    membership.value !== props.group.membership ||
    interactionsChanged.value ||
    visibilityChanged.value ||
    membersChanged.value ||
    federationChanged.value ||
    postingChanged.value,
)

function submit() {
  if (!dirty.value || update.isPending.value) {
    return
  }
  saved.value = false
  update.mutate(
    {
      ...(membership.value !== props.group.membership ? { membership: membership.value } : {}),
      ...(visibilityChanged.value ? { signed_in_only: signedInOnly.value } : {}),
      ...(membersChanged.value ? { hide_members: hideMembers.value } : {}),
      ...(federationChanged.value ? { federated: federated.value } : {}),
      ...(interactionsChanged.value ? { open_interactions: openInteractions.value } : {}),
      ...(postingChanged.value
        ? { remote_posting: openPosting.value ? ('anyone' as const) : ('members' as const) }
        : {}),
    },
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
      <legend class="pb-2 text-[15px] text-ink-soft">Choose who can join.</legend>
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
          :class="membership === option.value ? 'border-[6px] border-primary' : 'border-[1.5px] border-edge'"
        />
        <AppIcon :name="membershipIcon(option.value)" :size="22" class="text-ink-soft" />
        <span class="flex min-w-0 flex-col leading-[1.3]">
          <span class="font-semibold">{{ option.title }}</span>
          <span class="text-small text-mute">{{ option.text }}</span>
        </span>
      </label>
    </fieldset>

    <fieldset class="flex flex-col">
      <legend class="pb-1 font-display text-[18px] font-bold tracking-[-0.03em]">Who can see this group</legend>
      <SwitchRow
        v-model="signedInOnly"
        label="Only people who are logged in"
        :hint="
          membership === 'private'
            ? 'Private groups only show posts to members'
            : 'People without an account still see the name, description and member count'
        "
        :disabled="membership === 'private'"
      />
      <SwitchRow
        v-model="hideMembers"
        label="Hide the member list"
        hint="Only admins and moderators can see who is in the group"
      />
    </fieldset>

    <fieldset v-if="membership !== 'private'" class="flex flex-col" data-group-open-interactions>
      <legend class="pb-1 font-display text-[18px] font-bold tracking-[-0.03em]">Taking part</legend>
      <SwitchRow
        v-model="openInteractions"
        label="Let people comment and like without joining"
        :hint="interactionsHint"
      />
    </fieldset>

    <fieldset v-if="canFederate && membership !== 'local'" class="flex flex-col" data-group-federation>
      <legend class="pb-1 font-display text-[18px] font-bold tracking-[-0.03em]">Other servers</legend>
      <SwitchRow v-model="federated" label="Share with other servers" :hint="federatedHint" />
      <p
        v-if="federated && membership === 'private' && privateServers"
        class="mt-1 flex items-start gap-2.5 rounded-2xl bg-tile px-4 py-3 text-small text-pretty text-ink-soft"
        data-group-private-servers
      >
        <AppIcon name="shield-checkmark-outline" :size="18" class="mt-px shrink-0" />
        <span>Only servers that keep posts private can join: {{ privateServers }}.</span>
      </p>
      <SwitchRow
        v-if="showPosting"
        v-model="openPosting"
        label="Let people elsewhere post without joining"
        :hint="
          openPosting
            ? 'Like Lemmy, people on other servers can post, comment and like without joining. Blocked people and servers stay out.'
            : 'Only members can post, comment and like from other servers'
        "
        data-group-remote-posting
      />
      <p
        v-if="!federated && remoteMembers"
        class="mt-1 rounded-2xl bg-tile px-4 py-3 text-small text-pretty text-ink-soft"
      >
        {{ pluralize(remoteMembers, 'member', 'members') }} on other servers stay in the group but stop getting new
        posts.
      </p>
    </fieldset>

    <p v-if="opening && pending" class="rounded-2xl bg-tile px-4 py-3 text-small text-pretty text-ink-soft">
      {{ pluralize(pending, 'pending request', 'pending requests') }} will be approved when you save.
    </p>
    <p v-else-if="closing" class="rounded-2xl bg-tile px-4 py-3 text-small text-pretty text-ink-soft">
      {{ closingNote }}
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
