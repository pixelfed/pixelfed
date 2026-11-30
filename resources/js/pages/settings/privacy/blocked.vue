<script setup lang="ts">
import { fetchBlockedAccounts, unblockAccount } from '@/api/relationships'
import ManagedAccountList from '@/components/Settings/ManagedAccountList.vue'
import SettingsPage from '@/components/Settings/SettingsPage.vue'
</script>

<template>
  <SettingsPage
    page="Privacy"
    title="Blocked accounts"
    description="Blocked accounts can't follow you, see your posts or message you."
    :back="{ to: { name: 'settingsPrivacy' }, label: 'Privacy' }"
  >
    <ManagedAccountList
      list-key="blocked"
      :fetch-page="fetchBlockedAccounts"
      :action="unblockAccount"
      action-label="Unblock"
      empty="You haven't blocked anyone."
    />
  </SettingsPage>
</template>
