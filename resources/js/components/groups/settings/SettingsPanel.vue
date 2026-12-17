<script setup lang="ts">
import SettingsActivity from '@/components/groups/settings/SettingsActivity.vue'
import SettingsBlocks from '@/components/groups/settings/SettingsBlocks.vue'
import SettingsDelete from '@/components/groups/settings/SettingsDelete.vue'
import SettingsGeneral from '@/components/groups/settings/SettingsGeneral.vue'
import SettingsLimits from '@/components/groups/settings/SettingsLimits.vue'
import SettingsMembers from '@/components/groups/settings/SettingsMembers.vue'
import SettingsMembership from '@/components/groups/settings/SettingsMembership.vue'
import SettingsReports from '@/components/groups/settings/SettingsReports.vue'
import type { Group } from '@/types/groups'
import type { GroupSettingsSection } from '@/utils/groups'

defineProps<{
  group: Group
  section: GroupSettingsSection
}>()
</script>

<template>
  <SettingsGeneral v-if="section === 'general'" :key="group.id" :group="group" />
  <SettingsMembership v-else-if="section === 'membership'" :key="`m${group.id}`" :group="group" />
  <SettingsMembers v-else-if="section === 'members'" :group="group" />
  <SettingsReports v-else-if="section === 'reports'" :group="group" />
  <SettingsBlocks v-else-if="section === 'blocked'" :group="group" />
  <SettingsLimits v-else-if="section === 'limits'" :group="group" />
  <SettingsActivity v-else-if="section === 'activity'" :group="group" />
  <SettingsDelete v-else-if="section === 'delete'" :group="group" />
</template>
