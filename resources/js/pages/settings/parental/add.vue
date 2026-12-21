<script setup lang="ts">
import { useMutation, useQueryClient } from '@tanstack/vue-query'
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import { keys } from '@/api/keys'
import { inviteChild } from '@/api/settings'
import FormField from '@/components/FormField.vue'
import ChildPermissionsEditor from '@/components/Settings/ChildPermissionsEditor.vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import SettingsLoadError from '@/components/Settings/SettingsLoadError.vue'
import SettingsNotice from '@/components/Settings/SettingsNotice.vue'
import SettingsPage from '@/components/Settings/SettingsPage.vue'
import SettingsSkeleton from '@/components/Settings/SettingsSkeleton.vue'
import { useParentalControls } from '@/composables/useParentalControls'
import { getErrorMessage, getValidationErrors } from '@/lib/http'
import type { ChildPermissions } from '@/types/settings'
import { inputClass, primaryBlockButton } from '@/utils/form'

const { t } = useI18n()

const router = useRouter()
const queryClient = useQueryClient()
const { query, unavailable } = useParentalControls()

const email = ref('')
const permissions = ref<ChildPermissions | null>(null)
const confirming = ref(false)

watch(
  () => query.data.value?.defaults,
  (defaults) => {
    if (defaults && !permissions.value) {
      permissions.value = { ...defaults }
    }
  },
  { immediate: true },
)

const invite = useMutation({
  mutationFn: inviteChild,
  onSuccess: (child) => {
    queryClient.invalidateQueries({ queryKey: keys.settings('parental-controls') })
    confirming.value = false
    router.push({ name: 'settingsParentalManage', params: { id: child.id } })
  },
  onError: (error) => {
    if (getValidationErrors(error).email) {
      confirming.value = false
    }
  },
})

const emailError = computed(() => getValidationErrors(invite.error.value).email?.[0] ?? '')
const modalError = computed(() => {
  if (!invite.isError.value || emailError.value) {
    return ''
  }
  return getValidationErrors(invite.error.value).password?.[0] ?? getErrorMessage(invite.error.value)
})
const validEmail = computed(() => /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email.value.trim()))

function review() {
  if (!validEmail.value || !permissions.value) {
    return
  }
  invite.reset()
  confirming.value = true
}

function send({ password }: { password: string }) {
  if (permissions.value) {
    invite.mutate({ email: email.value.trim(), permissions: permissions.value, password })
  }
}
</script>

<template>
  <SettingsPage
    page="Parental controls"
    :title="t('webui.settings.parental_add.title')"
    :description="t('webui.settings.parental_add.description')"
    :back="{ to: { name: 'settingsParental' }, label: t('webui.settings.shared.parental_controls') }"
  >
    <SettingsSkeleton v-if="query.isPending.value" :rows="3" />

    <SettingsNotice v-else-if="unavailable">
      <p>{{ t('webui.settings.shared.parental_unavailable') }}</p>
    </SettingsNotice>

    <SettingsLoadError v-else-if="query.isError.value" @retry="query.refetch()" />

    <SettingsNotice v-else-if="query.data.value && !query.data.value.can_add">
      <p>
        {{ t('webui.settings.parental_add.limit_reached', { limit: query.data.value.limit }, query.data.value.limit) }}
      </p>
    </SettingsNotice>

    <form v-else-if="permissions" class="flex flex-col gap-6" novalidate @submit.prevent="review">
      <FormField :label="t('webui.settings.parental_add.child_email')" for="child-email" :error="emailError">
        <input
          id="child-email"
          v-model="email"
          type="email"
          autocomplete="off"
          placeholder="name@example.com"
          :class="inputClass"
        />
      </FormField>

      <ChildPermissionsEditor v-model="permissions" />

      <button type="submit" :class="primaryBlockButton" :disabled="!validEmail">
        {{ t('webui.settings.parental_add.send_invite') }}
      </button>
    </form>
  </SettingsPage>

  <ConfirmModal
    v-if="confirming"
    :title="t('webui.settings.parental_add.send_invite')"
    :body="t('webui.settings.parental_add.confirm_body', { email: email.trim() })"
    confirm-label="Send invite"
    :pending-label="t('webui.common.sending')"
    require-password
    :pending="invite.isPending.value"
    :error="modalError"
    @confirm="send"
    @close="confirming = false"
  />
</template>
