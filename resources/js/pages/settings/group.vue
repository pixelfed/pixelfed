<script setup lang="ts">
import { useQuery } from '@tanstack/vue-query'
import { computed } from 'vue'
import { keys } from '@/api/keys'
import { fetchAccountSettings, fetchPrivacyCounts } from '@/api/settings'
import SettingsCard from '@/components/Settings/SettingsCard.vue'
import SettingsLinkRow from '@/components/Settings/SettingsLinkRow.vue'
import SettingsPage from '@/components/Settings/SettingsPage.vue'
import { pageLabel, settingsGroup, settingsRoute, visiblePages } from '@/lib/settingsNav'
import type { SettingsPageKey } from '@/types/settings'
import { formatCount } from '@/utils/format'

const props = defineProps<{
  group: SettingsPageKey
}>()

const account = useQuery({
  queryKey: keys.settings('account'),
  queryFn: fetchAccountSettings,
  staleTime: 60_000,
})

const counts = useQuery({
  queryKey: keys.settings('privacy-counts'),
  queryFn: fetchPrivacyCounts,
  enabled: computed(() => props.group === 'Privacy and safety'),
})

const pages = computed(() => {
  const group = settingsGroup(props.group)
  return group ? visiblePages(group, account.data.value) : []
})

function value(key: SettingsPageKey): string {
  const data = counts.data.value
  if (!data) {
    return ''
  }
  const count =
    key === 'Blocked and muted' ? data.blocked + data.muted + data.domains : key === 'Filters' ? data.filters : 0
  return count > 0 ? formatCount(count) : ''
}
</script>

<template>
  <SettingsPage :page="group" :title="pageLabel(group)">
    <SettingsCard>
      <SettingsLinkRow
        v-for="page in pages"
        :key="page.key"
        :label="pageLabel(page.key)"
        :hint="page.hint"
        :value="value(page.key)"
        :to="settingsRoute(page.key)"
        class="px-4 hover:bg-tile"
      />
    </SettingsCard>
  </SettingsPage>
</template>
