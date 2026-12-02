<script setup lang="ts">
import SettingsSection from '@/components/Settings/SettingsSection.vue'
import SwitchRow from '@/components/SwitchRow.vue'
import type { ChildPermission, ChildPermissions } from '@/types/settings'

withDefaults(defineProps<{ disabled?: boolean }>(), { disabled: false })

const model = defineModel<ChildPermissions>({ required: true })

const GROUPS: { title: string; footer?: string; items: { key: ChildPermission; label: string; hint?: string }[] }[] = [
  {
    title: 'Allowed actions',
    items: [
      { key: 'post', label: 'Post photos and videos' },
      { key: 'comment', label: 'Comment' },
      { key: 'like', label: 'Like' },
      { key: 'share', label: 'Share posts' },
      { key: 'follow', label: 'Follow people' },
      { key: 'bookmark', label: 'Bookmark posts' },
      { key: 'story', label: 'Add to stories' },
      { key: 'collection', label: 'Add to collections' },
    ],
  },
  {
    title: 'Features',
    items: [
      { key: 'discovery_feeds', label: 'Discovery feeds', hint: 'Public, network and discover feeds' },
      { key: 'dms', label: 'Direct messages' },
      { key: 'federation', label: 'Federation', hint: 'See and interact with people on other servers' },
    ],
  },
  {
    title: 'Preferences',
    items: [
      { key: 'private', label: 'Private account', hint: 'Only approved followers see their posts' },
      { key: 'hide_network', label: 'Hide connections', hint: 'Hide who they follow and who follows them' },
      { key: 'hide_cw', label: 'Hide sensitive media' },
    ],
  },
]

function set(key: ChildPermission, value: boolean) {
  model.value = { ...model.value, [key]: value }
}
</script>

<template>
  <SettingsSection v-for="group in GROUPS" :key="group.title" :title="group.title">
    <SwitchRow
      v-for="item in group.items"
      :key="item.key"
      :model-value="model[item.key]"
      :label="item.label"
      :hint="item.hint"
      :disabled="disabled"
      @update:model-value="set(item.key, $event)"
    />
  </SettingsSection>
</template>
