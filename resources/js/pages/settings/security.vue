<script setup lang="ts">
import { useMutation, useQuery, useQueryClient } from '@tanstack/vue-query'
import { computed, ref } from 'vue'
import { keys } from '@/api/keys'
import {
  deactivateAccount,
  deleteAccount,
  fetchAccountLog,
  fetchLoginActivity,
  fetchSecuritySettings,
} from '@/api/settings'
import AppIcon from '@/components/AppIcon.vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import SettingsLinkRow from '@/components/Settings/SettingsLinkRow.vue'
import SettingsLoadError from '@/components/Settings/SettingsLoadError.vue'
import SettingsPage from '@/components/Settings/SettingsPage.vue'
import SettingsSection from '@/components/Settings/SettingsSection.vue'
import SettingsSkeleton from '@/components/Settings/SettingsSkeleton.vue'
import { useSettingsList } from '@/composables/useSettings'
import { getErrorMessage, getValidationErrors } from '@/lib/http'
import type { AccountLogEntry } from '@/types/settings'
import { timeAgo } from '@/utils/format'
import { textButton } from '@/utils/form'

const ACTIONS: Record<string, string> = {
  'auth.login': 'Logged in',
  'auth.failed': 'Failed login attempt',
  'account.edit.password': 'Password changed',
  'account.edit.email': 'Email changed',
  'account.security.2fa.enable': 'Two-factor authentication turned on',
  'account.security.2fa.remove': 'Two-factor authentication turned off',
  'account.security.2fa.recovery': 'Recovery codes regenerated',
  'account.apps.revoke': 'App access revoked',
}

const queryClient = useQueryClient()

const security = useQuery({
  queryKey: keys.settings('security'),
  queryFn: fetchSecuritySettings,
})

const logins = useQuery({
  queryKey: keys.settingsList('security', 'logins'),
  queryFn: fetchLoginActivity,
})

const log = useSettingsList(keys.settingsList('security', 'activity'), fetchAccountLog)

const removal = ref<'deactivate' | 'delete' | null>(null)

const remove = useMutation({
  mutationFn: ({ kind, password }: { kind: 'deactivate' | 'delete'; password: string }) =>
    kind === 'delete' ? deleteAccount(password) : deactivateAccount(password),
  onSuccess: () => {
    queryClient.clear()
    window.location.assign('/')
  },
})

const settings = computed(() => security.data.value)
const twoFactor = computed(() => settings.value?.two_factor)
const removeError = computed(() => {
  const errors = getValidationErrors(remove.error.value)
  return errors.password?.[0] ?? (remove.isError.value ? getErrorMessage(remove.error.value) : '')
})

function describe(entry: AccountLogEntry): string {
  return ACTIONS[entry.action] ?? entry.message ?? entry.action
}

function details(parts: (string | null | undefined)[]): string {
  return parts.filter(Boolean).join(' · ')
}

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
    <SettingsSkeleton v-if="security.isPending.value" :rows="2" />
    <SettingsLoadError v-else-if="security.isError.value" @retry="security.refetch()" />

    <SettingsSection v-else-if="twoFactor" title="Sign-in">
      <SettingsLinkRow
        icon="shield-checkmark-outline"
        label="Two-factor authentication"
        :hint="
          twoFactor.enabled
            ? 'A code from your authenticator app is needed to sign in.'
            : 'Add a second step when you sign in.'
        "
        :value="twoFactor.enabled ? 'On' : 'Off'"
        :to="{ name: 'settingsTwoFactor' }"
      />
      <SettingsLinkRow icon="key-outline" label="Password" :to="{ name: 'settingsPassword' }" />
    </SettingsSection>

    <section aria-label="Where you're signed in" class="flex flex-col gap-1.5">
      <h3 class="text-small font-semibold text-mute">Where you've signed in</h3>
      <SettingsSkeleton v-if="logins.isPending.value" :rows="2" />
      <p v-else-if="logins.isError.value" class="py-3 text-mute">Sign-in activity did not load.</p>
      <p v-else-if="!logins.data.value?.length" class="py-3 text-mute">No recent sign-ins.</p>
      <ul v-else class="flex flex-col divide-y divide-line border-y border-line">
        <li v-for="entry in logins.data.value" :key="entry.id" class="flex min-h-[64px] items-center gap-3 py-2">
          <AppIcon :name="entry.is_mobile ? 'phone-portrait-outline' : 'desktop-outline'" :size="24" class="shrink-0" />
          <div class="flex min-w-0 flex-1 flex-col gap-0.5">
            <span class="flex items-center gap-2 text-[15px] font-semibold">
              <span class="truncate">{{ entry.browser }} on {{ entry.platform }}</span>
              <span
                v-if="entry.ip_current"
                class="shrink-0 rounded-full bg-tile px-2 py-0.5 text-micro font-semibold text-ink"
              >
                This network
              </span>
            </span>
            <span class="truncate text-caption text-mute">{{ details([entry.ip, timeAgo(entry.created_at)]) }}</span>
          </div>
        </li>
      </ul>
    </section>

    <section aria-label="Account activity" class="flex flex-col gap-1.5">
      <h3 class="text-small font-semibold text-mute">Account activity</h3>
      <SettingsSkeleton v-if="log.query.isPending.value" :rows="3" />
      <p v-else-if="log.query.isError.value" class="py-3 text-mute">Account activity did not load.</p>
      <p v-else-if="log.items.value.length === 0" class="py-3 text-mute">No account activity yet.</p>
      <template v-else>
        <ul class="flex flex-col divide-y divide-line border-y border-line">
          <li
            v-for="entry in log.items.value"
            :key="entry.id"
            class="flex min-h-14 flex-col justify-center gap-0.5 py-2"
          >
            <span class="text-[15px]">{{ describe(entry) }}</span>
            <span class="truncate text-caption text-mute">
              {{
                details([
                  timeAgo(entry.created_at),
                  entry.browser && entry.platform ? `${entry.browser} on ${entry.platform}` : null,
                  entry.ip_address,
                ])
              }}
            </span>
          </li>
        </ul>
        <button
          v-if="log.query.hasNextPage.value"
          type="button"
          :class="[textButton, 'self-start']"
          :disabled="log.query.isFetchingNextPage.value"
          @click="log.query.fetchNextPage()"
        >
          {{ log.query.isFetchingNextPage.value ? 'Loading' : 'Show more' }}
        </button>
      </template>
    </section>

    <SettingsSection v-if="settings?.can_delete || settings?.can_deactivate" title="Danger zone">
      <SettingsLinkRow
        v-if="settings.can_deactivate"
        label="Deactivate account"
        hint="Hide your profile and posts until you sign in again."
        tone="danger"
        @click="openRemoval('deactivate')"
      />
      <SettingsLinkRow
        v-if="settings.can_delete"
        label="Delete account"
        hint="Permanently delete your account, posts and followers after 30 days."
        tone="danger"
        @click="openRemoval('delete')"
      />
    </SettingsSection>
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
