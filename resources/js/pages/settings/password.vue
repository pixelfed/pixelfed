<script setup lang="ts">
import { useMutation } from '@tanstack/vue-query'
import { computed, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { updatePassword } from '@/api/settings'
import FormField from '@/components/FormField.vue'
import SettingsPage from '@/components/Settings/SettingsPage.vue'
import SwitchRow from '@/components/SwitchRow.vue'
import { useLayout } from '@/composables/useLayout'
import { getErrorMessage, getValidationErrors } from '@/lib/http'
import { inputClass } from '@/utils/form'

const { t } = useI18n()

const MIN_LENGTH = 8

const { active } = useLayout()

const form = reactive({
  current_password: '',
  password: '',
  password_confirmation: '',
  revoke_other_sessions: false,
})
const saved = ref('')

const update = useMutation({
  mutationFn: updatePassword,
  onSuccess: (result) => {
    form.current_password = ''
    form.password = ''
    form.password_confirmation = ''
    saved.value =
      result.revoked_sessions > 0
        ? t('webui.settings.password.updated_signed_out', { count: result.revoked_sessions }, result.revoked_sessions)
        : t('webui.settings.password.updated')
  },
})

const isDock = computed(() => active.value === 'dock')
const errors = computed(() => getValidationErrors(update.error.value))
const failure = computed(() =>
  update.isError.value && Object.keys(errors.value).length === 0 ? getErrorMessage(update.error.value) : '',
)
const mismatch = computed(() => form.password_confirmation.length > 0 && form.password !== form.password_confirmation)
const canSave = computed(
  () =>
    form.current_password.length > 0 &&
    form.password.length >= MIN_LENGTH &&
    form.password === form.password_confirmation &&
    !update.isPending.value,
)

function save() {
  saved.value = ''
  update.mutate({ ...form })
}

watch(
  () => [form.current_password, form.password, form.password_confirmation],
  () => {
    if (form.current_password || form.password || form.password_confirmation) {
      saved.value = ''
    }
  },
)
</script>

<template>
  <SettingsPage page="Password" :title="t('webui.common.password')">
    <form :aria-label="t('webui.settings.password.change_password')" class="flex flex-col gap-5" @submit.prevent="save">
      <FormField
        :label="t('webui.settings.shared.current_password')"
        for="settings-current-password"
        :error="errors.current_password?.[0]"
      >
        <input
          id="settings-current-password"
          v-model="form.current_password"
          type="password"
          autocomplete="current-password"
          :class="inputClass"
        />
      </FormField>

      <FormField
        :label="t('webui.settings.password.new_password')"
        for="settings-new-password"
        :error="errors.password?.[0]"
      >
        <input
          id="settings-new-password"
          v-model="form.password"
          type="password"
          autocomplete="new-password"
          :minlength="MIN_LENGTH"
          aria-describedby="settings-new-password-hint"
          :class="inputClass"
        />
        <span id="settings-new-password-hint" class="text-caption text-mute">
          {{ t('webui.settings.password.min_length', { count: MIN_LENGTH }) }}
        </span>
      </FormField>

      <FormField
        :label="t('webui.settings.password.confirm_password')"
        for="settings-confirm-password"
        :error="mismatch ? t('webui.settings.password.mismatch') : ''"
      >
        <input
          id="settings-confirm-password"
          v-model="form.password_confirmation"
          type="password"
          autocomplete="new-password"
          :class="inputClass"
        />
      </FormField>

      <div class="flex flex-col border-y border-line py-1.5">
        <SwitchRow
          v-model="form.revoke_other_sessions"
          :label="t('webui.settings.password.sign_out_everywhere')"
          :hint="t('webui.settings.password.sign_out_everywhere_hint')"
        />
      </div>

      <p v-if="failure" class="text-small text-like" role="alert">{{ failure }}</p>

      <div class="flex items-center gap-3" :class="isDock ? 'flex-col' : 'justify-between'">
        <a href="/password/reset" class="text-small font-semibold text-accent">
          {{ t('webui.settings.password.forgot') }}
        </a>
        <div class="flex items-center gap-3" :class="isDock ? 'w-full flex-col' : ''">
          <span v-if="saved" class="text-small text-mute" role="status">{{ saved }}</span>
          <button
            type="submit"
            class="inline-flex items-center justify-center rounded-full bg-ink font-semibold text-bg disabled:opacity-40"
            :class="isDock ? 'h-[52px] w-full text-[16px]' : 'h-touch px-7 text-[15px]'"
            :disabled="!canSave"
          >
            {{ update.isPending.value ? t('webui.common.saving') : t('webui.settings.password.update') }}
          </button>
        </div>
      </div>
    </form>
  </SettingsPage>
</template>
