<script setup lang="ts">
import { RouterLink } from 'vue-router'
import AdminSwitchRow from '@/components/admin/AdminSwitchRow.vue'
import FormField from '@/components/FormField.vue'
import { useAdminSession } from '@/composables/useAdmin'
import { inRange, numberProxy, useSettingsForm } from '@/composables/useSettingsForm'
import type { CaptchaDriver, CaptchaPlace, RegistrationModeSetting } from '@/types/admin'
import { inputClass, numberClass, selectClass, textButton } from '@/utils/form'

const MODES: { key: RegistrationModeSetting; label: string; hint: string }[] = [
  { key: 'open', label: 'Open', hint: 'Anyone can create an account.' },
  { key: 'approval', label: 'With approval', hint: 'New accounts wait in Onboarding until staff approve them.' },
  { key: 'closed', label: 'Closed', hint: 'Nobody can sign up. Invites still work.' },
]

const CAPTCHA_NAMES: Record<CaptchaDriver, string> = { hcaptcha: 'hCaptcha', turnstile: 'Turnstile', cap: 'Cap' }

const CAPTCHA_PLACES: Record<CaptchaPlace, string> = {
  login: 'Sign in',
  register: 'Sign up',
  curated_register: 'Signup applications',
  forgot_password: 'Forgot password',
  password_reset: 'Password reset',
  forgot_email: 'Forgot email',
}

const { can } = useAdminSession()
const { form, options } = useSettingsForm()

const signupMinutes = numberProxy(
  () => Math.round(form.value.registration.app_signup_decay / 60),
  (value) => (form.value.registration.app_signup_decay = Math.round(value) * 60),
)

const confirmMinutes = numberProxy(
  () => Math.round(form.value.registration.app_confirm_decay / 60),
  (value) => (form.value.registration.app_confirm_decay = Math.round(value) * 60),
)

function togglePlace(place: CaptchaPlace) {
  const captcha = form.value.registration.captcha
  captcha.places = captcha.places.includes(place)
    ? captcha.places.filter((item) => item !== place)
    : [...captcha.places, place]
}
</script>

