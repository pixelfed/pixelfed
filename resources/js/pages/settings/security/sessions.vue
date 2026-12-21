<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import { useQuery } from '@tanstack/vue-query'
import { keys } from '@/api/keys'
import { fetchLoginActivity } from '@/api/settings'
import AppIcon from '@/components/AppIcon.vue'
import SettingsPage from '@/components/Settings/SettingsPage.vue'
import SettingsSkeleton from '@/components/Settings/SettingsSkeleton.vue'
import { timeAgo } from '@/utils/format'

const { t } = useI18n()

const logins = useQuery({
  queryKey: keys.settingsList('security', 'logins'),
  queryFn: fetchLoginActivity,
})

function details(parts: (string | null | undefined)[]): string {
  return parts.filter(Boolean).join(' · ')
}
</script>

<template>
  <SettingsPage
    page="Where you're signed in"
    :title="t('webui.settings.shared.where_signed_in')"
    :description="t('webui.settings.security_sessions.description')"
  >
    <SettingsSkeleton v-if="logins.isPending.value" :rows="2" />
    <p v-else-if="logins.isError.value" class="py-3 text-mute">
      {{ t('webui.settings.security_sessions.load_failed') }}
    </p>
    <p v-else-if="!logins.data.value?.length" class="py-3 text-mute">
      {{ t('webui.settings.security_sessions.empty') }}
    </p>
    <ul v-else class="flex flex-col divide-y divide-line border-y border-line">
      <li v-for="entry in logins.data.value" :key="entry.id" class="flex min-h-[64px] items-center gap-3 py-2">
        <AppIcon :name="entry.is_mobile ? 'phone-portrait-outline' : 'desktop-outline'" :size="24" class="shrink-0" />
        <div class="flex min-w-0 flex-1 flex-col gap-0.5">
          <span class="flex items-center gap-2 text-[15px] font-semibold">
            <span class="truncate">
              {{ t('webui.settings.shared.browser_on_platform', { browser: entry.browser, platform: entry.platform }) }}
            </span>
            <span
              v-if="entry.ip_current"
              class="shrink-0 rounded-full bg-tile px-2 py-0.5 text-micro font-semibold text-ink"
            >
              {{ t('webui.settings.security_sessions.this_network') }}
            </span>
          </span>
          <span class="truncate text-caption text-mute">{{ details([entry.ip, timeAgo(entry.created_at)]) }}</span>
        </div>
      </li>
    </ul>
  </SettingsPage>
</template>
