<script setup lang="ts">
import { useMutation, useQuery, useQueryClient } from '@tanstack/vue-query'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { keys } from '@/api/keys'
import {
  confirmTwoFactor,
  disableTwoFactor,
  fetchRecoveryCodes,
  fetchSecuritySettings,
  startTwoFactorSetup,
} from '@/api/settings'
import AppIcon from '@/components/AppIcon.vue'
import FormField from '@/components/FormField.vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import SettingsLinkRow from '@/components/Settings/SettingsLinkRow.vue'
import SettingsLoadError from '@/components/Settings/SettingsLoadError.vue'
import SettingsNotice from '@/components/Settings/SettingsNotice.vue'
import SettingsPage from '@/components/Settings/SettingsPage.vue'
import SettingsSection from '@/components/Settings/SettingsSection.vue'
import SettingsSkeleton from '@/components/Settings/SettingsSkeleton.vue'
import { useLayout } from '@/composables/useLayout'
import { getErrorMessage, getValidationErrors } from '@/lib/http'
import type { SecuritySettings, TwoFactorSetup, TwoFactorState } from '@/types/settings'
import { copyText, saveText } from '@/utils/download'
import { formatDate } from '@/utils/format'
import { inputClass, primaryBlockButton, primaryButton, secondaryButton, textButton } from '@/utils/form'

const { t } = useI18n()

type Modal = 'start' | 'view-codes' | 'new-codes' | 'disable' | null

const APPS = ['1Password', 'Bitwarden', 'Google Authenticator', 'Microsoft Authenticator', 'Proton Pass']

const { active } = useLayout()
const queryClient = useQueryClient()

const security = useQuery({
  queryKey: keys.settings('security'),
  queryFn: fetchSecuritySettings,
})

const modal = ref<Modal>(null)
const setup = ref<TwoFactorSetup | null>(null)
const codes = ref<string[] | null>(null)
const code = ref('')
const disableCode = ref('')
const copied = ref<'secret' | 'codes' | null>(null)

function storeTwoFactor(state: TwoFactorState) {
  queryClient.setQueryData<SecuritySettings>(keys.settings('security'), (current) =>
    current ? { ...current, two_factor: state } : current,
  )
}

const start = useMutation({
  mutationFn: startTwoFactorSetup,
  onSuccess: (data) => {
    setup.value = data
    code.value = ''
    modal.value = null
  },
})

const confirm = useMutation({
  mutationFn: confirmTwoFactor,
  onSuccess: (data) => {
    codes.value = data.backup_codes
    setup.value = null
    storeTwoFactor(data.two_factor)
    queryClient.invalidateQueries({ queryKey: keys.settingsList('security', 'activity') })
  },
})

const recovery = useMutation({
  mutationFn: fetchRecoveryCodes,
  onSuccess: (data) => {
    codes.value = data.backup_codes
    storeTwoFactor(data.two_factor)
    modal.value = null
  },
})

const disable = useMutation({
  mutationFn: disableTwoFactor,
  onSuccess: (data) => {
    queryClient.setQueryData(keys.settings('security'), data)
    queryClient.invalidateQueries({ queryKey: keys.settingsList('security', 'activity') })
    codes.value = null
    modal.value = null
  },
})

const isDock = computed(() => active.value === 'dock')
const state = computed(() => security.data.value?.two_factor)
const confirmError = computed(() => {
  const errors = getValidationErrors(confirm.error.value)
  return errors.code?.[0] ?? (confirm.isError.value ? getErrorMessage(confirm.error.value) : '')
})

function fieldError(error: unknown, field: string): string {
  const errors = getValidationErrors(error)
  return errors[field]?.[0] ?? (error ? getErrorMessage(error) : '')
}

function open(next: Modal) {
  start.reset()
  recovery.reset()
  disable.reset()
  disableCode.value = ''
  modal.value = next
}

function onPassword({ password }: { password: string }) {
  if (modal.value === 'start') {
    start.mutate(password)
  } else if (modal.value === 'view-codes' || modal.value === 'new-codes') {
    recovery.mutate({ password, regenerate: modal.value === 'new-codes' })
  }
}

function submitCode() {
  const value = code.value.replace(/\s+/g, '')
  if (value.length === 6) {
    confirm.mutate(value)
  }
}

