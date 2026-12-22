<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import { fetchBlockedAccounts, unblockAccount } from '@/api/relationships'
import ManagedAccountList from '@/components/Settings/ManagedAccountList.vue'
import SettingsPage from '@/components/Settings/SettingsPage.vue'

const { t } = useI18n()
</script>

<template>
  <SettingsPage
    page="Blocked accounts"
    :title="t('webui.settings.shared.blocked_accounts')"
    :description="t('webui.settings.privacy_blocked.description')"
  >
    <ManagedAccountList
      list-key="blocked"
      :fetch-page="fetchBlockedAccounts"
      :action="unblockAccount"
      :action-label="t('webui.common.unblock')"
      :empty="t('webui.settings.privacy_blocked.empty')"
    />
  </SettingsPage>
</template>
