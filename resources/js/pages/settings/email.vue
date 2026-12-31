<script setup lang="ts">
import { useMutation, useQuery, useQueryClient } from '@tanstack/vue-query'
import { computed, reactive, ref, watch } from 'vue'
import { keys } from '@/api/keys'
import { fetchEmailSettings, resendVerification, updateEmail } from '@/api/settings'
import AppIcon from '@/components/AppIcon.vue'
import FormField from '@/components/FormField.vue'
import SettingsLoadError from '@/components/Settings/SettingsLoadError.vue'
import SettingsNotice from '@/components/Settings/SettingsNotice.vue'
import SettingsPage from '@/components/Settings/SettingsPage.vue'
import SettingsSkeleton from '@/components/Settings/SettingsSkeleton.vue'
import { useLayout } from '@/composables/useLayout'
import { getErrorMessage, getValidationErrors } from '@/lib/http'
import type { EmailSettings } from '@/types/settings'
import { inputClass, textButton } from '@/utils/form'

const { active } = useLayout()
const queryClient = useQueryClient()

const query = useQuery({
  queryKey: keys.settings('email'),
  queryFn: fetchEmailSettings,
})

const form = reactive({
  email: '',
  password: '',
})
const saved = ref(false)
const resent = ref(false)

function store(data: EmailSettings) {
  queryClient.setQueryData(keys.settings('email'), data)
}

const update = useMutation({
  mutationFn: updateEmail,
  onSuccess: (data) => {
    store(data)
    form.email = ''
    form.password = ''
    saved.value = true
  },
})

const resend = useMutation({
  mutationFn: resendVerification,
  onSuccess: (data) => {
    store(data)
    resent.value = true
  },
})

const isDock = computed(() => active.value === 'dock')
const settings = computed(() => query.data.value)
const errors = computed(() => getValidationErrors(update.error.value))
const failure = computed(() =>
  update.isError.value && Object.keys(errors.value).length === 0 ? getErrorMessage(update.error.value) : '',
)
const changed = computed(
  () => form.email.trim().length > 0 && form.email.trim().toLowerCase() !== (settings.value?.email ?? '').toLowerCase(),
)
const canSave = computed(() => changed.value && form.password.length > 0 && !update.isPending.value)

function save() {
  saved.value = false
  update.mutate({ email: form.email.trim(), password: form.password })
}

watch(form, () => {
  saved.value = false
})
</script>

<template>
  <SettingsPage page="Email" title="Email">
    <SettingsSkeleton v-if="query.isPending.value" :rows="2" />
    <SettingsLoadError v-else-if="query.isError.value" @retry="query.refetch()" />

    <template v-else-if="settings">
      <div class="flex items-center gap-3 border-y border-line py-3">
        <AppIcon name="mail-outline" :size="22" class="shrink-0" />
        <div class="flex min-w-0 flex-1 flex-col gap-0.5">
          <span class="truncate text-[15px] font-semibold">{{ settings.email }}</span>
          <span class="flex items-center gap-1 text-caption" :class="settings.verified ? 'text-mute' : 'text-like'">
            <AppIcon v-if="settings.verified" name="checkmark-circle" :size="14" />
            {{ settings.verified ? 'Verified' : 'Not verified' }}
          </span>
        </div>
      </div>

      <SettingsNotice v-if="!settings.verified">
        <p>
          This address is not verified yet.
          <template v-if="settings.verification_required">
            Open the link in the verification email to keep using your account.
          </template>
        </p>
        <div class="flex flex-wrap items-center gap-3">
          <button
            type="button"
            :class="textButton"
            :disabled="resend.isPending.value || resent"
            @click="resend.mutate()"
          >
            {{ resend.isPending.value ? 'Sending' : resent ? 'Check your inbox' : 'Send verification email' }}
          </button>
          <span v-if="resend.isError.value" class="text-caption text-like" role="alert">
            {{ getErrorMessage(resend.error.value) }}
          </span>
        </div>
      </SettingsNotice>

      <form aria-label="Change email" class="flex flex-col gap-5" @submit.prevent="save">
        <h3 class="-mb-2 text-small font-semibold text-mute">Change email</h3>

        <FormField label="New email" for="settings-email" :error="errors.email?.[0]">
          <input
            id="settings-email"
            v-model="form.email"
            type="email"
            inputmode="email"
            autocomplete="email"
            placeholder="you@example.org"
            :class="inputClass"
          />
        </FormField>

        <FormField label="Current password" for="settings-email-password" :error="errors.password?.[0]">
          <input
            id="settings-email-password"
            v-model="form.password"
            type="password"
            autocomplete="current-password"
            :class="inputClass"
          />
        </FormField>

        <p v-if="settings.verification_required" class="-mt-2 text-caption text-mute">
          You will need to verify the new address before it takes effect everywhere.
        </p>

        <p v-if="failure" class="text-small text-like" role="alert">{{ failure }}</p>

        <div class="flex items-center gap-3" :class="isDock ? 'flex-col' : 'justify-end'">
          <span v-if="saved" class="text-small text-mute" role="status">Email updated.</span>
          <button
            type="submit"
            class="inline-flex items-center justify-center rounded-full bg-primary font-semibold text-on-primary disabled:opacity-40"
            :class="isDock ? 'h-[52px] w-full text-[16px]' : 'h-touch px-7 text-[15px]'"
            :disabled="!canSave"
          >
            {{ update.isPending.value ? 'Saving' : 'Save' }}
          </button>
        </div>
      </form>
    </template>
  </SettingsPage>
</template>
