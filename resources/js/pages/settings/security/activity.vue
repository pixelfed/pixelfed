<script setup lang="ts">
import { keys } from '@/api/keys'
import { fetchAccountLog } from '@/api/settings'
import SettingsPage from '@/components/Settings/SettingsPage.vue'
import SettingsSkeleton from '@/components/Settings/SettingsSkeleton.vue'
import { useSettingsList } from '@/composables/useSettings'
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

const log = useSettingsList(keys.settingsList('security', 'activity'), fetchAccountLog)

function describe(entry: AccountLogEntry): string {
  return ACTIONS[entry.action] ?? entry.message ?? entry.action
}

function details(parts: (string | null | undefined)[]): string {
  return parts.filter(Boolean).join(' · ')
}
</script>

<template>
  <SettingsPage
    page="Account activity"
    title="Account activity"
    description="Sign-ins and changes to your account, newest first."
  >
    <SettingsSkeleton v-if="log.query.isPending.value" :rows="3" />
    <p v-else-if="log.query.isError.value" class="py-3 text-mute">Account activity did not load.</p>
    <p v-else-if="log.items.value.length === 0" class="py-3 text-mute">No account activity yet.</p>
    <template v-else>
      <ul class="flex flex-col divide-y divide-line border-y border-line">
        <li v-for="entry in log.items.value" :key="entry.id" class="flex min-h-14 flex-col justify-center gap-0.5 py-2">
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
  </SettingsPage>
</template>
