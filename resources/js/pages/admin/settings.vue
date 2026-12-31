<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { onBeforeRouteLeave, RouterLink, useRoute, useRouter, type RouteLocationRaw } from 'vue-router'
import FormField from '@/components/FormField.vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import AdminSwitchRow from '@/components/admin/AdminSwitchRow.vue'
import SettingsBanner from '@/components/admin/SettingsBanner.vue'
import SettingsLanding from '@/components/admin/SettingsLanding.vue'
import SettingsRules from '@/components/admin/SettingsRules.vue'
import SettingsTranslation from '@/components/admin/SettingsTranslation.vue'
import { useAdminSession } from '@/composables/useAdmin'
import { useSaveSettings, useSettings, useTestEmail } from '@/composables/useAdminServer'
import { appConfig } from '@/lib/config'
import { getErrorMessage } from '@/lib/http'
import type {
  AdminSettings,
  CaptchaDriver,
  CaptchaPlace,
  RegistrationModeSetting,
  SettingsMedia,
  SettingsSection,
  SettingsUpdate,
} from '@/types/admin'
import { inputClass, primaryButton, secondaryButton, selectClass, textareaClass, textButton } from '@/utils/form'

type Form = Omit<AdminSettings, 'banner' | 'options' | 'email' | 'changed'>

const SECTIONS: { key: SettingsSection; label: string }[] = [
  { key: 'general', label: 'General' },
  { key: 'landing', label: 'Landing page' },
  { key: 'appearance', label: 'Appearance' },
  { key: 'registration', label: 'Registration' },
  { key: 'media', label: 'Posts and media' },
  { key: 'federation', label: 'Federation' },
  { key: 'moderation', label: 'Moderation' },
  { key: 'email', label: 'Email' },
  { key: 'storage', label: 'Storage' },
  { key: 'advanced', label: 'Advanced' },
]

const MODES: { key: RegistrationModeSetting; label: string; hint: string }[] = [
  { key: 'open', label: 'Open', hint: 'Anyone can create an account.' },
  { key: 'approval', label: 'With approval', hint: 'New accounts wait in Onboarding until staff approve them.' },
  { key: 'closed', label: 'Closed', hint: 'Nobody can sign up. Invites still work.' },
]

