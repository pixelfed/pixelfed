<script setup lang="ts">
import { useMutation, useQueryClient } from '@tanstack/vue-query'
import { computed, ref, watch } from 'vue'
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
    title="Add a child"
    description="Choose what your child can do, then send an invite to their email. You can change these at any time."
    :back="{ to: { name: 'settingsParental' }, label: 'Parental controls' }"
  >
    <SettingsSkeleton v-if="query.isPending.value" :rows="3" />

    <SettingsNotice v-else-if="unavailable">
      <p>Parental controls aren't available for your account on this server.</p>
    </SettingsNotice>

    <SettingsLoadError v-else-if="query.isError.value" @retry="query.refetch()" />

    <SettingsNotice v-else-if="query.data.value && !query.data.value.can_add">
      <p>
        You've reached the limit of {{ query.data.value.limit }} child
        {{ query.data.value.limit === 1 ? 'account' : 'accounts' }}.
      </p>
    </SettingsNotice>

    <form v-else-if="permissions" class="flex flex-col gap-6" novalidate @submit.prevent="review">
      <FormField label="Your child's email" for="child-email" :error="emailError">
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

      <button type="submit" :class="primaryBlockButton" :disabled="!validEmail">Send invite</button>
    </form>
  </SettingsPage>

  <ConfirmModal
    v-if="confirming"
    title="Send invite"
    :body="`We'll email an invite to ${email.trim()}. The account they create will follow the permissions you chose.`"
    confirm-label="Send invite"
    pending-label="Sending"
    require-password
    :pending="invite.isPending.value"
    :error="modalError"
    @confirm="send"
    @close="confirming = false"
  />
</template>
