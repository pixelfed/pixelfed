<script setup lang="ts">
import { computed } from 'vue'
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

const TYPES: { key: keyof NotificationPatch; label: string; hint: string }[] = [
  { key: 'notify_like', label: 'Likes', hint: 'When someone likes your post.' },
  { key: 'notify_comment', label: 'Comments', hint: 'When someone comments on your post.' },
  { key: 'notify_mention', label: 'Mentions', hint: 'When someone mentions you.' },
  { key: 'notify_follow', label: 'Follows', hint: 'When someone follows you.' },
]

const notifications = useSettingsResource({
  section: 'notifications',
  fetch: fetchNotificationSettings,
  update: updateNotificationSettings,
})

const settings = computed(() => notifications.data.value)
const groups = useGroupsConfig()
</script>

<template>
  <SettingsPage page="Notifications" title="Notifications" :status="notifications.status.value">
    <SettingsSkeleton v-if="notifications.query.isPending.value" :rows="5" />
    <SettingsLoadError v-else-if="notifications.query.isError.value" @retry="notifications.query.refetch()" />

    <template v-else-if="settings">
      <SettingsSection title="In Pixelfed" footer="Turning these off stops them everywhere.">
        <SwitchRow
          :model-value="settings.notify_collections"
          label="Collections"
          hint="When someone adds your post to a collection, here or on another server."
          @update:model-value="(value) => notifications.save({ notify_collections: value })"
        />
        <SwitchRow
          :model-value="settings.notify_starter_kits"
          label="Starter kits"
          hint="When someone adds you to a starter kit, here or on another server."
          @update:model-value="(value) => notifications.save({ notify_starter_kits: value })"
        />
        <SwitchRow
          :model-value="settings.notify_story_shares"
          label="Posts in stories"
          hint="When someone adds your post to their story, here or on another server."
          @update:model-value="(value) => notifications.save({ notify_story_shares: value })"
        />
      </SettingsSection>

      <SettingsSection v-if="groups.isSuccess.value" title="Groups">
        <SettingsLinkRow
          label="Group notifications"
          hint="Likes, comments, requests and a level for each group."
          :to="{ name: 'settingsGroupNotifications' }"
        />
      </SettingsSection>

      <SettingsSection
        v-if="settings.email_digest_available || settings.email_inactive_available"
        title="Email"
        footer="You always get emails about your password and account security."
      >
        <SwitchRow
          v-if="settings.email_digest_available"
          :model-value="settings.email_digest"
          label="Weekly digest"
          hint="Your week and popular photos from people you follow, once a week."
          @update:model-value="(value) => notifications.save({ email_digest: value })"
        />
        <SwitchRow
          v-if="settings.email_inactive_available"
          :model-value="settings.email_inactive"
          label="If I'm away for a while"
          hint="One email if you haven't opened Pixelfed for six months."
          @update:model-value="(value) => notifications.save({ email_inactive: value })"
        />
      </SettingsSection>

      <SettingsNotice v-if="!settings.push_available" icon="notifications-outline">
        <p>Push notifications aren't set up on this server yet. Your choices are saved and apply once they are.</p>
      </SettingsNotice>
      <SettingsNotice v-else-if="!settings.push_active" icon="notifications-outline">
        <p>Turn on notifications in the Pixelfed app to get these on your phone.</p>
      </SettingsNotice>

      <SettingsSection title="Push notifications" footer="These apply to every device where push notifications are on.">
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