async function copy(kind: 'secret' | 'codes', text: string) {
  if (await copyText(text)) {
    copied.value = kind
    setTimeout(() => {
      if (copied.value === kind) {
        copied.value = null
      }
    }, 2000)
  }
}

function downloadCodes() {
  if (codes.value) {
    saveText(`${codes.value.join('\n')}\n`, 'pixelfed-recovery-codes.txt')
  }
}

function cancelSetup() {
  setup.value = null
  confirm.reset()
}
</script>

<template>
  <SettingsPage page="Two-factor authentication" :title="t('webui.settings.shared.two_factor')">
    <SettingsSkeleton v-if="security.isPending.value" :rows="2" />
    <SettingsLoadError v-else-if="security.isError.value" @retry="security.refetch()" />

    <section
      v-else-if="codes"
      :aria-label="t('webui.settings.security_two_factor.recovery_codes')"
      class="flex flex-col gap-5"
    >
      <div class="flex flex-col gap-1">
        <h3 class="font-display text-title-sm">{{ t('webui.settings.security_two_factor.save_codes') }}</h3>
        <p class="text-pretty text-mute">
          {{ t('webui.settings.security_two_factor.save_codes_body') }}
        </p>
      </div>
      <ol class="grid grid-cols-1 gap-2 rounded-2xl bg-tile p-4 font-mono text-[15px] sm:grid-cols-2">
        <li v-for="entry in codes" :key="entry" class="break-all select-all">{{ entry }}</li>
      </ol>
      <div class="flex flex-wrap items-center gap-3" :class="isDock ? 'flex-col items-stretch' : ''">
        <button type="button" :class="secondaryButton" @click="copy('codes', codes.join('\n'))">
          <AppIcon name="copy-outline" :size="18" class="mr-2" />
          {{ copied === 'codes' ? t('webui.common.copied') : t('webui.common.copy') }}
        </button>
        <button type="button" :class="secondaryButton" @click="downloadCodes">
          <AppIcon name="download-outline" :size="18" class="mr-2" />
          {{ t('webui.settings.shared.download') }}
        </button>
        <button type="button" :class="[primaryButton, isDock ? '' : 'ml-auto']" @click="codes = null">
          {{ t('webui.common.done') }}
        </button>
      </div>
    </section>

    <template v-else-if="state?.enabled">
      <SettingsNotice icon="shield-checkmark-outline">
        <p>
          <span class="font-semibold">{{ t('webui.settings.security_two_factor.is_on') }}</span>
          <template v-if="state.setup_at">
            {{ t('webui.settings.security_two_factor.set_up_date', { date: formatDate(state.setup_at) }) }}
          </template>
          {{ t('webui.settings.security_two_factor.asked_for_code') }}
        </p>
      </SettingsNotice>

      <SettingsSection
        :title="t('webui.settings.security_two_factor.recovery_codes')"
        :footer="
          t(
            'webui.settings.security_two_factor.codes_remaining',
            { count: state.recovery_codes_remaining },
            state.recovery_codes_remaining,
          )
        "
      >
        <SettingsLinkRow
          icon="key-outline"
          :label="t('webui.settings.security_two_factor.view_codes')"
          @click="open('view-codes')"
        />
        <SettingsLinkRow
          :label="t('webui.settings.security_two_factor.get_new_codes')"
          :hint="t('webui.settings.security_two_factor.get_new_codes_hint')"
          @click="open('new-codes')"
        />
      </SettingsSection>

      <SettingsSection>
        <SettingsLinkRow
          :label="t('webui.settings.security_two_factor.turn_off')"
          tone="danger"
          @click="open('disable')"
        />
      </SettingsSection>
    </template>

    <form
      v-else-if="setup"
      :aria-label="t('webui.settings.security_two_factor.scan_confirm')"
      class="flex flex-col gap-5"
      @submit.prevent="submitCode"
    >
      <div class="flex flex-col gap-1">
        <h3 class="font-display text-title-sm">{{ t('webui.settings.security_two_factor.scan_qr') }}</h3>
        <p class="text-pretty text-mute">
          {{ t('webui.settings.security_two_factor.scan_qr_body') }}
        </p>
      </div>

      <div class="flex flex-col items-center gap-4 rounded-2xl bg-tile p-5">
        <img
          :src="setup.qr_code"
          :alt="t('webui.settings.security_two_factor.qr_alt')"
          class="size-56 rounded-xl bg-white p-2"
        />
        <div class="flex w-full flex-col items-center gap-1 text-center">
          <span class="text-caption text-mute">{{ t('webui.settings.security_two_factor.cant_scan') }}</span>
          <code class="font-mono text-[15px] font-semibold break-all select-all">{{ setup.secret }}</code>
          <button type="button" :class="textButton" @click="copy('secret', setup.secret)">
            {{ copied === 'secret' ? t('webui.common.copied') : t('webui.settings.security_two_factor.copy_key') }}
          </button>
        </div>
      </div>

      <FormField
        :label="t('webui.settings.security_two_factor.code_from_app')"
        for="two-factor-code"
        :error="confirmError"
      >
        <input
          id="two-factor-code"
          v-model="code"
          type="text"
          inputmode="numeric"
          autocomplete="one-time-code"
          maxlength="7"
          placeholder="123456"
          :class="[inputClass, 'font-mono tracking-[0.3em]']"
        />
      </FormField>

      <div class="flex items-center gap-3" :class="isDock ? 'flex-col-reverse items-stretch' : 'justify-end'">
        <button type="button" :class="secondaryButton" @click="cancelSetup">{{ t('webui.common.cancel') }}</button>
        <button
          type="submit"
          :class="primaryButton"
          :disabled="code.replace(/\s+/g, '').length !== 6 || confirm.isPending.value"
        >
          {{ confirm.isPending.value ? t('webui.common.checking') : t('webui.settings.security_two_factor.turn_on') }}
        </button>
      </div>
    </form>

    <section v-else :aria-label="t('webui.settings.security_two_factor.set_up')" class="flex flex-col gap-5">
      <p class="text-pretty">
        {{ t('webui.settings.security_two_factor.intro') }}
      </p>
      <div class="flex flex-col gap-2">
        <h3 class="text-small font-semibold text-mute">{{ t('webui.settings.security_two_factor.works_with') }}</h3>
        <ul class="flex flex-wrap gap-2">
          <li v-for="app in APPS" :key="app" class="rounded-full bg-tile px-3.5 py-1.5 text-small font-medium">
            {{ app }}
          </li>
        </ul>
      </div>
      <button type="button" :class="isDock ? primaryBlockButton : [primaryButton, 'self-start']" @click="open('start')">
        {{ t('webui.settings.security_two_factor.get_started') }}
      </button>
    </section>
  </SettingsPage>

  <ConfirmModal
    v-if="modal === 'start' || modal === 'view-codes' || modal === 'new-codes'"
    :title="
      modal === 'start'
        ? t('webui.settings.security_two_factor.confirm_password')
        : modal === 'new-codes'
          ? 'Get new recovery codes'
          : 'View recovery codes'
    "
    :body="
      modal === 'new-codes'
        ? t('webui.settings.security_two_factor.new_codes_body')
        : t('webui.settings.security_two_factor.password_body')
    "
    :confirm-label="
      modal === 'new-codes' ? t('webui.settings.security_two_factor.get_new_codes_confirm') : t('webui.common.continue')
    "
    :pending-label="t('webui.common.checking')"
    require-password
    :pending="start.isPending.value || recovery.isPending.value"
    :error="fieldError(start.error.value ?? recovery.error.value, 'password')"
    @confirm="onPassword"
    @close="modal = null"
  />

  <ConfirmModal
    v-if="modal === 'disable'"
    :title="t('webui.settings.security_two_factor.turn_off_title')"
    :body="t('webui.settings.security_two_factor.turn_off_body')"
    :confirm-label="t('webui.common.turn_off')"
    :pending-label="t('webui.common.turning_off')"
    tone="danger"
    :disabled="disableCode.trim().length < 6"
    :pending="disable.isPending.value"
    :error="fieldError(disable.error.value, 'code')"
    @confirm="disable.mutate(disableCode.trim())"
    @close="modal = null"
  >
    <FormField :label="t('webui.settings.security_two_factor.code')" for="disable-two-factor-code">
      <input
        id="disable-two-factor-code"
        v-model="disableCode"
        type="text"
        autocomplete="one-time-code"
        autocapitalize="off"
        spellcheck="false"
        :class="[inputClass, 'font-mono']"
      />
    </FormField>
  </ConfirmModal>
</template>
