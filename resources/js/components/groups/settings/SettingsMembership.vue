<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import AppIcon from '@/components/AppIcon.vue'
import SwitchRow from '@/components/SwitchRow.vue'
import { useGroupAdminSummary, useUpdateGroupSettings } from '@/composables/useGroupAdmin'
import { useGroupsConfig } from '@/composables/useGroups'
import { appConfig } from '@/lib/config'
import { getErrorMessage } from '@/lib/http'
import type { Group, GroupMembership } from '@/types/groups'
import { primaryButton } from '@/utils/form'
import { formatCount } from '@/utils/format'
import { membershipIcon, privateSoftwareText } from '@/utils/groups'
const { t } = useI18n()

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
  { value: 'public', title: t('webui.common.public'), text: t('webui.groups.settings_membership.public_text') },
  {
    value: 'local',
    title: t('webui.groups.settings_membership.local_title'),
    text: t('webui.groups.settings_membership.local_text', { domain: appConfig.domain }),
  },
  { value: 'private', title: t('webui.common.private'), text: t('webui.groups.settings_membership.private_text') },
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
    return t('webui.groups.settings_membership.federated_hint_off')
  }
  return membership.value === 'private'
    ? t('webui.groups.settings_membership.federated_hint_private')
    : t('webui.groups.settings_membership.federated_hint_on')
})
const closingNote = computed(() =>
  canFederate.value && federated.value && remoteMembers.value
    ? t('webui.groups.settings_membership.closing_note_federated')
    : t('webui.groups.settings_membership.closing_note'),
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
    return t('webui.groups.settings_membership.interactions_hint_members')
  }
  return canFederate.value && federated.value && membership.value === 'public'
    ? t('webui.groups.settings_membership.interactions_hint_federated')
    : t('webui.groups.settings_membership.interactions_hint_open')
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
      <legend class="pb-2 text-[15px] text-ink-soft">{{ t('webui.groups.settings_membership.join_legend') }}</legend>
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

    <fieldset class="flex flex-col">
      <legend class="pb-1 font-display text-[18px] font-bold tracking-[-0.03em]">
        {{ t('webui.groups.settings_membership.visibility_legend') }}
      </legend>
      <SwitchRow
        v-model="signedInOnly"
        :label="t('webui.groups.settings_membership.signed_in_label')"
        :hint="
          membership === 'private'
            ? t('webui.groups.settings_membership.signed_in_hint_private')
            : t('webui.groups.settings_membership.signed_in_hint')
        "
        :disabled="membership === 'private'"
      />
      <SwitchRow
        v-model="hideMembers"
        :label="t('webui.groups.settings_membership.hide_members_label')"
        :hint="t('webui.groups.settings_membership.hide_members_hint')"
      />
    </fieldset>

    <fieldset v-if="membership !== 'private'" class="flex flex-col" data-group-open-interactions>
      <legend class="pb-1 font-display text-[18px] font-bold tracking-[-0.03em]">
        {{ t('webui.groups.settings_membership.interactions_legend') }}
      </legend>
      <SwitchRow
        v-model="openInteractions"
        :label="t('webui.groups.settings_membership.interactions_label')"
        :hint="interactionsHint"
      />
    </fieldset>

    <fieldset v-if="canFederate && membership !== 'local'" class="flex flex-col" data-group-federation>
      <legend class="pb-1 font-display text-[18px] font-bold tracking-[-0.03em]">
        {{ t('webui.groups.settings_membership.federation_legend') }}
      </legend>
      <SwitchRow
        v-model="federated"
        :label="t('webui.groups.settings_membership.federated_label')"
        :hint="federatedHint"
      />
      <p
        v-if="federated && membership === 'private' && privateServers"
        class="mt-1 flex items-start gap-2.5 rounded-2xl bg-tile px-4 py-3 text-small text-pretty text-ink-soft"
        data-group-private-servers
      >
        <AppIcon name="shield-checkmark-outline" :size="18" class="mt-px shrink-0" />
        <span>{{ t('webui.groups.settings_membership.private_servers', { servers: privateServers }) }}</span>
      </p>
      <SwitchRow
        v-if="showPosting"
        v-model="openPosting"
        :label="t('webui.groups.settings_membership.remote_posting_label')"
        :hint="
          openPosting
            ? t('webui.groups.settings_membership.remote_posting_hint_open')
            : t('webui.groups.settings_membership.remote_posting_hint_members')
        "
        data-group-remote-posting
      />
      <p
        v-if="!federated && remoteMembers"
        class="mt-1 rounded-2xl bg-tile px-4 py-3 text-small text-pretty text-ink-soft"
      >
        {{ t('webui.groups.settings_membership.remote_members', { count: formatCount(remoteMembers) }, remoteMembers) }}
      </p>
    </fieldset>

    <p v-if="opening && pending" class="rounded-2xl bg-tile px-4 py-3 text-small text-pretty text-ink-soft">
      {{ t('webui.groups.settings_membership.pending_requests', { count: formatCount(pending) }, pending) }}
    </p>
    <p v-else-if="closing" class="rounded-2xl bg-tile px-4 py-3 text-small text-pretty text-ink-soft">
      {{ closingNote }}
    </p>

    <p v-if="update.isError.value" class="text-small text-like" role="alert">
      {{ getErrorMessage(update.error.value, t('webui.groups.settings_membership.save_failed')) }}
    </p>

    <div class="flex items-center gap-3">
      <button type="submit" :class="primaryButton" :disabled="!dirty || update.isPending.value">
        {{ update.isPending.value ? t('webui.common.saving') : t('webui.common.save_changes') }}
      </button>
      <span v-if="saved && !dirty" class="flex items-center gap-1.5 text-small text-mute" role="status">
        <AppIcon name="checkmark" :size="16" />
        {{ t('webui.common.saved_status') }}
      </span>
    </div>
  </form>
</template>
