<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { useQuery } from '@tanstack/vue-query'
import { keys } from '@/api/keys'
import { fetchPrivacyCounts } from '@/api/settings'
import SettingsCard from '@/components/Settings/SettingsCard.vue'
import SettingsLinkRow from '@/components/Settings/SettingsLinkRow.vue'
import SettingsPage from '@/components/Settings/SettingsPage.vue'
import { pageLabel, settingsRoute } from '@/lib/settingsNav'
import type { PrivacyCounts, SettingsPageKey } from '@/types/settings'
import { formatCount } from '@/utils/format'

const { t } = useI18n()

const ROWS = computed<{ key: SettingsPageKey; hint: string; count: keyof PrivacyCounts }[]>(() => [
  {
    key: 'Blocked accounts',
    hint: t('webui.settings.blocked_muted.blocked_accounts_hint'),
    count: 'blocked',
  },
  {
    key: 'Muted accounts',
    hint: t('webui.settings.blocked_muted.muted_accounts_hint'),
    count: 'muted',
  },
  {
    key: 'Blocked servers',
    hint: t('webui.settings.blocked_muted.blocked_servers_hint'),
    count: 'domains',
  },
])

const counts = useQuery({
  queryKey: keys.settings('privacy-counts'),
  queryFn: fetchPrivacyCounts,
})

function value(key: keyof PrivacyCounts): string {
  const count = counts.data.value?.[key]
  return count ? formatCount(count) : ''
}
</script>

<template>
  <SettingsPage page="Blocked and muted" :title="t('webui.settings.blocked_muted.title')">
    <SettingsCard>
      <SettingsLinkRow
        v-for="row in ROWS"
        :key="row.key"
        :label="pageLabel(row.key)"
        :hint="row.hint"
        :value="value(row.count)"
        :to="settingsRoute(row.key)"
        class="px-4 hover:bg-tile"
      />
    </SettingsCard>
  </SettingsPage>
</template>
