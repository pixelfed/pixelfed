<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { fetchNotificationSettings, updateNotificationSettings } from '@/api/settings'
import SettingsLinkRow from '@/components/Settings/SettingsLinkRow.vue'
import SettingsLoadError from '@/components/Settings/SettingsLoadError.vue'
import SettingsNotice from '@/components/Settings/SettingsNotice.vue'
import SettingsPage from '@/components/Settings/SettingsPage.vue'
import SettingsSection from '@/components/Settings/SettingsSection.vue'
import SettingsSkeleton from '@/components/Settings/SettingsSkeleton.vue'
import SwitchRow from '@/components/SwitchRow.vue'
import { useGroupsConfig } from '@/composables/useGroups'
import { useSettingsResource } from '@/composables/useSettings'
import type { NotificationPatch } from '@/types/settings'

const { t } = useI18n()

const TYPES = computed<{ key: keyof NotificationPatch; label: string; hint: string }[]>(() => [
  { key: 'notify_like', label: t('webui.common.likes'), hint: t('webui.settings.notifications.like_hint') },
  { key: 'notify_comment', label: t('webui.common.comments'), hint: t('webui.settings.notifications.comment_hint') },
  {
    key: 'notify_mention',
    label: t('webui.settings.shared.mentions'),
    hint: t('webui.settings.notifications.mention_hint'),
  },
  {
    key: 'notify_follow',
    label: t('webui.settings.notifications.follow'),
    hint: t('webui.settings.notifications.follow_hint'),
  },
])

const notifications = useSettingsResource({
  section: 'notifications',
  fetch: fetchNotificationSettings,
  update: updateNotificationSettings,
})

const settings = computed(() => notifications.data.value)
const groups = useGroupsConfig()
</script>

<template>
  <SettingsPage
    page="Notifications"
    :title="t('webui.settings.notifications.title')"
    :status="notifications.status.value"
  >
    <SettingsSkeleton v-if="notifications.query.isPending.value" :rows="5" />
    <SettingsLoadError v-else-if="notifications.query.isError.value" @retry="notifications.query.refetch()" />

    <template v-else-if="settings">
      <SettingsSection
        :title="t('webui.settings.notifications.in_pixelfed')"
        :footer="t('webui.settings.notifications.in_pixelfed_footer')"
      >
        <SwitchRow
          :model-value="settings.notify_collections"
          :label="t('webui.common.collections')"
          :hint="t('webui.settings.notifications.collections_hint')"
          @update:model-value="(value) => notifications.save({ notify_collections: value })"
        />
        <SwitchRow
          :model-value="settings.notify_starter_kits"
          :label="t('webui.settings.shared.starter_kits')"
          :hint="t('webui.settings.notifications.starter_kits_hint')"
          @update:model-value="(value) => notifications.save({ notify_starter_kits: value })"
        />
        <SwitchRow
          :model-value="settings.notify_story_shares"
          :label="t('webui.settings.notifications.story_shares')"
          :hint="t('webui.settings.notifications.story_shares_hint')"
          @update:model-value="(value) => notifications.save({ notify_story_shares: value })"
        />
      </SettingsSection>

      <SettingsSection v-if="groups.isSuccess.value" :title="t('webui.settings.shared.groups')">
        <SettingsLinkRow
          :label="t('webui.settings.notifications.group_notifications')"
          :hint="t('webui.settings.notifications.group_notifications_hint')"
          :to="{ name: 'settingsGroupNotifications' }"
        />
      </SettingsSection>

      <SettingsNotice v-if="!settings.push_available" icon="notifications-outline">
        <p>{{ t('webui.settings.notifications.push_unavailable') }}</p>
      </SettingsNotice>
      <SettingsNotice v-else-if="!settings.push_active" icon="notifications-outline">
        <p>{{ t('webui.settings.notifications.push_inactive') }}</p>
      </SettingsNotice>

      <SettingsSection
        :title="t('webui.settings.notifications.push')"
        :footer="t('webui.settings.notifications.push_footer')"
      >
        <SwitchRow
          v-for="type in TYPES"
          :key="type.key"
          :model-value="settings[type.key]"
          :label="type.label"
          :hint="type.hint"
          @update:model-value="(value) => notifications.save({ [type.key]: value })"
        />
      </SettingsSection>
    </template>
  </SettingsPage>
</template>
