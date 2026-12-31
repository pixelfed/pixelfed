<script setup lang="ts">
import { useQuery } from '@tanstack/vue-query'
import { computed } from 'vue'
import { keys } from '@/api/keys'
import { fetchAccountSettings, fetchEmailSettings } from '@/api/settings'
import SettingsCard from '@/components/Settings/SettingsCard.vue'
import SettingsLinkRow from '@/components/Settings/SettingsLinkRow.vue'
import SettingsPage from '@/components/Settings/SettingsPage.vue'
import { settingsGroup, settingsRoute, visiblePages } from '@/lib/settingsNav'
import type { SettingsNavPage } from '@/lib/settingsNav'
import { formatBytes } from '@/utils/format'

const account = useQuery({
  queryKey: keys.settings('account'),
  queryFn: fetchAccountSettings,
  staleTime: 60_000,
})

const email = useQuery({
  queryKey: keys.settings('email'),
  queryFn: fetchEmailSettings,
  staleTime: 60_000,
})

const settings = computed(() => account.data.value)
const storage = computed(() => settings.value?.storage ?? null)
const pages = computed(() => {
  const group = settingsGroup('Account')
  return group ? visiblePages(group, settings.value) : []
})
const signIn = computed(() => pages.value.filter((page) => !isMoving(page)))
const moving = computed(() => pages.value.filter(isMoving))
const language = computed(() => {
  const code = settings.value?.language
  const match = settings.value?.languages.find((option) => option.code === code)
  return match?.native_name || match?.name || ''
})

function isMoving(page: SettingsNavPage): boolean {
  return page.key === 'Account aliases' || page.key === 'Move account'
}

function value(page: SettingsNavPage): string {
  if (page.key === 'Email') {
    return email.data.value?.email ?? ''
  }
  if (page.key === 'Language') {
    return language.value
  }
  return ''
}
</script>

<template>
  <SettingsPage page="Account" title="Account">
    <SettingsCard>
      <SettingsLinkRow
        v-for="page in signIn"
        :key="page.key"
        :label="page.key"
        :hint="page.hint"
        :value="value(page)"
        :to="settingsRoute(page.key)"
        class="px-4 hover:bg-tile"
      />
    </SettingsCard>

    <SettingsCard v-if="moving.length" title="Moving accounts">
      <SettingsLinkRow
        v-for="page in moving"
        :key="page.key"
        :label="page.key"
        :hint="page.hint"
        :to="settingsRoute(page.key)"
        class="px-4 hover:bg-tile"
      />
    </SettingsCard>

    <section v-if="storage" aria-label="Storage" data-setting="Storage" class="flex flex-col gap-2 px-1 pt-1">
      <h2 class="text-small font-semibold text-mute">Storage</h2>
      <div
        role="progressbar"
        :aria-valuenow="storage.percent"
        aria-valuemin="0"
        aria-valuemax="100"
        aria-label="Storage used"
        class="h-2 overflow-hidden rounded-full bg-tile"
      >
        <span
          class="block h-full rounded-full"
          :class="storage.percent >= 90 ? 'bg-like' : 'bg-primary'"
          :style="{ width: `${storage.percent}%` }"
        />
      </div>
      <p class="flex justify-between text-caption text-mute">
        <span>{{ storage.percent }}% used</span>
        <span>{{ formatBytes(storage.used) }} of {{ formatBytes(storage.limit) }}</span>
      </p>
    </section>
  </SettingsPage>
</template>
