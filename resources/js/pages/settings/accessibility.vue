<script setup lang="ts">
import { computed } from 'vue'
import { fetchAccessibilitySettings, updateAccessibilitySettings } from '@/api/settings'
import AltTextCard from '@/components/alt-text/AltTextCard.vue'
import SettingsLoadError from '@/components/Settings/SettingsLoadError.vue'
import SettingsPage from '@/components/Settings/SettingsPage.vue'
import SettingsSection from '@/components/Settings/SettingsSection.vue'
import SettingsSkeleton from '@/components/Settings/SettingsSkeleton.vue'
import SwitchRow from '@/components/SwitchRow.vue'
import { setAccountMotion } from '@/composables/useMotion'
import { useSettingsResource } from '@/composables/useSettings'
import type { AccessibilitySettings } from '@/types/settings'

const OPTIONS: { key: keyof AccessibilitySettings; label: string; hint: string }[] = [
  { key: 'reduce_motion', label: 'Reduce motion', hint: 'Turn down animations and transitions.' },
  { key: 'high_contrast_mode', label: 'High contrast', hint: 'Make text and controls stand out more.' },
  { key: 'optimize_screen_reader', label: 'Screen reader mode', hint: 'Simplify layouts for screen readers.' },
  { key: 'disable_video_autoplay', label: 'Turn off video autoplay', hint: 'Videos only play when you start them.' },
  {
    key: 'autoplay_gifs',
    label: 'Play GIFs automatically',
    hint: 'GIFs loop while they are on screen. When off, hover or tap to play them.',
  },
]

const accessibility = useSettingsResource({
  section: 'accessibility',
  fetch: fetchAccessibilitySettings,
  update: updateAccessibilitySettings,
  onSaved: (data) => setAccountMotion(data.reduce_motion),
})

const settings = computed(() => accessibility.data.value)
</script>

<template>
  <SettingsPage page="Accessibility" title="Accessibility" :status="accessibility.status.value">
    <AltTextCard />
    <SettingsSkeleton v-if="accessibility.query.isPending.value" :rows="5" />
    <SettingsLoadError v-else-if="accessibility.query.isError.value" @retry="accessibility.query.refetch()" />

    <SettingsSection v-else-if="settings" footer="Saved to your account, so they follow you to other devices.">
      <SwitchRow
        v-for="option in OPTIONS"
        :key="option.key"
        :model-value="settings[option.key]"
        :label="option.label"
        :hint="option.hint"
        @update:model-value="(value) => accessibility.save({ [option.key]: value })"
      />
    </SettingsSection>
  </SettingsPage>
</template>
