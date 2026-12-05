<script setup lang="ts">
import { useQuery } from '@tanstack/vue-query'
import { computed, nextTick, onMounted, ref } from 'vue'
import type { RouteLocationRaw } from 'vue-router'
import { keys } from '@/api/keys'
import { fetchAccountSettings } from '@/api/settings'
import type { SettingsPageKey } from '@/types/settings'

const props = defineProps<{
  page: SettingsPageKey
  isDock: boolean
}>()

const SECTIONS: { label: SettingsPageKey; to: RouteLocationRaw }[] = [
  { label: 'Account', to: { name: 'settings' } },
  { label: 'Profile layout', to: { name: 'settingsProfileLayout' } },
  { label: 'Email', to: { name: 'settingsEmail' } },
  { label: 'Password', to: { name: 'settingsPassword' } },
  { label: 'Privacy', to: { name: 'settingsPrivacy' } },
  { label: 'Security', to: { name: 'settingsSecurity' } },
  { label: 'Notifications', to: { name: 'settingsNotifications' } },
  { label: 'Media', to: { name: 'settingsMedia' } },
  { label: 'Portfolio', to: { name: 'settingsPortfolio' } },
  { label: 'Filters', to: { name: 'settingsFilters' } },
  { label: 'Timelines', to: { name: 'settingsTimelines' } },
  { label: 'Discover', to: { name: 'settingsDiscover' } },
  { label: 'Relationships', to: { name: 'settingsRelationships' } },
  { label: 'Accessibility', to: { name: 'settingsAccessibility' } },
  { label: 'Applications', to: { name: 'settingsApplications' } },
  { label: 'Import', to: { name: 'settingsImport' } },
  { label: 'Export', to: { name: 'settingsExport' } },
]

const account = useQuery({
  queryKey: keys.settings('account'),
  queryFn: fetchAccountSettings,
  staleTime: 60_000,
})

const sections = computed(() => {
  const extra: { label: SettingsPageKey; to: RouteLocationRaw }[] = []
  if (account.data.value?.parental_controls || props.page === 'Parental controls') {
    extra.push({ label: 'Parental controls', to: { name: 'settingsParental' } })
  }
  if (account.data.value?.developers || props.page === 'Developers') {
    extra.push({ label: 'Developers', to: { name: 'settingsDevelopers' } })
  }
  return [...SECTIONS, ...extra]
})

const chips = ref<HTMLElement | null>(null)

onMounted(async () => {
  if (!props.isDock) {
    return
  }
  await nextTick()
  chips.value?.querySelector('[aria-current="page"]')?.scrollIntoView({ block: 'nearest', inline: 'center' })
})

const navItem = 'flex min-h-touch items-center rounded-xl px-3 text-[15px] hover:bg-tile'
const chip = 'flex h-touch shrink-0 items-center rounded-full px-[18px] text-[15px]'
</script>

<template>
  <nav
    v-if="isDock"
    ref="chips"
    aria-label="Settings"
    class="-mx-4 flex [scrollbar-width:none] gap-2 overflow-x-auto px-4 sm:mx-0 sm:px-0"
  >
    <RouterLink
      v-for="section in sections"
      :key="section.label"
      :to="section.to"
      :aria-current="page === section.label ? 'page' : undefined"
      :class="[chip, page === section.label ? 'bg-ink font-semibold text-bg' : 'bg-tile font-medium hover:bg-screen']"
    >
      {{ section.label }}
    </RouterLink>
  </nav>

  <nav v-else aria-label="Settings" class="flex w-full shrink-0 flex-col gap-0.5 pb-6 md:sticky md:top-0 md:w-[220px]">
    <h1 class="flex h-16 items-center px-3 font-display text-title">Settings</h1>
    <RouterLink
      v-for="section in sections"
      :key="section.label"
      :to="section.to"
      :aria-current="page === section.label ? 'page' : undefined"
      :class="[navItem, page === section.label ? 'bg-tile font-semibold' : '']"
    >
      {{ section.label }}
    </RouterLink>
  </nav>
</template>
