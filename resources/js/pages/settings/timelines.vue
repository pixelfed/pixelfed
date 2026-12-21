<script setup lang="ts">
import { useQueryClient } from '@tanstack/vue-query'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { keys } from '@/api/keys'
import { fetchTimelineSettings, updateTimelineSettings } from '@/api/settings'
import SettingsLoadError from '@/components/Settings/SettingsLoadError.vue'
import SettingsPage from '@/components/Settings/SettingsPage.vue'
import SettingsSection from '@/components/Settings/SettingsSection.vue'
import SettingsSkeleton from '@/components/Settings/SettingsSkeleton.vue'
import SwitchRow from '@/components/SwitchRow.vue'
import { useSettingsResource } from '@/composables/useSettings'

const { t } = useI18n()

const queryClient = useQueryClient()

const timelines = useSettingsResource({
  section: 'timelines',
  fetch: fetchTimelineSettings,
  update: updateTimelineSettings,
  onSaved: () => queryClient.resetQueries({ queryKey: keys.timeline('home') }),
})

const settings = computed(() => timelines.data.value)
</script>

<template>
  <SettingsPage page="Timelines" :title="t('webui.settings.timelines.title')" :status="timelines.status.value">
    <SettingsSkeleton v-if="timelines.query.isPending.value" :rows="2" />
    <SettingsLoadError v-else-if="timelines.query.isError.value" @retry="timelines.query.refetch()" />

    <SettingsSection
      v-else-if="settings"
      :title="t('webui.settings.timelines.home_feed')"
      :footer="t('webui.settings.timelines.home_feed_footer')"
    >
      <SwitchRow
        :model-value="settings.reblogs_enabled"
        :label="t('webui.settings.timelines.show_shares')"
        :hint="t('webui.settings.timelines.show_shares_hint')"
        @update:model-value="(value) => timelines.save({ reblogs_enabled: value })"
      />
      <SwitchRow
        :model-value="settings.photo_reblogs_only"
        :label="t('webui.settings.timelines.photo_shares')"
        :hint="t('webui.settings.timelines.photo_shares_hint')"
        :disabled="!settings.reblogs_enabled"
        @update:model-value="(value) => timelines.save({ photo_reblogs_only: value })"
      />
    </SettingsSection>
  </SettingsPage>
</template>
