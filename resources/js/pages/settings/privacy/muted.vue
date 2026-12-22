<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import { fetchMutedAccounts, unmuteAccount } from '@/api/relationships'
import ManagedAccountList from '@/components/Settings/ManagedAccountList.vue'
import SettingsPage from '@/components/Settings/SettingsPage.vue'

const { t } = useI18n()
</script>

<template>
  <SettingsPage
    page="Muted accounts"
    :title="t('webui.settings.shared.muted_accounts')"
    :description="t('webui.settings.privacy_muted.description')"
  >
    <ManagedAccountList
      list-key="muted"
      :fetch-page="fetchMutedAccounts"
      :action="unmuteAccount"
      :action-label="t('webui.common.unmute')"
      :empty="t('webui.settings.privacy_muted.empty')"
    />
  </SettingsPage>
</template>
