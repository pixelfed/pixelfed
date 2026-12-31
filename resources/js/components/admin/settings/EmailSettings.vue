<script setup lang="ts">
import { ref } from 'vue'
import AdminSwitchRow from '@/components/admin/AdminSwitchRow.vue'
import FormField from '@/components/FormField.vue'
import { useTestEmail } from '@/composables/useAdminServer'
import { useSettingsForm } from '@/composables/useSettingsForm'
import { getErrorMessage } from '@/lib/http'
import { numberClass, secondaryButton } from '@/utils/form'

const { data, form } = useSettingsForm()

const testEmail = useTestEmail()
const emailNotice = ref('')
const emailError = ref('')

function sendTest() {
  emailNotice.value = ''
  emailError.value = ''
  testEmail.mutate(undefined, {
    onSuccess: (result) => (emailNotice.value = `Sent to ${result.sent_to}. Check that inbox.`),
    onError: (error) => (emailError.value = getErrorMessage(error, 'The test email could not be sent.')),
  })
}
</script>

<template>
  <section aria-labelledby="settings-title" class="flex flex-col gap-3 rounded-[28px] bg-tile p-[22px] sm:p-[26px]">
    <dl class="m-0 flex flex-col">
      <div class="flex items-center justify-between gap-3 border-t border-line py-2.5 text-[15px]">
        <dt class="text-mute">Sends with</dt>
        <dd class="m-0 font-semibold">{{ data.email.mailer || 'Not set' }}</dd>
      </div>
      <div
        v-if="data.email.host"
        class="flex items-center justify-between gap-3 border-t border-line py-2.5 text-[15px]"
      >
        <dt class="text-mute">Mail server</dt>
        <dd class="m-0 min-w-0 truncate font-semibold">
          {{ data.email.host }}
          <template v-if="data.email.port">:{{ data.email.port }}</template>
          <template v-if="data.email.encryption">({{ data.email.encryption }})</template>
        </dd>
      </div>
      <div class="flex items-center justify-between gap-3 border-t border-line py-2.5 text-[15px]">
        <dt class="text-mute">From</dt>
        <dd class="m-0 min-w-0 truncate font-semibold">
          {{
            data.email.from_name
              ? `${data.email.from_name} <${data.email.from_address}>`
              : data.email.from_address || 'Not set'
          }}
        </dd>
      </div>
    </dl>
    <p class="m-0 text-small text-mute">Email is set up in your server's .env file.</p>
    <div class="flex flex-wrap items-center gap-3">
      <button type="button" :class="secondaryButton" :disabled="testEmail.isPending.value" @click="sendTest">
        {{ testEmail.isPending.value ? 'Sending' : 'Send a test email' }}
      </button>
      <span v-if="emailNotice" class="text-small text-ink-soft" role="status">{{ emailNotice }}</span>
      <span v-if="emailError" class="text-small text-like" role="alert">{{ emailError }}</span>
    </div>
    <div class="flex flex-col">
      <AdminSwitchRow
        v-model="form.emails.digest"
        label="Weekly digest"
        hint="Lets people turn on a weekly email about their week and photos from people they follow."
      />
      <AdminSwitchRow
        v-model="form.emails.inactive"
        label="Inactive accounts"
        hint="Emails people once when they have been away for six months. They can opt out."
      />
      <div class="border-t border-line pt-4">
        <FormField label="Emails per day" for="st-email-limit">
          <input
            id="st-email-limit"
            v-model.number="form.emails.daily_limit"
            type="number"
            min="0"
            max="1000000"
            inputmode="numeric"
            :class="[numberClass, 'sm:max-w-[200px]']"
          />
          <p class="m-0 text-small text-mute">
            The most digest and inactive account emails to send in a day. Start low on a new mail server. 0 pauses them.
          </p>
        </FormField>
      </div>
    </div>
  </section>
</template>