const CAMERA_MODES: { key: SettingsMedia['camera_details']; label: string; hint: string }[] = [
  { key: 'shown', label: 'Shown', hint: 'Everyone shows camera details unless they hide them.' },
  { key: 'optin', label: 'Opt-in', hint: 'Camera details stay hidden unless someone turns them on.' },
  { key: 'off', label: 'Off', hint: 'Camera details are not read from photos or shown anywhere.' },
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

const FORMATS: Record<string, string> = {
  'image/jpeg': 'JPEG',
  'image/png': 'PNG',
  'image/webp': 'WebP',
  'image/avif': 'AVIF',
  'image/heic': 'HEIC',
  'image/gif': 'GIF',
  'video/mp4': 'MP4',
  'video/mov': 'MOV',
}

const numberClass =
  'h-12 w-full rounded-xl border border-edge bg-surface px-3.5 text-[15px] tabular-nums outline-none focus-visible:border-ink aria-[invalid=true]:border-like'

const route = useRoute()
const router = useRouter()
const { can } = useAdminSession()
const settings = useSettings()
const save = useSaveSettings()
const testEmail = useTestEmail()

const form = ref<Form | null>(null)
const base = ref<Form | null>(null)
const active = ref<SettingsSection>('general')
const saveError = ref('')
const notice = ref('')
const emailNotice = ref('')
const emailError = ref('')
const leaving = ref<RouteLocationRaw | null>(null)
const confirmOauth = ref(false)
const sectionEls = new Map<SettingsSection, HTMLElement>()
let observer: IntersectionObserver | undefined
let noticeTimer: ReturnType<typeof setTimeout> | undefined
let allowLeave = false

const data = computed(() => settings.data.value ?? null)
const options = computed(() => data.value?.options ?? null)

function clone<T>(value: T): T {
  return JSON.parse(JSON.stringify(value)) as T
}

function pick(value: AdminSettings): Form {
  const { general, appearance, landing, registration, media, federation, moderation, emails, storage, advanced } = value
  return clone({ general, appearance, landing, registration, media, federation, moderation, emails, storage, advanced })
}

const changes = computed<SettingsUpdate>(() => {
  const f = form.value
  const b = base.value
  if (!f || !b) {
    return {}
  }
  const out: SettingsUpdate = {}
  for (const key of [
    'general',
    'appearance',
    'landing',
    'registration',
    'media',
    'federation',
    'moderation',
    'emails',
    'advanced',
  ] as const) {
    if (JSON.stringify(f[key]) !== JSON.stringify(b[key])) {
      Object.assign(out, { [key]: clone(f[key]) })
    }
  }
  const storage: NonNullable<SettingsUpdate['storage']> = {}
  if (f.storage.primary !== b.storage.primary) {
    storage.primary = f.storage.primary
  }
  if (
    f.storage.enforce_limit !== b.storage.enforce_limit ||
    f.storage.max_account_size !== b.storage.max_account_size
  ) {
    storage.enforce_limit = f.storage.enforce_limit
    storage.max_account_size = f.storage.max_account_size
  }
  if (JSON.stringify(f.storage.cloud) !== JSON.stringify(b.storage.cloud)) {
    storage.cloud = clone(f.storage.cloud)
  }
  if (Object.keys(storage).length) {
    out.storage = storage
  }
  return out
})

const dirty = computed(() => Object.keys(changes.value).length > 0)

function inRange(value: number, min: number, max: number): boolean {
  return Number.isInteger(value) && value >= min && value <= max
}

const problems = computed(() => {
  const f = form.value
  if (!f) {
    return []
  }
  const list: string[] = []
  if (!f.general.name.trim()) {
    list.push('Add a server name.')
  }
  if (f.general.contact_email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(f.general.contact_email)) {
    list.push('The contact email does not look right.')
  }
  if (f.general.rules.some((rule) => rule.trim().length < 5)) {
    list.push('Rules need at least 5 characters.')
  }
  if (!inRange(f.landing.min_likes, 0, 100000)) {
    list.push('Minimum likes must be from 0 to 100,000.')
  }
  if (!inRange(f.registration.min_age, 13, 99)) {
    list.push('Minimum age must be from 13 to 99.')
  }
  if (!inRange(f.media.max_photo_size, 100, 1000000)) {
    list.push('Largest photo must be from 0.1 to 1,000 MB.')
  }
  if (!inRange(f.media.max_album_length, 1, 20)) {
    list.push('Files per post must be from 1 to 20.')
  }
  if (!inRange(f.media.max_album_videos, 1, 20)) {
    list.push('Videos per post must be from 1 to 20.')
  }
  if (!inRange(f.media.max_caption_length, 5, 10000)) {
    list.push('Caption length must be from 5 to 10,000.')
  }
  if (!inRange(f.media.max_altext_length, 5, 40000)) {
    list.push('Alt text length must be from 5 to 40,000.')
  }
  if (!inRange(f.media.image_quality, 1, 100)) {
    list.push('Image quality must be from 1 to 100.')
  }
  if (!f.media.media_types.some((type) => type.startsWith('image/'))) {
    list.push('Allow at least one photo format.')
  }
  for (const key of ['max_user_blocks', 'max_user_mutes', 'max_domain_blocks'] as const) {
    if (!inRange(f.moderation[key], 0, 5000)) {
      list.push('Limits per person must be from 0 to 5,000.')
      break
    }
  }
  if (f.moderation.autofollow && !f.moderation.autofollow_accounts.length) {
    list.push('Pick at least one account for new people to follow.')
  }
  if (!inRange(f.emails.daily_limit, 0, 1000000)) {
    list.push('Emails per day must be from 0 to 1,000,000.')
  }
  if (f.storage.enforce_limit && !inRange(f.storage.max_account_size, 50000, 1000000000)) {
    list.push('Storage per account must be at least 0.05 GB.')
  }
  return list
})

function proxy(get: () => number, set: (value: number) => void) {
  return computed({
    get,
    set: (value: number | string) => set(Number(value)),
  })
}

const photoMb = proxy(
  () => (form.value ? Math.round(form.value.media.max_photo_size / 100) / 10 : 0),
  (value) => form.value && (form.value.media.max_photo_size = Math.round(value * 1000)),
)
const storageGb = proxy(
  () => (form.value ? Math.round(form.value.storage.max_account_size / 10000) / 100 : 0),
  (value) => form.value && (form.value.storage.max_account_size = Math.round(value * 1000000)),
)
const signupMinutes = proxy(
  () => (form.value ? Math.round(form.value.registration.app_signup_decay / 60) : 0),
  (value) => form.value && (form.value.registration.app_signup_decay = Math.round(value) * 60),
)
const confirmMinutes = proxy(
  () => (form.value ? Math.round(form.value.registration.app_confirm_decay / 60) : 0),
  (value) => form.value && (form.value.registration.app_confirm_decay = Math.round(value) * 60),
)

const autofollowDraft = ref('')

function addAutofollow() {
  const f = form.value
  const name = autofollowDraft.value.trim().replace(/^@/, '')
  if (!f || !name || f.moderation.autofollow_accounts.length >= (options.value?.max_autofollow ?? 5)) {
    return
  }
  if (!f.moderation.autofollow_accounts.some((item) => item.toLowerCase() === name.toLowerCase())) {
    f.moderation.autofollow_accounts = [...f.moderation.autofollow_accounts, name]
  }
  autofollowDraft.value = ''
}

function removeAutofollow(name: string) {
  if (form.value) {
    form.value.moderation.autofollow_accounts = form.value.moderation.autofollow_accounts.filter(
      (item) => item !== name,
    )
  }
}

function toggleFormat(type: string) {
  const f = form.value
  if (!f) {
    return
  }
  const types = f.media.media_types
  f.media.media_types = types.includes(type)
    ? types.filter((item) => item !== type)
    : (options.value?.media_types ?? []).filter((item) => types.includes(item) || item === type)
}

function togglePlace(place: CaptchaPlace) {
  const captcha = form.value?.registration.captcha
  if (!captcha) {
    return
  }
  captcha.places = captcha.places.includes(place)
    ? captcha.places.filter((item) => item !== place)
    : [...captcha.places, place]
}

function setOauth(value: boolean) {
  if (!form.value) {
    return
  }
  if (!value && base.value?.advanced.oauth) {
    confirmOauth.value = true
    return
  }
  form.value.advanced.oauth = value
}

function showNotice(message: string) {
  notice.value = message
  clearTimeout(noticeTimer)
  noticeTimer = setTimeout(() => (notice.value = ''), 6000)
}

function discard() {
  if (data.value) {
    form.value = pick(data.value)
    base.value = pick(data.value)
    saveError.value = ''
  }
}

function submit() {
  if (!dirty.value || problems.value.length || save.isPending.value) {
    return
  }
  saveError.value = ''
  save.mutate(changes.value, {
    onSuccess: (result) => {
      form.value = pick(result)
      base.value = pick(result)
      showNotice(result.changed ? 'Settings saved.' : 'Nothing changed.')
    },
    onError: (error) => {
      saveError.value = getErrorMessage(error, 'The settings could not be saved.')
    },
  })
}

function sendTest() {
  emailNotice.value = ''
  emailError.value = ''
  testEmail.mutate(undefined, {
    onSuccess: (result) => (emailNotice.value = `Sent to ${result.sent_to}. Check that inbox.`),
    onError: (error) => (emailError.value = getErrorMessage(error, 'The test email could not be sent.')),
  })
}

function bind(key: SettingsSection) {
  return (el: unknown) => {
    if (el instanceof HTMLElement) {
      sectionEls.set(key, el)
      observer?.observe(el)
    }
  }
}

function go(key: SettingsSection) {
  active.value = key
  sectionEls.get(key)?.scrollIntoView({ behavior: 'smooth', block: 'start' })
  const url = new URL(window.location.href)
  if (key === 'general') {
    url.searchParams.delete('section')
  } else {
    url.searchParams.set('section', key)
  }
  window.history.replaceState(window.history.state, '', url.pathname + url.search + url.hash)
}

function beforeUnload(event: BeforeUnloadEvent) {
  if (dirty.value) {
    event.preventDefault()
  }
}

function leave() {
  const target = leaving.value
  leaving.value = null
  if (target) {
    allowLeave = true
    router.push(target)
  }
}

watch(
  data,
  (value) => {
    if (value && (!form.value || !dirty.value)) {
      form.value = pick(value)
      base.value = pick(value)
    }
  },
  { immediate: true },
)

watch(changes, () => (saveError.value = ''))

watch(
  () => !!form.value,
  async (ready) => {
    if (!ready) {
      return
    }
    await nextTick()
    const wanted = route.query.section
    if (typeof wanted === 'string' && SECTIONS.some((s) => s.key === wanted)) {
      active.value = wanted as SettingsSection
      sectionEls.get(wanted as SettingsSection)?.scrollIntoView({ block: 'start' })
    }
  },
  { immediate: true },
)

onBeforeRouteLeave((to) => {
  if (dirty.value && !allowLeave) {
    leaving.value = to.fullPath
    return false
  }
  return true
})

onMounted(() => {
  window.addEventListener('beforeunload', beforeUnload)
  observer = new IntersectionObserver(
    (entries) => {
      const visible = entries.filter((entry) => entry.isIntersecting)
      if (visible.length) {
        const key = visible[0].target.getAttribute('data-section') as SettingsSection | null
        if (key) {
          active.value = key
        }
      }
    },
    { rootMargin: '-15% 0px -75% 0px' },
  )
  sectionEls.forEach((el) => observer?.observe(el))
})

onBeforeUnmount(() => {
  window.removeEventListener('beforeunload', beforeUnload)
  observer?.disconnect()
  clearTimeout(noticeTimer)
})
</script>

<template>
  <div class="mx-auto flex w-full max-w-[1320px] flex-col gap-6">
    <div class="-mx-1 flex flex-wrap items-end gap-x-6 gap-y-4 bg-bg px-1 pt-1 pb-3 sm:sticky sm:top-0 sm:z-20">
      <div class="flex flex-[1_1_420px] flex-col gap-2">
        <h1 class="font-display text-[44px] leading-none font-extrabold tracking-[-0.05em] sm:text-[56px]">Settings</h1>
        <p class="text-body-lg text-ink-soft">How {{ appConfig.domain }} looks, who can join and what they can post</p>
      </div>
      <div class="flex flex-wrap items-center gap-2.5">
        <span v-if="dirty" class="text-small text-mute">Unsaved changes</span>
        <button type="button" :class="secondaryButton" :disabled="!dirty || save.isPending.value" @click="discard">
          Discard
        </button>
        <button
          type="button"
          :class="primaryButton"
          :disabled="!dirty || problems.length > 0 || save.isPending.value"
          @click="submit"
        >
          {{ save.isPending.value ? 'Saving' : 'Save changes' }}
        </button>
      </div>
      <p v-if="saveError" class="basis-full rounded-[18px] bg-tile px-4 py-3 text-body text-like" role="alert">
        {{ saveError }}
      </p>
      <ul v-else-if="dirty && problems.length" class="m-0 basis-full list-none p-0 text-small text-like" role="alert">
        <li v-for="problem in problems" :key="problem">{{ problem }}</li>
      </ul>
      <p
        v-else-if="notice"
        role="status"
        class="inline-flex min-h-10 items-center rounded-full bg-tile px-4 py-2 text-body font-semibold"
      >
        {{ notice }}
      </p>
    </div>

    <div v-if="settings.isError.value && !data" class="rounded-[32px] bg-tile p-8">
      <p class="text-body-lg font-semibold">Settings could not be loaded.</p>
      <p class="mt-1 text-body text-mute">{{ getErrorMessage(settings.error.value) }}</p>
      <button type="button" :class="textButton" @click="settings.refetch()">Try again</button>
    </div>

    <div v-else-if="!form || !data || !options" class="flex gap-5" aria-busy="true">
      <div class="hidden h-[360px] w-[220px] rounded-[24px] bg-tile lg:block" />
      <div class="flex flex-1 flex-col gap-4">
        <div v-for="n in 3" :key="n" class="h-[260px] rounded-[28px] bg-tile" />
      </div>
    </div>

    <div v-else class="flex items-start gap-6">
      <nav aria-label="Settings sections" class="sticky top-[150px] hidden w-[220px] shrink-0 flex-col gap-0.5 lg:flex">
        <a
          v-for="section in SECTIONS"
          :key="section.key"
          :href="`#settings-${section.key}`"
          :aria-current="active === section.key ? 'true' : undefined"
          class="flex h-[42px] items-center rounded-[14px] px-3.5 text-[15px] font-semibold"
          :class="active === section.key ? 'bg-tile text-ink' : 'text-ink-soft hover:bg-tile'"
          @click.prevent="go(section.key)"
        >
          {{ section.label }}
        </a>
      </nav>

      <div class="flex min-w-0 flex-1 flex-col gap-5">
        <section
          id="settings-general"
          :ref="bind('general')"
          data-section="general"
          aria-labelledby="st-general"
          class="flex scroll-mt-[160px] flex-col gap-4 rounded-[28px] bg-tile p-[22px] sm:p-[26px]"
        >
          <h2 id="st-general" class="text-title">General</h2>
          <FormField label="Server name" for="st-name">
            <input
              id="st-name"
              v-model="form.general.name"
              type="text"
              maxlength="50"
              :class="inputClass"
              class="bg-surface"
            />
          </FormField>
          <FormField label="Short description" for="st-short" :count="form.general.short_description.length" :max="500">
            <textarea
              id="st-short"
              v-model="form.general.short_description"
              rows="3"
              maxlength="500"
              :class="textareaClass"
              class="resize-y bg-surface"
            />
          </FormField>
          <p class="-mt-2 text-small text-mute">Shown on the landing page and in server directories.</p>
          <FormField label="About page" for="st-about" :count="form.general.description.length" :max="10000">
            <textarea
              id="st-about"
              v-model="form.general.description"
              rows="5"
              maxlength="10000"
              :class="textareaClass"
              class="resize-y bg-surface"
            />
          </FormField>
          <div class="grid gap-3.5 sm:grid-cols-2">
            <FormField label="Contact email" for="st-email">
              <input
                id="st-email"
                v-model="form.general.contact_email"
                type="email"
                placeholder="admin@example.com"
                :class="inputClass"
                class="bg-surface"
              />
            </FormField>
            <FormField label="Admin account" for="st-admin">
              <select id="st-admin" v-model="form.general.admin" :class="selectClass" class="bg-surface">
                <option :value="null">Nobody listed</option>
                <option v-for="admin in options.admins" :key="admin.profile_id" :value="admin.profile_id">
                  @{{ admin.username }}
                </option>
              </select>
            </FormField>
          </div>
          <div class="flex flex-col">
            <AdminSwitchRow
              v-model="form.general.restricted"
              label="Require an account to see anything"
              hint="People who are signed out only get the sign in, sign up and legal pages, and other servers have to sign their requests. Photos and videos stay reachable by their direct links."
            />
            <AdminSwitchRow
              v-model="form.general.show_directory"
              label="Show the people directory"
              hint="On the landing page for people who are signed out"
            />
          </div>
          <div class="flex flex-col gap-2.5 border-t border-line pt-4">
            <div class="flex flex-col">
              <h3 class="text-body-lg font-semibold">Rules</h3>
              <span class="text-small text-mute">Up to {{ options.max_rules }}, in the order people see them</span>
            </div>
            <SettingsRules
              v-model="form.general.rules"
              :max="options.max_rules"
              :suggestions="options.suggested_rules"
            />
          </div>
        </section>

        <section
          id="settings-landing"
          :ref="bind('landing')"
          data-section="landing"
          aria-labelledby="st-landing"
          class="flex scroll-mt-[160px] flex-col gap-4 rounded-[28px] bg-tile p-[22px] sm:p-[26px]"
        >
          <div class="flex flex-col gap-1">
            <h2 id="st-landing" class="text-title">Landing page</h2>
            <p class="text-small text-mute">
              {{
                form.general.restricted
                  ? `Not shown while an account is required. People who are signed out go to the sign in page.`
                  : `What people see at ${options.domain} before they sign in`
              }}
            </p>
          </div>
          <SettingsLanding
            v-model="form.landing"
            :known="options.creators"
            :max="options.max_creators"
            :mosaic-minimum="options.mosaic_minimum"
            :likes-valid="inRange(form.landing.min_likes, 0, 100000)"
            :admins="options.admins"
            :domain="options.domain"
            :description="form.general.short_description || form.general.description"
          />
        </section>

        <section
          id="settings-appearance"
          :ref="bind('appearance')"
          data-section="appearance"
          aria-labelledby="st-appearance"
          class="flex scroll-mt-[160px] flex-col gap-4 rounded-[28px] bg-tile p-[22px] sm:p-[26px]"
        >
          <div class="flex flex-col gap-1">
            <h2 id="st-appearance" class="text-title">Appearance</h2>
            <p class="text-small text-mute">How {{ options.domain }} looks before people pick their own settings</p>
          </div>
          <SettingsBanner :banner="data?.banner ?? null" @notice="showNotice" />
          <div class="flex flex-col">
            <AdminSwitchRow
              v-model="form.appearance.static_header"
              label="Static header"
              hint="Keeps the top bar in view while scrolling, for signed-out visitors and anyone who hasn't changed it in Appearance. Applies to the Dock and Pill layouts."
            />
            <AdminSwitchRow
              v-model="form.appearance.static_header_locked"
              label="Use it for everyone"
              :hint="
                form.appearance.static_header_locked
                  ? `Everyone gets the header ${form.appearance.static_header ? 'pinned' : 'scrolling away'}, and the switch is hidden from Appearance.`
                  : 'People can still turn it on or off for themselves in Appearance.'
              "
            />
          </div>
        </section>

        <section
          id="settings-registration"
          :ref="bind('registration')"
          data-section="registration"
          aria-labelledby="st-reg"
          class="flex scroll-mt-[160px] flex-col gap-4 rounded-[28px] bg-tile p-[22px] sm:p-[26px]"
        >
          <div class="flex flex-wrap items-center gap-3">
            <h2 id="st-reg" class="flex-1 text-title">Registration</h2>
            <RouterLink v-if="can('signups')" :to="{ name: 'adminSignups' }" :class="textButton">
              Signup protection rules
            </RouterLink>
          </div>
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
                :class="form.registration.mode === mode.key ? 'bg-ink text-bg' : 'text-ink-soft hover:bg-tile'"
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
                <input
                  v-model.number="form.registration.app_signup_attempts"
                  type="number"
                  min="1"
                  :class="numberClass"
                />
              </label>
              <label class="flex flex-col gap-1.5 text-small font-semibold">
                Per minutes
                <input v-model.number="signupMinutes" type="number" min="1" :class="numberClass" />
              </label>
              <label class="flex flex-col gap-1.5 text-small font-semibold">
                Confirm tries
                <input
                  v-model.number="form.registration.app_confirm_attempts"
                  type="number"
                  min="1"
                  :class="numberClass"
                />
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
                    class="size-[18px] accent-ink"
                    :checked="form.registration.captcha.places.includes(place)"
                    @change="togglePlace(place)"
                  />
                  {{ CAPTCHA_PLACES[place] }}
                </label>
              </div>
            </fieldset>
            <p class="m-0 text-small text-mute">
              Secrets show only their first and last characters. Leave them as they are to keep them. After turning
              captcha on for sign in, try it in a private window before you sign out.
            </p>
          </div>
        </section>

        <section
          id="settings-media"
          :ref="bind('media')"
          data-section="media"
          aria-labelledby="st-media"
          class="flex scroll-mt-[160px] flex-col gap-4 rounded-[28px] bg-tile p-[22px] sm:p-[26px]"
        >
          <h2 id="st-media" class="text-title">Posts and media</h2>
          <div class="grid grid-cols-2 gap-3.5 sm:grid-cols-5">
            <label class="flex flex-col gap-1.5 text-small font-semibold">
              Largest photo, MB
              <input
                v-model.number="photoMb"
                type="number"
                min="0.1"
                step="0.1"
                :class="numberClass"
                :aria-invalid="!inRange(form.media.max_photo_size, 100, 1000000)"
              />
            </label>
            <label class="flex flex-col gap-1.5 text-small font-semibold">
              Files per post
              <input
                v-model.number="form.media.max_album_length"
                type="number"
                min="1"
                max="20"
                aria-describedby="st-media-files"
                :class="numberClass"
                :aria-invalid="!inRange(form.media.max_album_length, 1, 20)"
              />
            </label>
            <label class="flex flex-col gap-1.5 text-small font-semibold">
              Videos per post
              <input
                v-model.number="form.media.max_album_videos"
                type="number"
                min="1"
                max="20"
                aria-describedby="st-media-files"
                :class="numberClass"
                :aria-invalid="!inRange(form.media.max_album_videos, 1, 20)"
              />
            </label>
            <label class="flex flex-col gap-1.5 text-small font-semibold">
              Caption length
              <input
                v-model.number="form.media.max_caption_length"
                type="number"
                min="5"
                max="10000"
                :class="numberClass"
                :aria-invalid="!inRange(form.media.max_caption_length, 5, 10000)"
              />
            </label>
            <label class="flex flex-col gap-1.5 text-small font-semibold">
              Alt text length
              <input
                v-model.number="form.media.max_altext_length"
                type="number"
                min="5"
                max="40000"
                :class="numberClass"
                :aria-invalid="!inRange(form.media.max_altext_length, 5, 40000)"
              />
            </label>
          </div>
          <p id="st-media-files" class="m-0 text-small text-mute">
            Photos and videos both count as files. More videos need more storage.
          </p>
          <fieldset class="m-0 flex flex-col gap-2 border-0 p-0">
            <legend class="mb-2 text-small font-semibold text-mute">Allowed formats</legend>
            <div class="flex flex-wrap gap-1.5">
              <button
                v-for="type in options.media_types"
                :key="type"
                type="button"
                :aria-pressed="form.media.media_types.includes(type)"
                class="inline-flex h-[38px] items-center rounded-full px-4 text-small font-semibold"
                :class="
                  form.media.media_types.includes(type)
                    ? 'bg-ink text-bg'
                    : 'border border-edge bg-surface text-ink-soft'
                "
                @click="toggleFormat(type)"
              >
                {{ FORMATS[type] ?? type }}
              </button>
            </div>
          </fieldset>
          <div class="flex flex-col">
            <AdminSwitchRow
              v-model="form.media.optimize_image"
              label="Optimize photos"
              hint="Resize and compress photos when they are uploaded. This also removes location data from the files. Off keeps photos exactly as uploaded."
            >
              <label v-if="form.media.optimize_image" class="mt-2 flex items-center gap-2 text-small font-semibold">
                Quality
                <input
                  v-model.number="form.media.image_quality"
                  aria-label="Image quality"
                  type="number"
                  min="1"
                  max="100"
                  class="h-10 w-[76px] rounded-xl border border-edge bg-surface px-3 text-[15px] font-normal tabular-nums"
                  :aria-invalid="!inRange(form.media.image_quality, 1, 100)"
                />
                <span class="font-normal text-mute">out of 100</span>
              </label>
            </AdminSwitchRow>
            <div data-camera-admin class="flex flex-col gap-2 border-t border-line py-3">
              <span class="flex flex-col">
                <span id="st-camera" class="font-semibold">Camera details</span>
                <span class="text-small text-mute">
                  Show the camera, lens and settings from photos on posts. People can always hide their own.
                </span>
              </span>
              <div
                role="radiogroup"
                aria-labelledby="st-camera"
                class="flex flex-wrap gap-1 self-start rounded-full bg-surface p-1"
              >
                <button
                  v-for="mode in CAMERA_MODES"
                  :key="mode.key"
                  type="button"
                  role="radio"
                  :aria-checked="form.media.camera_details === mode.key"
                  class="h-10 rounded-full px-4 text-small font-semibold"
                  :class="form.media.camera_details === mode.key ? 'bg-ink text-bg' : 'text-ink-soft hover:bg-tile'"
                  @click="form.media.camera_details = mode.key"
                >
                  {{ mode.label }}
                </button>
              </div>
              <span class="text-small text-mute">
                {{ CAMERA_MODES.find((mode) => mode.key === form?.media.camera_details)?.hint }}
              </span>
            </div>
            <AdminSwitchRow
              v-model="form.media.optimize_video"
              label="Optimize videos"
              hint="Convert uploads that some browsers can’t play, like iPhone HEVC, to H.264"
            />
            <AdminSwitchRow
              v-model="form.media.post_embeds"
              label="Post embeds"
              hint="Let people embed public posts on other websites"
            />
            <AdminSwitchRow
              v-model="form.media.profile_embeds"
              label="Profile embeds"
              hint="Let people embed their profile on other websites"
            />
            <AdminSwitchRow
              v-model="form.media.gifs"
              label="GIFs and stickers"
              hint="Let people add GIFs from KLIPY to comments, group posts, messages and story replies"
              data-klipy-admin
            />
            <div v-if="form.media.gifs" class="flex flex-col gap-2 pb-3">
              <FormField label="KLIPY API key" for="st-klipy-key">
                <input
                  id="st-klipy-key"
                  v-model="form.media.klipy_key"
                  autocomplete="off"
                  spellcheck="false"
                  placeholder="Paste your key"
                  :class="inputClass"
                />
              </FormField>
              <span class="text-small text-mute">
                <template v-if="!form.media.klipy_key">GIFs stay hidden until a key is added.</template>
                Get a free key at
                <a
                  href="https://partner.klipy.com"
                  target="_blank"
                  rel="noopener noreferrer"
                  class="font-semibold text-ink underline-offset-2 hover:underline"
                >
                  partner.klipy.com
                </a>
                . The content rating is set on the key. Ads from KLIPY are never shown.
              </span>
            </div>
          </div>
        </section>

        <section
          id="settings-federation"
          :ref="bind('federation')"
          data-section="federation"
          aria-labelledby="st-federation"
          class="flex scroll-mt-[160px] flex-col gap-2 rounded-[28px] bg-tile p-[22px] sm:p-[26px]"
        >
          <h2 id="st-federation" class="mb-2 text-title">Federation</h2>
          <AdminSwitchRow
            v-model="form.federation.activitypub"
            label="Federation"
            hint="Follow and be followed by people on other servers. Off makes this server stand alone."
          />
          <AdminSwitchRow
            v-model="form.federation.authorized_fetch"
            label="Only answer signed requests"
            hint="Other servers must sign requests to read posts, collections and full profiles, so blocks apply to them too. A few older servers can't fetch from here. When off, people can still turn it on for their own account."
          />
          <AdminSwitchRow
            v-model="form.federation.backfill_replies"
            label="Fetch missing replies"
            hint="When someone opens a post from another server, check that server for replies we haven't seen yet"
          />
          <AdminSwitchRow
            v-model="form.federation.backfill_profiles"
            label="Fetch recent posts"
            hint="When someone opens or follows a profile from another server, load its latest posts from that server"
          />
          <AdminSwitchRow
            v-model="form.federation.migration"
            label="Account moves"
            hint="Let people move their account here from another server, and away from here"
          />
          <AdminSwitchRow
            v-model="form.federation.alt_text"
            label="Send alt text added later"
            hint="When someone adds alt text to a post from the last year, send it to other servers. Mastodon shows those posts as edited and tells people who boosted them."
          />
          <SettingsTranslation
            v-model:enabled="form.federation.translation"
            v-model:source="form.federation.translation_source"
          />
          <p class="flex flex-col gap-0.5 border-t border-line pt-3 text-small" data-island-note>
            <span class="font-semibold">Island mode is {{ data?.federation.island ? 'on' : 'off' }}</span>
            <span class="text-mute">
              {{
                data?.federation.island
                  ? 'Only allowed servers can federate with this server, and every server has to sign its requests.'
                  : 'Turn it on from the Servers page to only federate with servers you allow.'
              }}
            </span>
          </p>
          <div class="flex flex-wrap gap-x-5 gap-y-1 border-t border-line pt-3">
            <RouterLink v-if="can('delivery')" :to="{ name: 'adminDelivery' }" :class="textButton">
              Delivery settings
            </RouterLink>
            <RouterLink v-if="can('servers')" :to="{ name: 'adminServers' }" :class="textButton">
              Servers and Island mode
            </RouterLink>
            <RouterLink v-if="can('emoji')" :to="{ name: 'adminEmoji' }" :class="textButton">
              Custom emoji from other servers
            </RouterLink>
            <RouterLink v-if="can('stories')" :to="{ name: 'adminStories' }" :class="textButton">Stories</RouterLink>
          </div>
        </section>

        <section
          id="settings-moderation"
          :ref="bind('moderation')"
          data-section="moderation"
          aria-labelledby="st-moderation"
          class="flex scroll-mt-[160px] flex-col gap-4 rounded-[28px] bg-tile p-[22px] sm:p-[26px]"
        >
          <h2 id="st-moderation" class="text-title">Moderation</h2>
          <div class="grid gap-3.5 sm:grid-cols-3">
            <label class="flex flex-col gap-1.5 text-small font-semibold">
              Blocks per person
              <input
                v-model.number="form.moderation.max_user_blocks"
                type="number"
                min="0"
                max="5000"
                :class="numberClass"
              />
            </label>
            <label class="flex flex-col gap-1.5 text-small font-semibold">
              Mutes per person
              <input
                v-model.number="form.moderation.max_user_mutes"
                type="number"
                min="0"
                max="5000"
                :class="numberClass"
              />
            </label>
            <label class="flex flex-col gap-1.5 text-small font-semibold">
              Blocked servers per person
              <input
                v-model.number="form.moderation.max_domain_blocks"
                type="number"
                min="0"
                max="5000"
                :class="numberClass"
              />
            </label>
          </div>
          <div class="flex flex-col">
            <AdminSwitchRow
              v-model="form.moderation.autofollow"
              label="Follow accounts on sign up"
              :hint="`New people follow up to ${options.max_autofollow} accounts you pick, like a news or help account`"
            />
            <div class="flex flex-col gap-2 pb-1">
              <div v-if="form.moderation.autofollow_accounts.length" class="flex flex-wrap gap-1.5">
                <span
                  v-for="name in form.moderation.autofollow_accounts"
                  :key="name"
                  class="inline-flex h-9 items-center gap-1 rounded-full bg-surface pr-1 pl-3 text-small font-semibold"
                >
                  @{{ name }}
                  <button
                    type="button"
                    class="flex size-7 items-center justify-center rounded-full text-mute hover:bg-tile"
                    :aria-label="`Stop following @${name} on sign up`"
                    @click="removeAutofollow(name)"
                  >
                    ×
                  </button>
                </span>
              </div>
              <form
                v-if="form.moderation.autofollow_accounts.length < options.max_autofollow"
                class="flex gap-2"
                @submit.prevent="addAutofollow"
              >
                <label for="st-autofollow" class="sr-only">Username to follow on sign up</label>
                <input
                  id="st-autofollow"
                  v-model="autofollowDraft"
                  type="text"
                  autocomplete="off"
                  autocapitalize="off"
                  placeholder="@username"
                  class="h-11 min-w-0 flex-1 rounded-xl border border-edge bg-surface px-3.5 text-[15px] outline-none focus-visible:border-ink sm:max-w-[280px]"
                />
                <button
                  type="submit"
                  class="inline-flex h-11 items-center rounded-full bg-surface px-4 text-small font-semibold disabled:opacity-40"
                  :disabled="!autofollowDraft.trim()"
                >
                  Add
                </button>
              </form>
            </div>
          </div>
          <div class="flex flex-wrap gap-x-5 gap-y-1 border-t border-line pt-3">
            <RouterLink v-if="can('autospam')" :to="{ name: 'adminAutospam' }" :class="textButton">
              Autospam settings
            </RouterLink>
            <RouterLink v-if="can('signups')" :to="{ name: 'adminSignups' }" :class="textButton">
              Signup protection
            </RouterLink>
          </div>
        </section>

        <section
          id="settings-email"
          :ref="bind('email')"
          data-section="email"
          aria-labelledby="st-email-h"
          class="flex scroll-mt-[160px] flex-col gap-3 rounded-[28px] bg-tile p-[22px] sm:p-[26px]"
        >
          <h2 id="st-email-h" class="text-title">Email</h2>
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
                  The most digest and inactive account emails to send in a day. Start low on a new mail server. 0 pauses
                  them.
                </p>
              </FormField>
            </div>
          </div>
        </section>

        <section
          id="settings-storage"
          :ref="bind('storage')"
          data-section="storage"
          aria-labelledby="st-storage"
          class="flex scroll-mt-[160px] flex-col gap-4 rounded-[28px] bg-tile p-[22px] sm:p-[26px]"
        >
          <h2 id="st-storage" class="text-title">Storage</h2>
          <div class="flex flex-col gap-2">
            <span id="st-primary" class="text-small font-semibold text-mute">New uploads go to</span>
            <div
              role="radiogroup"
              aria-labelledby="st-primary"
              class="flex gap-1 self-start rounded-full bg-surface p-1"
            >
              <button
                v-for="where in ['local', 'cloud'] as const"
                :key="where"
                type="button"
                role="radio"
                :aria-checked="form.storage.primary === where"
                class="h-10 rounded-full px-4 text-small font-semibold disabled:opacity-40"
                :class="form.storage.primary === where ? 'bg-ink text-bg' : 'text-ink-soft hover:bg-tile'"
                :disabled="where === 'cloud' && !data.storage.cloud_ready && !form.storage.cloud.key"
                @click="form.storage.primary = where"
              >
                {{ where === 'local' ? 'This server' : 'Cloud storage' }}
              </button>
            </div>
            <span class="text-small text-mute">
              {{
                form.storage.primary === 'cloud'
                  ? 'Media is copied to your bucket after upload.'
                  : "Media stays on this server's disk."
              }}
            </span>
          </div>
          <fieldset class="m-0 flex flex-col gap-3 rounded-[20px] bg-surface p-4">
            <legend class="sr-only">Cloud storage</legend>
            <div class="flex flex-col">
              <span class="font-semibold">
                Cloud storage ({{ data.storage.cloud_disk === 'spaces' ? 'Spaces' : 'S3' }})
              </span>
              <span class="text-small text-mute">
                The credentials are checked with a test upload before they are saved.
              </span>
            </div>
            <div class="grid gap-3 sm:grid-cols-2">
              <FormField label="Access key" for="st-s3-key">
                <input id="st-s3-key" v-model="form.storage.cloud.key" autocomplete="off" :class="inputClass" />
              </FormField>
              <FormField label="Secret key" for="st-s3-secret">
                <input id="st-s3-secret" v-model="form.storage.cloud.secret" autocomplete="off" :class="inputClass" />
              </FormField>
              <FormField label="Bucket" for="st-s3-bucket">
                <input id="st-s3-bucket" v-model="form.storage.cloud.bucket" :class="inputClass" />
              </FormField>
              <FormField label="Region" for="st-s3-region">
                <input
                  id="st-s3-region"
                  v-model="form.storage.cloud.region"
                  placeholder="us-east-1"
                  :class="inputClass"
                />
              </FormField>
              <FormField label="Endpoint" for="st-s3-endpoint">
                <input
                  id="st-s3-endpoint"
                  v-model="form.storage.cloud.endpoint"
                  type="url"
                  placeholder="https://s3.us-east-1.amazonaws.com"
                  :class="inputClass"
                />
              </FormField>
              <FormField label="Public address, optional" for="st-s3-url">
                <input
                  id="st-s3-url"
                  v-model="form.storage.cloud.url"
                  type="url"
                  placeholder="https://media.example.com"
                  :class="inputClass"
                />
              </FormField>
              <FormField label="Visibility" for="st-s3-visibility">
                <select id="st-s3-visibility" v-model="form.storage.cloud.visibility" :class="selectClass">
                  <option value="public">Public</option>
                  <option value="private">Private</option>
                </select>
              </FormField>
            </div>
            <AdminSwitchRow
              v-model="form.storage.cloud.path_style"
              label="Path style addresses"
              hint="Needed by MinIO and some other S3 compatible services"
            />
          </fieldset>
          <AdminSwitchRow
            v-model="form.storage.enforce_limit"
            label="Limit storage per account"
            hint="Uploads stop when someone reaches the limit"
          >
            <label v-if="form.storage.enforce_limit" class="mt-2 flex items-center gap-2 text-small font-semibold">
              Limit
              <input
                v-model.number="storageGb"
                aria-label="Storage limit in GB"
                type="number"
                min="0.05"
                step="0.05"
                class="h-10 w-[96px] rounded-xl border border-edge bg-surface px-3 text-[15px] font-normal tabular-nums"
              />
              <span class="font-normal text-mute">GB</span>
            </label>
          </AdminSwitchRow>
        </section>

        <section
          id="settings-advanced"
          :ref="bind('advanced')"
          data-section="advanced"
          aria-labelledby="st-advanced"
          class="flex scroll-mt-[160px] flex-col gap-2 rounded-[28px] bg-tile p-[22px] sm:p-[26px]"
        >
          <h2 id="st-advanced" class="mb-2 text-title">Advanced</h2>
          <AdminSwitchRow
            :model-value="form.advanced.oauth"
            label="Apps and the API"
            hint="Needed for the Pixelfed apps and third party apps"
            @update:model-value="setOauth"
          />
          <AdminSwitchRow
            v-model="form.advanced.instagram_import"
            label="Instagram import"
            hint="Let people bring their posts over from an Instagram export"
          />
          <AdminSwitchRow
            v-model="form.advanced.year_review"
            label="Every Color"
            hint="Let people see their year in photos, from December to March 1"
          />
          <AdminSwitchRow
            v-model="form.advanced.show_custom_css"
            label="Custom CSS"
            hint="Applies to the sign in, sign up and other classic pages, not the new web app"
          />
          <FormField label="CSS" for="st-css" :count="form.advanced.custom_css.length" :max="5000">
            <textarea
              id="st-css"
              v-model="form.advanced.custom_css"
              rows="6"
              maxlength="5000"
              spellcheck="false"
              :class="textareaClass"
              class="resize-y bg-surface font-mono text-[13px]"
            />
          </FormField>
        </section>
      </div>
    </div>

    <div
      v-if="dirty && form"
      class="sticky bottom-3 z-20 flex items-center gap-2 self-stretch rounded-full bg-ink py-2 pr-2 pl-5 text-bg shadow-lg sm:hidden"
    >
      <span class="min-w-0 flex-1 text-small font-semibold">{{ problems[0] ?? 'Unsaved changes' }}</span>
      <button type="button" class="h-10 rounded-full px-4 text-small font-semibold" @click="discard">Discard</button>
      <button
        type="button"
        class="h-10 rounded-full bg-bg px-4 text-small font-semibold text-ink disabled:opacity-40"
        :disabled="problems.length > 0 || save.isPending.value"
        @click="submit"
      >
        {{ save.isPending.value ? 'Saving' : 'Save' }}
      </button>
    </div>

    <ConfirmModal
      v-if="leaving"
      title="Leave without saving"
      body="Your changes to the settings are not saved yet."
      confirm-label="Leave"
      tone="danger"
      @confirm="leave"
      @close="leaving = null"
    />
    <ConfirmModal
      v-if="confirmOauth"
      title="Turn off apps and the API"
      body="Everyone is signed out of the Pixelfed apps and third party apps, and nobody can sign in to one until you turn this back on. It takes effect when you save."
      confirm-label="Turn off"
      tone="danger"
      @confirm="((confirmOauth = false), form && (form.advanced.oauth = false))"
      @close="confirmOauth = false"
    />
  </div>
</template>
