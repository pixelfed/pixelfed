<script setup lang="ts">
import { useQuery } from '@tanstack/vue-query'
import { keys } from '@/api/keys'
import { fetchPrivacyCounts } from '@/api/settings'
import SettingsCard from '@/components/Settings/SettingsCard.vue'
import SettingsLinkRow from '@/components/Settings/SettingsLinkRow.vue'
import SettingsPage from '@/components/Settings/SettingsPage.vue'
import { settingsRoute } from '@/lib/settingsNav'
import type { PrivacyCounts, SettingsPageKey } from '@/types/settings'
import { formatCount } from '@/utils/format'

const ROWS: { key: SettingsPageKey; hint: string; count: keyof PrivacyCounts }[] = [
  { key: 'Blocked accounts', hint: "They can't follow you, see your posts or message you", count: 'blocked' },
  { key: 'Muted accounts', hint: 'Their posts stay out of your feeds', count: 'muted' },
  { key: 'Blocked servers', hint: 'Nobody from these servers can reach you', count: 'domains' },
]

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
  <SettingsPage page="Blocked and muted" title="Blocked and muted">
    <SettingsCard>
      <SettingsLinkRow
        v-for="row in ROWS"
        :key="row.key"
        :label="row.key"
        :hint="row.hint"
        :value="value(row.count)"
        :to="settingsRoute(row.key)"
        class="px-4 hover:bg-tile"
      />
    </SettingsCard>
  </SettingsPage>
</template>
