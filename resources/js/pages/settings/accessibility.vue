<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { fetchAccessibilitySettings, updateAccessibilitySettings } from '@/api/settings'
import SettingsLoadError from '@/components/Settings/SettingsLoadError.vue'
import SettingsPage from '@/components/Settings/SettingsPage.vue'
import SettingsSection from '@/components/Settings/SettingsSection.vue'
import SettingsSkeleton from '@/components/Settings/SettingsSkeleton.vue'
import SwitchRow from '@/components/SwitchRow.vue'
import { useSettingsResource } from '@/composables/useSettings'
import type { AccessibilitySettings } from '@/types/settings'

const { t } = useI18n()

const OPTIONS = computed<{ key: keyof AccessibilitySettings; label: string; hint: string }[]>(() => [
  {
    key: 'reduce_motion',
    label: t('webui.settings.accessibility.reduce_motion'),
    hint: t('webui.settings.accessibility.reduce_motion_hint'),
  },
  {
    key: 'high_contrast_mode',
    label: t('webui.settings.accessibility.high_contrast'),
    hint: t('webui.settings.accessibility.high_contrast_hint'),
  },
  {
    key: 'optimize_screen_reader',
    label: t('webui.settings.accessibility.screen_reader'),
    hint: t('webui.settings.accessibility.screen_reader_hint'),
  },
  {
    key: 'disable_video_autoplay',
    label: t('webui.settings.accessibility.video_autoplay_off'),
    hint: t('webui.settings.accessibility.video_autoplay_off_hint'),
  },
  {
    key: 'autoplay_gifs',
    label: t('webui.settings.accessibility.autoplay_gifs'),
    hint: t('webui.settings.accessibility.autoplay_gifs_hint'),
  },
])

const accessibility = useSettingsResource({
  section: 'accessibility',
  fetch: fetchAccessibilitySettings,
  update: updateAccessibilitySettings,
})

const settings = computed(() => accessibility.data.value)
</script>

<template>
  <SettingsPage
    page="Accessibility"
    :title="t('webui.settings.accessibility.title')"
    :status="accessibility.status.value"
  >
    <SettingsSkeleton v-if="accessibility.query.isPending.value" :rows="5" />
    <SettingsLoadError v-else-if="accessibility.query.isError.value" @retry="accessibility.query.refetch()" />

    <SettingsSection v-else-if="settings" :footer="t('webui.settings.accessibility.footer')">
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
