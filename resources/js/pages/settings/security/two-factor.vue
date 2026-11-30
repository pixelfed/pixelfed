<script setup lang="ts">
import { useMutation, useQuery, useQueryClient } from '@tanstack/vue-query'
import { computed, ref } from 'vue'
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
  <SettingsPage
    page="Security"
    title="Two-factor authentication"
    :back="{ to: { name: 'settingsSecurity' }, label: 'Security' }"
  >
    <SettingsSkeleton v-if="security.isPending.value" :rows="2" />
    <SettingsLoadError v-else-if="security.isError.value" @retry="security.refetch()" />

    <section v-else-if="codes" aria-label="Recovery codes" class="flex flex-col gap-5">
      <div class="flex flex-col gap-1">
        <h3 class="font-display text-title-sm">Save your recovery codes</h3>
        <p class="text-pretty text-mute">
          Each code works once. Use one to sign in if you lose access to your authenticator app. Keep them somewhere
          safe.
        </p>
      </div>
      <ol class="grid grid-cols-1 gap-2 rounded-2xl bg-tile p-4 font-mono text-[15px] sm:grid-cols-2">
        <li v-for="entry in codes" :key="entry" class="break-all select-all">{{ entry }}</li>
      </ol>
      <div class="flex flex-wrap items-center gap-3" :class="isDock ? 'flex-col items-stretch' : ''">
        <button type="button" :class="secondaryButton" @click="copy('codes', codes.join('\n'))">
          <AppIcon name="copy-outline" :size="18" class="mr-2" />
          {{ copied === 'codes' ? 'Copied' : 'Copy' }}
        </button>
        <button type="button" :class="secondaryButton" @click="downloadCodes">
          <AppIcon name="download-outline" :size="18" class="mr-2" />
          Download
        </button>
        <button type="button" :class="[primaryButton, isDock ? '' : 'ml-auto']" @click="codes = null">Done</button>
      </div>
    </section>

    <template v-else-if="state?.enabled">
      <SettingsNotice icon="shield-checkmark-outline">
        <p>
          <span class="font-semibold">Two-factor authentication is on.</span>
          <template v-if="state.setup_at"> Set up {{ formatDate(state.setup_at) }}.</template>
          You'll be asked for a code from your authenticator app when you sign in.
        </p>
      </SettingsNotice>

      <SettingsSection
        title="Recovery codes"
        :footer="`${state.recovery_codes_remaining} unused recovery ${state.recovery_codes_remaining === 1 ? 'code' : 'codes'} left.`"
      >
        <SettingsLinkRow icon="key-outline" label="View recovery codes" @click="open('view-codes')" />
        <SettingsLinkRow
          label="Get new recovery codes"
          hint="Your current codes will stop working."
          @click="open('new-codes')"
        />
      </SettingsSection>

      <SettingsSection>
        <SettingsLinkRow label="Turn off two-factor authentication" tone="danger" @click="open('disable')" />
      </SettingsSection>
    </template>

    <form v-else-if="setup" aria-label="Scan and confirm" class="flex flex-col gap-5" @submit.prevent="submitCode">
      <div class="flex flex-col gap-1">
        <h3 class="font-display text-title-sm">Scan the QR code</h3>
        <p class="text-pretty text-mute">
          Open your authenticator app and scan this code, then enter the 6-digit code it shows.
        </p>
      </div>

      <div class="flex flex-col items-center gap-4 rounded-2xl bg-tile p-5">
        <img :src="setup.qr_code" alt="QR code for your authenticator app" class="size-56 rounded-xl bg-white p-2" />
        <div class="flex w-full flex-col items-center gap-1 text-center">
          <span class="text-caption text-mute">Can't scan it? Enter this key instead.</span>
          <code class="font-mono text-[15px] font-semibold break-all select-all">{{ setup.secret }}</code>
          <button type="button" :class="textButton" @click="copy('secret', setup.secret)">
            {{ copied === 'secret' ? 'Copied' : 'Copy key' }}
          </button>
        </div>
      </div>

      <FormField label="Code from your app" for="two-factor-code" :error="confirmError">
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
        <button type="button" :class="secondaryButton" @click="cancelSetup">Cancel</button>
        <button
          type="submit"
          :class="primaryButton"
          :disabled="code.replace(/\s+/g, '').length !== 6 || confirm.isPending.value"
        >
          {{ confirm.isPending.value ? 'Checking' : 'Turn on' }}
        </button>
      </div>
    </form>

    <section v-else aria-label="Set up two-factor authentication" class="flex flex-col gap-5">
      <p class="text-pretty">
        Protect your account with a second step at sign-in. After your password, you'll enter a code from an
        authenticator app on your phone.
      </p>
      <div class="flex flex-col gap-2">
        <h3 class="text-small font-semibold text-mute">Works with apps like</h3>
        <ul class="flex flex-wrap gap-2">
          <li v-for="app in APPS" :key="app" class="rounded-full bg-tile px-3.5 py-1.5 text-small font-medium">
            {{ app }}
          </li>
        </ul>
      </div>
      <button type="button" :class="isDock ? primaryBlockButton : [primaryButton, 'self-start']" @click="open('start')">
        Get started
      </button>
    </section>
  </SettingsPage>

  <ConfirmModal
    v-if="modal === 'start' || modal === 'view-codes' || modal === 'new-codes'"
    :title="
      modal === 'start'
        ? 'Confirm your password'
        : modal === 'new-codes'
          ? 'Get new recovery codes'
          : 'View recovery codes'
    "
    :body="
      modal === 'new-codes'
        ? 'Enter your password to create new codes. Your current recovery codes will stop working.'
        : 'Enter your password to continue.'
    "
    :confirm-label="modal === 'new-codes' ? 'Get new codes' : 'Continue'"
    pending-label="Checking"
    require-password
    :pending="start.isPending.value || recovery.isPending.value"
    :error="fieldError(start.error.value ?? recovery.error.value, 'password')"
    @confirm="onPassword"
    @close="modal = null"
  />

  <ConfirmModal
    v-if="modal === 'disable'"
    title="Turn off two-factor"
    body="Your account will only be protected by your password. Enter a code from your authenticator app or an unused recovery code."
    confirm-label="Turn off"
    pending-label="Turning off"
    tone="danger"
    :disabled="disableCode.trim().length < 6"
    :pending="disable.isPending.value"
    :error="fieldError(disable.error.value, 'code')"
    @confirm="disable.mutate(disableCode.trim())"
    @close="modal = null"
  >
    <FormField label="Code" for="disable-two-factor-code">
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
