<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { keys } from '@/api/keys'
import { fetchAccountLog } from '@/api/settings'
import SettingsPage from '@/components/Settings/SettingsPage.vue'
import SettingsSkeleton from '@/components/Settings/SettingsSkeleton.vue'
import { useSettingsList } from '@/composables/useSettings'
import type { AccountLogEntry } from '@/types/settings'
import { timeAgo } from '@/utils/format'
import { textButton } from '@/utils/form'

const { t } = useI18n()

const ACTIONS = computed<Record<string, string>>(() => ({
  'auth.login': t('webui.settings.security_activity.login'),
  'auth.failed': t('webui.settings.security_activity.login_failed'),
  'account.edit.password': t('webui.settings.security_activity.password_changed'),
  'account.edit.email': t('webui.settings.security_activity.email_changed'),
  'account.security.2fa.enable': t('webui.settings.security_activity.two_factor_on'),
  'account.security.2fa.remove': t('webui.settings.security_activity.two_factor_off'),
  'account.security.2fa.recovery': t('webui.settings.security_activity.recovery_regenerated'),
  'account.apps.revoke': t('webui.settings.security_activity.app_revoked'),
}))

const log = useSettingsList(keys.settingsList('security', 'activity'), fetchAccountLog)

function describe(entry: AccountLogEntry): string {
  return ACTIONS.value[entry.action] ?? entry.message ?? entry.action
}

function details(parts: (string | null | undefined)[]): string {
  return parts.filter(Boolean).join(' · ')
}
</script>

<template>
  <SettingsPage
    page="Account activity"
    :title="t('webui.settings.shared.account_activity')"
    :description="t('webui.settings.security_activity.description')"
  >
    <SettingsSkeleton v-if="log.query.isPending.value" :rows="3" />
    <p v-else-if="log.query.isError.value" class="py-3 text-mute">
      {{ t('webui.settings.security_activity.load_failed') }}
    </p>
    <p v-else-if="log.items.value.length === 0" class="py-3 text-mute">
      {{ t('webui.settings.security_activity.empty') }}
    </p>
    <template v-else>
      <ul class="flex flex-col divide-y divide-line border-y border-line">
        <li v-for="entry in log.items.value" :key="entry.id" class="flex min-h-14 flex-col justify-center gap-0.5 py-2">
          <span class="text-[15px]">{{ describe(entry) }}</span>
          <span class="truncate text-caption text-mute">
            {{
              details([
                timeAgo(entry.created_at),
                entry.browser && entry.platform
                  ? t('webui.settings.shared.browser_on_platform', { browser: entry.browser, platform: entry.platform })
                  : null,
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
        {{ log.query.isFetchingNextPage.value ? t('webui.common.loading') : t('webui.common.show_more') }}
      </button>
    </template>
  </SettingsPage>
</template>
