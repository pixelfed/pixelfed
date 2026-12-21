<script setup lang="ts">
import { useMutation, useQuery, useQueryClient } from '@tanstack/vue-query'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { keys } from '@/api/keys'
import { deactivateAccount, deleteAccount, fetchSecuritySettings } from '@/api/settings'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import SettingsCard from '@/components/Settings/SettingsCard.vue'
import SettingsLinkRow from '@/components/Settings/SettingsLinkRow.vue'
import SettingsLoadError from '@/components/Settings/SettingsLoadError.vue'
import SettingsPage from '@/components/Settings/SettingsPage.vue'
import SettingsSkeleton from '@/components/Settings/SettingsSkeleton.vue'
import { getErrorMessage, getValidationErrors } from '@/lib/http'
import { settingsRoute } from '@/lib/settingsNav'

const { t } = useI18n()

const queryClient = useQueryClient()

const security = useQuery({
  queryKey: keys.settings('security'),
  queryFn: fetchSecuritySettings,
})

const removal = ref<'deactivate' | 'delete' | null>(null)

const remove = useMutation({
  mutationFn: ({ kind, password }: { kind: 'deactivate' | 'delete'; password: string }) =>
    kind === 'delete' ? deleteAccount(password) : deactivateAccount(password),
  onSuccess: () => {
    queryClient.clear()
    window.location.assign('/')
  },
})

const sessionsRoute = settingsRoute("Where you're signed in")
const settings = computed(() => security.data.value)
const twoFactor = computed(() => settings.value?.two_factor)
const removeError = computed(() => {
  const errors = getValidationErrors(remove.error.value)
  return errors.password?.[0] ?? (remove.isError.value ? getErrorMessage(remove.error.value) : '')
})

function openRemoval(kind: 'deactivate' | 'delete') {
  remove.reset()
  removal.value = kind
}

function confirmRemoval({ password }: { password: string }) {
  if (removal.value) {
    remove.mutate({ kind: removal.value, password })
  }
}
</script>

<template>
  <SettingsPage page="Security" :title="t('webui.settings.security.title')">
    <SettingsSkeleton v-if="security.isPending.value" :rows="3" />
    <SettingsLoadError v-else-if="security.isError.value" @retry="security.refetch()" />

    <template v-else>
      <SettingsCard :title="t('webui.settings.security.sign_in')">
        <SettingsLinkRow
          v-if="twoFactor"
          :label="t('webui.settings.shared.two_factor')"
          :hint="
            twoFactor.enabled
              ? t('webui.settings.security.two_factor_on_hint')
              : t('webui.settings.security.two_factor_off_hint')
          "
          :value="twoFactor.enabled ? t('webui.common.on') : t('webui.common.off')"
          :to="settingsRoute('Two-factor authentication')"
          class="px-4 hover:bg-tile"
        />
        <SettingsLinkRow
          :label="t('webui.common.password')"
          :hint="t('webui.settings.security.change_password_hint')"
          :to="settingsRoute('Password')"
          class="px-4 hover:bg-tile"
        />
      </SettingsCard>

      <SettingsCard :title="t('webui.settings.security.activity')">
        <SettingsLinkRow
          :label="t('webui.settings.shared.where_signed_in')"
          :hint="t('webui.settings.security.sessions_hint')"
          :to="sessionsRoute"
          class="px-4 hover:bg-tile"
        />
        <SettingsLinkRow
          :label="t('webui.settings.shared.account_activity')"
          :hint="t('webui.settings.security.account_activity_hint')"
          :to="settingsRoute('Account activity')"
          class="px-4 hover:bg-tile"
        />
      </SettingsCard>

      <SettingsCard v-if="settings?.can_delete || settings?.can_deactivate" :title="t('webui.common.danger_zone')">
        <SettingsLinkRow
          v-if="settings.can_deactivate"
          :label="t('webui.settings.security.deactivate')"
          :hint="t('webui.settings.security.deactivate_hint')"
          tone="danger"
          class="px-4 hover:bg-tile"
          @click="openRemoval('deactivate')"
        />
        <SettingsLinkRow
          v-if="settings.can_delete"
          :label="t('webui.settings.security.delete')"
          :hint="t('webui.settings.security.delete_hint')"
          tone="danger"
          class="px-4 hover:bg-tile"
          @click="openRemoval('delete')"
        />
      </SettingsCard>
    </template>
  </SettingsPage>

  <ConfirmModal
    v-if="removal === 'deactivate'"
    :title="t('webui.settings.security.deactivate')"
    :body="t('webui.settings.security.deactivate_body')"
    :confirm-label="t('webui.settings.security.deactivate_confirm')"
    :pending-label="t('webui.settings.security.deactivating')"
    tone="danger"
    require-password
    :pending="remove.isPending.value"
    :error="removeError"
    @confirm="confirmRemoval"
    @close="removal = null"
  />

  <ConfirmModal
    v-if="removal === 'delete'"
    :title="t('webui.settings.security.delete')"
    :body="t('webui.settings.security.delete_body')"
    confirm-label="Delete account"
    :pending-label="t('webui.common.deleting')"
    tone="danger"
    require-password
    :acknowledge="t('webui.settings.security.delete_acknowledge')"
    :pending="remove.isPending.value"
    :error="removeError"
    @confirm="confirmRemoval"
    @close="removal = null"
  />
</template>
