<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import SettingsSection from '@/components/Settings/SettingsSection.vue'
import SwitchRow from '@/components/SwitchRow.vue'
import type { ChildPermission, ChildPermissions } from '@/types/settings'

withDefaults(defineProps<{ disabled?: boolean }>(), { disabled: false })

const { t } = useI18n()
const model = defineModel<ChildPermissions>({ required: true })

const GROUPS: { title: string; footer?: string; items: { key: ChildPermission; label: string; hint?: string }[] }[] = [
  {
    title: 'webui.settings.child_permissions.allowed_actions',
    items: [
      { key: 'post', label: 'webui.settings.child_permissions.post' },
      { key: 'comment', label: 'webui.common.comment' },
      { key: 'like', label: 'webui.common.like' },
      { key: 'share', label: 'webui.settings.child_permissions.share' },
      { key: 'follow', label: 'webui.settings.child_permissions.follow' },
      { key: 'bookmark', label: 'webui.settings.child_permissions.bookmark' },
      { key: 'story', label: 'webui.settings.child_permissions.story' },
      { key: 'collection', label: 'webui.settings.child_permissions.collection' },
    ],
  },
  {
    title: 'webui.settings.child_permissions.features',
    items: [
      {
        key: 'discovery_feeds',
        label: 'webui.settings.child_permissions.discovery_feeds',
        hint: 'webui.settings.child_permissions.discovery_feeds_hint',
      },
      { key: 'dms', label: 'webui.settings.child_permissions.dms' },
      {
        key: 'federation',
        label: 'webui.settings.child_permissions.federation',
        hint: 'webui.settings.child_permissions.federation_hint',
      },
    ],
  },
  {
    title: 'webui.settings.child_permissions.preferences',
    items: [
      {
        key: 'private',
        label: 'webui.settings.child_permissions.private',
        hint: 'webui.settings.child_permissions.private_hint',
      },
      {
        key: 'hide_network',
        label: 'webui.settings.child_permissions.hide_network',
        hint: 'webui.settings.child_permissions.hide_network_hint',
      },
      { key: 'hide_cw', label: 'webui.settings.child_permissions.hide_cw' },
    ],
  },
]
function set(key: ChildPermission, value: boolean) {
  model.value = { ...model.value, [key]: value }
}
</script>

<template>
  <SettingsSection v-for="group in GROUPS" :key="group.title" :title="t(group.title)">
    <SwitchRow
      v-for="item in group.items"
      :key="item.key"
      :model-value="model[item.key]"
      :label="t(item.label)"
      :hint="item.hint ? t(item.hint) : undefined"
      :disabled="disabled"
      @update:model-value="set(item.key, $event)"
    />
  </SettingsSection>
</template>
