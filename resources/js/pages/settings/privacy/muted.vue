<script setup lang="ts">
import { fetchMutedAccounts, unmuteAccount } from '@/api/relationships'
import ManagedAccountList from '@/components/Settings/ManagedAccountList.vue'
import SettingsPage from '@/components/Settings/SettingsPage.vue'
</script>

<template>
  <SettingsPage
    page="Muted accounts"
    title="Muted accounts"
    description="You won't see posts from muted accounts. They aren't told they're muted."
  >
    <ManagedAccountList
      list-key="muted"
      :fetch-page="fetchMutedAccounts"
      :action="unmuteAccount"
      action-label="Unmute"
      empty="You haven't muted anyone."
    />
  </SettingsPage>
</template>