<template>
  <section aria-labelledby="settings-title" class="flex flex-col gap-4 rounded-[28px] bg-tile p-[22px] sm:p-[26px]">
    <RouterLink v-if="can('signups')" :to="{ name: 'adminSignups' }" :class="textButton" class="self-start">
      Signup protection rules
    </RouterLink>
    <div class="flex flex-col gap-2">
      <span id="st-mode" class="text-small font-semibold text-mute">Who can join</span>
      <div
        role="radiogroup"
        aria-labelledby="st-mode"
        class="flex flex-wrap gap-1 self-start rounded-full bg-surface p-1"
      >
        <button
          v-for="mode in MODES"
          :key="mode.key"
          type="button"
          role="radio"
          :aria-checked="form.registration.mode === mode.key"
          class="h-10 rounded-full px-4 text-small font-semibold"
          :class="form.registration.mode === mode.key ? 'bg-primary text-on-primary' : 'text-ink-soft hover:bg-tile'"
          @click="form.registration.mode = mode.key"
        >
          {{ mode.label }}
        </button>
      </div>
      <span class="text-small text-mute">{{ MODES.find((m) => m.key === form?.registration.mode)?.hint }}</span>
    </div>
    <div class="flex flex-col">
      <AdminSwitchRow
        v-model="form.registration.email_verification"
        label="Require email verification"
        hint="People confirm their email before they can post"
      />
      <div class="flex items-center gap-3.5 border-t border-line py-3">
        <label for="st-age" class="flex min-w-0 flex-1 flex-col">
          <span class="font-semibold">Minimum age</span>
          <span class="text-small text-mute">
            People confirm they are at least this old when they sign up, here and in the apps
          </span>
        </label>
        <input
          id="st-age"
          v-model.number="form.registration.min_age"
          type="number"
          min="13"
          max="99"
          inputmode="numeric"
          class="h-11 w-[84px] rounded-xl border border-edge bg-surface px-3 text-right text-[15px] tabular-nums"
          :aria-invalid="!inRange(form.registration.min_age, 13, 99)"
        />
      </div>
      <AdminSwitchRow
        v-model="form.registration.app_signup"
        label="Sign up in the mobile apps"
        hint="Lets people create an account from the Pixelfed apps when signups are open"
      />
      <div v-if="form.registration.app_signup" class="grid grid-cols-2 gap-3 pb-3 sm:grid-cols-4">
        <label class="flex flex-col gap-1.5 text-small font-semibold">
          Sign up tries
          <input v-model.number="form.registration.app_signup_attempts" type="number" min="1" :class="numberClass" />
        </label>
        <label class="flex flex-col gap-1.5 text-small font-semibold">
          Per minutes
          <input v-model.number="signupMinutes" type="number" min="1" :class="numberClass" />
        </label>
        <label class="flex flex-col gap-1.5 text-small font-semibold">
          Confirm tries
          <input v-model.number="form.registration.app_confirm_attempts" type="number" min="1" :class="numberClass" />
        </label>
        <label class="flex flex-col gap-1.5 text-small font-semibold">
          Per minutes
          <input v-model.number="confirmMinutes" type="number" min="1" :class="numberClass" />
        </label>
      </div>
    </div>
    <div class="flex flex-col gap-3 rounded-[20px] bg-surface p-4">
      <AdminSwitchRow
        v-model="form.registration.captcha.enabled"
        label="Captcha"
        hint="Ask for a captcha on the pages you pick below"
      />
      <div class="grid gap-3 sm:grid-cols-2">
        <FormField label="Provider" for="st-captcha-driver">
          <select id="st-captcha-driver" v-model="form.registration.captcha.driver" :class="selectClass">
            <option v-for="driver in options.captcha_drivers" :key="driver" :value="driver">
              {{ CAPTCHA_NAMES[driver] }}
            </option>
          </select>
        </FormField>
        <template v-if="form.registration.captcha.driver === 'hcaptcha'">
          <FormField label="Site key" for="st-hc-site">
            <input id="st-hc-site" v-model="form.registration.captcha.hcaptcha_sitekey" :class="inputClass" />
          </FormField>
          <FormField label="Secret" for="st-hc-secret">
            <input
              id="st-hc-secret"
              v-model="form.registration.captcha.hcaptcha_secret"
              autocomplete="off"
              :class="inputClass"
            />
          </FormField>
        </template>
        <template v-else-if="form.registration.captcha.driver === 'turnstile'">
          <FormField label="Site key" for="st-ts-site">
            <input id="st-ts-site" v-model="form.registration.captcha.turnstile_sitekey" :class="inputClass" />
          </FormField>
          <FormField label="Secret" for="st-ts-secret">
            <input
              id="st-ts-secret"
              v-model="form.registration.captcha.turnstile_secret"
              autocomplete="off"
              :class="inputClass"
            />
          </FormField>
        </template>
        <template v-else>
          <FormField label="Server address" for="st-cap-endpoint">
            <input
              id="st-cap-endpoint"
              v-model="form.registration.captcha.cap_endpoint"
              type="url"
              placeholder="https://cap.example.com"
              :class="inputClass"
            />
          </FormField>
          <FormField label="Site key" for="st-cap-site">
            <input id="st-cap-site" v-model="form.registration.captcha.cap_sitekey" :class="inputClass" />
          </FormField>
          <FormField label="Secret" for="st-cap-secret">
            <input
              id="st-cap-secret"
              v-model="form.registration.captcha.cap_secret"
              autocomplete="off"
              :class="inputClass"
            />
          </FormField>
        </template>
      </div>
      <fieldset class="m-0 flex flex-col gap-2 border-0 p-0">
        <legend class="mb-2 text-small font-semibold text-mute">Ask on</legend>
        <div class="flex flex-wrap gap-x-5 gap-y-2">
          <label v-for="place in options.captcha_places" :key="place" class="flex items-center gap-2 text-[15px]">
            <input
              type="checkbox"
              class="size-[18px] accent-primary"
              :checked="form.registration.captcha.places.includes(place)"
              @change="togglePlace(place)"
            />
            {{ CAPTCHA_PLACES[place] }}
          </label>
        </div>
      </fieldset>
      <p class="m-0 text-small text-mute">
        Secrets show only their first and last characters. Leave them as they are to keep them. After turning captcha on
        for sign in, try it in a private window before you sign out.
      </p>
    </div>
  </section>
</template>
