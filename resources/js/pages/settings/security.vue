<script setup lang="ts">
import { useMutation, useQuery, useQueryClient } from '@tanstack/vue-query'
import { computed, ref } from 'vue'
import { keys } from '@/api/keys'
import { deactivateAccount, deleteAccount, fetchSecuritySettings } from '@/api/settings'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import SettingsCard from '@/components/Settings/SettingsCard.vue'
import SettingsLinkRow from '@/components/Settings/SettingsLinkRow.vue'
import SettingsLoadError from '@/components/Settings/SettingsLoadError.vue'
import SettingsPage from '@/components/Settings/SettingsPage.vue'
import SettingsSkeleton from '@/components/Settings/SettingsSkeleton.vue'
import { getErrorMessage, getValidationErrors } from '@/lib/http'
import { settingsRoute } from '@/lib/settingsNav'

const queryClient = useQueryClient()

const security = useQuery({
  queryKey: keys.settings('security'),
  queryFn: fetchSecuritySettings,
})

const removal = ref<'deactivate' | 'delete' | null>(null)

const remove = useMutation({
  mutationFn: ({ kind, password }: { kind: 'deactivate' | 'delete'; password: string }) =>
    kind === 'delete' ? deleteAccount(password) : deactivateAccount(password),
  onSuccess: () => {
    queryClient.clear()
    window.location.assign('/')
  },
})

const sessionsRoute = settingsRoute("Where you're signed in")
const settings = computed(() => security.data.value)
const twoFactor = computed(() => settings.value?.two_factor)
const removeError = computed(() => {
  const errors = getValidationErrors(remove.error.value)
  return errors.password?.[0] ?? (remove.isError.value ? getErrorMessage(remove.error.value) : '')
})

function openRemoval(kind: 'deactivate' | 'delete') {
  remove.reset()
  removal.value = kind
}

function confirmRemoval({ password }: { password: string }) {
  if (removal.value) {
    remove.mutate({ kind: removal.value, password })
  }
}
</script>

<template>
  <SettingsPage page="Security" title="Security">
    <SettingsSkeleton v-if="security.isPending.value" :rows="3" />
    <SettingsLoadError v-else-if="security.isError.value" @retry="security.refetch()" />

    <template v-else>
      <SettingsCard title="Sign-in">
        <SettingsLinkRow
          v-if="twoFactor"
          label="Two-factor authentication"
          :hint="
            twoFactor.enabled
              ? 'A code from your authenticator app is needed to sign in.'
              : 'Add a second step when you sign in.'
          "
          :value="twoFactor.enabled ? 'On' : 'Off'"
          :to="settingsRoute('Two-factor authentication')"
          class="px-4 hover:bg-tile"
        />
        <SettingsLinkRow
          label="Password"
          hint="Change your password"
          :to="settingsRoute('Password')"
          class="px-4 hover:bg-tile"
        />
      </SettingsCard>

      <SettingsCard title="Activity">
        <SettingsLinkRow
          label="Where you're signed in"
          hint="Recent sign-ins by browser and network"
          :to="sessionsRoute"
          class="px-4 hover:bg-tile"
        />
        <SettingsLinkRow
          label="Account activity"
          hint="Sign-ins and changes to your account"
          :to="settingsRoute('Account activity')"
          class="px-4 hover:bg-tile"
        />
      </SettingsCard>

      <SettingsCard v-if="settings?.can_delete || settings?.can_deactivate" title="Danger zone">
        <SettingsLinkRow
          v-if="settings.can_deactivate"
          label="Deactivate account"
          hint="Hide your profile and posts until you sign in again."
          tone="danger"
          class="px-4 hover:bg-tile"
          @click="openRemoval('deactivate')"
        />
        <SettingsLinkRow
          v-if="settings.can_delete"
          label="Delete account"
          hint="Permanently delete your account, posts and followers after 30 days."
          tone="danger"
          class="px-4 hover:bg-tile"
          @click="openRemoval('delete')"
        />
      </SettingsCard>
    </template>
  </SettingsPage>

  <ConfirmModal
    v-if="removal === 'deactivate'"
    title="Deactivate account"
    body="Your profile, posts, comments and likes will be hidden until you sign in again. Apps signed in to your account will be signed out."
    confirm-label="Deactivate"
    pending-label="Deactivating"
    tone="danger"
    require-password
    :pending="remove.isPending.value"
    :error="removeError"
    @confirm="confirmRemoval"
    @close="removal = null"
  />

  <ConfirmModal
    v-if="removal === 'delete'"
    title="Delete account"
    body="Your account will be scheduled for deletion and removed for good after 30 days. This can't be undone."
    confirm-label="Delete account"
    pending-label="Deleting"
    tone="danger"
    require-password
    acknowledge="I understand my posts, followers and data will be permanently deleted."
    :pending="remove.isPending.value"
    :error="removeError"
    @confirm="confirmRemoval"
    @close="removal = null"
  />
</template>
