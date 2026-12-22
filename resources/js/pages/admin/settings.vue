<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { I18nT, useI18n } from 'vue-i18n'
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
const { t } = useI18n()

type Form = Omit<AdminSettings, 'banner' | 'options' | 'email' | 'changed'>

const SECTIONS = computed<{ key: SettingsSection; label: string }[]>(() => [
  { key: 'general', label: t('webui.admin.settings.section_general') },
  { key: 'landing', label: t('webui.admin.settings.section_landing') },
  { key: 'appearance', label: t('webui.admin.settings.section_appearance') },
  { key: 'registration', label: t('webui.admin.settings.section_registration') },
  { key: 'media', label: t('webui.admin.settings.section_media') },
  { key: 'federation', label: t('webui.admin.settings.section_federation') },
  { key: 'moderation', label: t('webui.admin.settings.section_moderation') },
  { key: 'email', label: t('webui.common.email') },
  { key: 'storage', label: t('webui.admin.settings.section_storage') },
  { key: 'advanced', label: t('webui.admin.settings.section_advanced') },
])

const MODES = computed<{ key: RegistrationModeSetting; label: string; hint: string }[]>(() => [
  { key: 'open', label: t('webui.common.open'), hint: t('webui.admin.settings.registration_open_hint') },
  {
    key: 'approval',
    label: t('webui.admin.settings.registration_approval'),
    hint: t('webui.admin.settings.registration_approval_hint'),
  },
  {
    key: 'closed',
    label: t('webui.admin.settings.registration_closed'),
    hint: t('webui.admin.settings.registration_closed_hint'),
  },
])

const CAMERA_MODES = computed<{ key: SettingsMedia['camera_details']; label: string; hint: string }[]>(() => [
  { key: 'shown', label: t('webui.admin.settings.camera_shown'), hint: t('webui.admin.settings.camera_shown_hint') },
  { key: 'optin', label: t('webui.admin.settings.camera_optin'), hint: t('webui.admin.settings.camera_optin_hint') },
  { key: 'off', label: t('webui.common.off'), hint: t('webui.admin.settings.camera_off_hint') },
])

const CAPTCHA_NAMES: Record<CaptchaDriver, string> = { hcaptcha: 'hCaptcha', turnstile: 'Turnstile', cap: 'Cap' }

const CAPTCHA_PLACES = computed<Record<CaptchaPlace, string>>(() => ({
  login: t('webui.admin.settings.captcha_login'),
  register: t('webui.admin.settings.captcha_register'),
  curated_register: t('webui.admin.settings.captcha_curated_register'),
  forgot_password: t('webui.admin.settings.captcha_forgot_password'),
  password_reset: t('webui.admin.settings.captcha_password_reset'),
  forgot_email: t('webui.admin.settings.captcha_forgot_email'),
}))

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
  const { general, appearance, landing, registration, media, federation, moderation, storage, advanced } = value
  return clone({ general, appearance, landing, registration, media, federation, moderation, storage, advanced })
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
    list.push(t('webui.admin.settings.problem_name'))
  }
  if (f.general.contact_email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(f.general.contact_email)) {
    list.push(t('webui.admin.settings.problem_email'))
  }
  if (f.general.rules.some((rule) => rule.trim().length < 5)) {
    list.push(t('webui.admin.settings.problem_rules'))
  }
  if (!inRange(f.landing.min_likes, 0, 100000)) {
    list.push(t('webui.admin.settings.problem_min_likes'))
  }
  if (!inRange(f.registration.min_age, 13, 99)) {
    list.push(t('webui.admin.settings.problem_min_age'))
  }
  if (!inRange(f.media.max_photo_size, 100, 1000000)) {
    list.push(t('webui.admin.settings.problem_max_photo'))
  }
  if (!inRange(f.media.max_album_length, 1, 20)) {
    list.push(t('webui.admin.settings.problem_photos_per_post'))
  }
  if (!inRange(f.media.max_caption_length, 5, 10000)) {
    list.push(t('webui.admin.settings.problem_caption_length'))
  }
  if (!inRange(f.media.max_altext_length, 5, 40000)) {
    list.push(t('webui.admin.settings.problem_alt_length'))
  }
  if (!inRange(f.media.image_quality, 1, 100)) {
    list.push(t('webui.admin.settings.problem_image_quality'))
  }
  if (!f.media.media_types.some((type) => type.startsWith('image/'))) {
    list.push(t('webui.admin.settings.problem_photo_format'))
  }
  for (const key of ['max_user_blocks', 'max_user_mutes', 'max_domain_blocks'] as const) {
    if (!inRange(f.moderation[key], 0, 5000)) {
      list.push(t('webui.admin.settings.problem_user_limits'))
      break
    }
  }
  if (f.moderation.autofollow && !f.moderation.autofollow_accounts.length) {
    list.push(t('webui.admin.settings.problem_follow_accounts'))
  }
  if (f.storage.enforce_limit && !inRange(f.storage.max_account_size, 50000, 1000000000)) {
    list.push(t('webui.admin.settings.problem_storage_per_account'))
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
      showNotice(result.changed ? t('webui.admin.settings.notice_saved') : t('webui.admin.settings.notice_unchanged'))
    },
    onError: (error) => {
      saveError.value = getErrorMessage(error, t('webui.admin.settings.save_failed'))
    },
  })
}

function sendTest() {
  emailNotice.value = ''
  emailError.value = ''
  testEmail.mutate(undefined, {
    onSuccess: (result) =>
      (emailNotice.value = t('webui.admin.settings.notice_test_email', { address: result.sent_to })),
    onError: (error) => (emailError.value = getErrorMessage(error, t('webui.admin.settings.test_email_failed'))),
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
    if (typeof wanted === 'string' && SECTIONS.value.some((s) => s.key === wanted)) {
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
        <h1 class="font-display text-[44px] leading-none font-extrabold tracking-[-0.05em] sm:text-[56px]">
          {{ t('webui.common.settings') }}
        </h1>
        <p class="text-body-lg text-ink-soft">{{ t('webui.admin.settings.subtitle', { domain: appConfig.domain }) }}</p>
      </div>
      <div class="flex flex-wrap items-center gap-2.5">
        <span v-if="dirty" class="text-small text-mute">{{ t('webui.admin.settings.unsaved') }}</span>
        <button type="button" :class="secondaryButton" :disabled="!dirty || save.isPending.value" @click="discard">
          {{ t('webui.common.discard') }}
        </button>
        <button
          type="button"
          :class="primaryButton"
          :disabled="!dirty || problems.length > 0 || save.isPending.value"
          @click="submit"
        >
          {{ save.isPending.value ? t('webui.common.saving') : t('webui.common.save_changes') }}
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
      <p class="text-body-lg font-semibold">{{ t('webui.admin.settings.load_failed') }}</p>
      <p class="mt-1 text-body text-mute">{{ getErrorMessage(settings.error.value) }}</p>
      <button type="button" :class="textButton" @click="settings.refetch()">{{ t('webui.common.try_again') }}</button>
    </div>

    <div v-else-if="!form || !data || !options" class="flex gap-5" aria-busy="true">
      <div class="hidden h-[360px] w-[220px] rounded-[24px] bg-tile lg:block" />
      <div class="flex flex-1 flex-col gap-4">
        <div v-for="n in 3" :key="n" class="h-[260px] rounded-[28px] bg-tile" />
      </div>
    </div>

    <div v-else class="flex items-start gap-6">
      <nav
        :aria-label="t('webui.common.settings_sections')"
        class="sticky top-[150px] hidden w-[220px] shrink-0 flex-col gap-0.5 lg:flex"
      >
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
          <h2 id="st-general" class="text-title">{{ t('webui.admin.settings.section_general') }}</h2>
          <FormField :label="t('webui.admin.settings.server_name')" for="st-name">
            <input
              id="st-name"
              v-model="form.general.name"
              type="text"
              maxlength="50"
              :class="inputClass"
              class="bg-surface"
            />
          </FormField>
          <FormField
            :label="t('webui.admin.settings.short_description')"
            for="st-short"
            :count="form.general.short_description.length"
            :max="500"
          >
            <textarea
              id="st-short"
              v-model="form.general.short_description"
              rows="3"
              maxlength="500"
              :class="textareaClass"
              class="resize-y bg-surface"
            />
          </FormField>
          <p class="-mt-2 text-small text-mute">{{ t('webui.admin.settings.short_description_hint') }}</p>
          <FormField
            :label="t('webui.admin.settings.about_page')"
            for="st-about"
            :count="form.general.description.length"
            :max="10000"
          >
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
            <FormField :label="t('webui.admin.settings.contact_email')" for="st-email">
              <input
                id="st-email"
                v-model="form.general.contact_email"
                type="email"
                placeholder="admin@example.com"
                :class="inputClass"
                class="bg-surface"
              />
            </FormField>
            <FormField :label="t('webui.admin.settings.admin_account')" for="st-admin">
              <select id="st-admin" v-model="form.general.admin" :class="selectClass" class="bg-surface">
                <option :value="null">{{ t('webui.admin.settings.admin_none') }}</option>
                <option v-for="admin in options.admins" :key="admin.profile_id" :value="admin.profile_id">
                  @{{ admin.username }}
                </option>
              </select>
            </FormField>
          </div>
          <div class="flex flex-col">
            <AdminSwitchRow
              v-model="form.general.restricted"
              :label="t('webui.admin.settings.restricted_label')"
              :hint="t('webui.admin.settings.restricted_hint')"
            />
            <AdminSwitchRow
              v-model="form.general.show_directory"
              :label="t('webui.admin.settings.directory_label')"
              :hint="t('webui.admin.settings.directory_hint')"
            />
          </div>
          <div class="flex flex-col gap-2.5 border-t border-line pt-4">
            <div class="flex flex-col">
              <h3 class="text-body-lg font-semibold">{{ t('webui.admin.settings.rules_title') }}</h3>
              <span class="text-small text-mute">
                {{ t('webui.admin.settings.rules_hint', { count: options.max_rules }) }}
              </span>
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
            <h2 id="st-landing" class="text-title">{{ t('webui.admin.settings.section_landing') }}</h2>
            <p class="text-small text-mute">
              {{
                form.general.restricted
                  ? t('webui.admin.settings.landing_restricted')
                  : t('webui.admin.settings.landing_subtitle', { domain: options.domain })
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
            <h2 id="st-appearance" class="text-title">{{ t('webui.admin.settings.section_appearance') }}</h2>
            <p class="text-small text-mute">
              {{ t('webui.admin.settings.appearance_subtitle', { domain: options.domain }) }}
            </p>
          </div>
          <SettingsBanner :banner="data?.banner ?? null" @notice="showNotice" />
          <div class="flex flex-col">
            <AdminSwitchRow
              v-model="form.appearance.static_header"
              :label="t('webui.admin.settings.static_header')"
              :hint="t('webui.admin.settings.static_header_hint')"
            />
            <AdminSwitchRow
              v-model="form.appearance.static_header_locked"
              :label="t('webui.admin.settings.static_header_locked')"
              :hint="
                form.appearance.static_header_locked
                  ? form.appearance.static_header
                    ? t('webui.admin.settings.static_header_locked_pinned')
                    : t('webui.admin.settings.static_header_locked_scrolling')
                  : t('webui.admin.settings.static_header_unlocked')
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
            <h2 id="st-reg" class="flex-1 text-title">{{ t('webui.admin.settings.section_registration') }}</h2>
            <RouterLink v-if="can('signups')" :to="{ name: 'adminSignups' }" :class="textButton">
              {{ t('webui.admin.settings.signup_rules_link') }}
            </RouterLink>
          </div>
          <div class="flex flex-col gap-2">
            <span id="st-mode" class="text-small font-semibold text-mute">
              {{ t('webui.admin.settings.who_can_join') }}
            </span>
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
              :label="t('webui.admin.settings.email_verification')"
              :hint="t('webui.admin.settings.email_verification_hint')"
            />
            <div class="flex items-center gap-3.5 border-t border-line py-3">
              <label for="st-age" class="flex min-w-0 flex-1 flex-col">
                <span class="font-semibold">{{ t('webui.admin.settings.min_age') }}</span>
                <span class="text-small text-mute">
                  {{ t('webui.admin.settings.min_age_hint') }}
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
              :label="t('webui.admin.settings.app_signup')"
              :hint="t('webui.admin.settings.app_signup_hint')"
            />
            <div v-if="form.registration.app_signup" class="grid grid-cols-2 gap-3 pb-3 sm:grid-cols-4">
              <label class="flex flex-col gap-1.5 text-small font-semibold">
                {{ t('webui.admin.settings.app_signup_tries') }}
                <input
                  v-model.number="form.registration.app_signup_attempts"
                  type="number"
                  min="1"
                  :class="numberClass"
                />
              </label>
              <label class="flex flex-col gap-1.5 text-small font-semibold">
                {{ t('webui.admin.settings.per_minutes') }}
                <input v-model.number="signupMinutes" type="number" min="1" :class="numberClass" />
              </label>
              <label class="flex flex-col gap-1.5 text-small font-semibold">
                {{ t('webui.admin.settings.app_confirm_tries') }}
                <input
                  v-model.number="form.registration.app_confirm_attempts"
                  type="number"
                  min="1"
                  :class="numberClass"
                />
              </label>
              <label class="flex flex-col gap-1.5 text-small font-semibold">
                {{ t('webui.admin.settings.per_minutes') }}
                <input v-model.number="confirmMinutes" type="number" min="1" :class="numberClass" />
              </label>
            </div>
          </div>
          <div class="flex flex-col gap-3 rounded-[20px] bg-surface p-4">
            <AdminSwitchRow
              v-model="form.registration.captcha.enabled"
              :label="t('webui.admin.settings.captcha_label')"
              :hint="t('webui.admin.settings.captcha_hint')"
            />
            <div class="grid gap-3 sm:grid-cols-2">
              <FormField :label="t('webui.admin.settings.captcha_provider')" for="st-captcha-driver">
                <select id="st-captcha-driver" v-model="form.registration.captcha.driver" :class="selectClass">
                  <option v-for="driver in options.captcha_drivers" :key="driver" :value="driver">
                    {{ CAPTCHA_NAMES[driver] }}
                  </option>
                </select>
              </FormField>
              <template v-if="form.registration.captcha.driver === 'hcaptcha'">
                <FormField :label="t('webui.admin.settings.captcha_site_key')" for="st-hc-site">
                  <input id="st-hc-site" v-model="form.registration.captcha.hcaptcha_sitekey" :class="inputClass" />
                </FormField>
                <FormField :label="t('webui.admin.settings.captcha_secret')" for="st-hc-secret">
                  <input
                    id="st-hc-secret"
                    v-model="form.registration.captcha.hcaptcha_secret"
                    autocomplete="off"
                    :class="inputClass"
                  />
                </FormField>
              </template>
              <template v-else-if="form.registration.captcha.driver === 'turnstile'">
                <FormField :label="t('webui.admin.settings.captcha_site_key')" for="st-ts-site">
                  <input id="st-ts-site" v-model="form.registration.captcha.turnstile_sitekey" :class="inputClass" />
                </FormField>
                <FormField :label="t('webui.admin.settings.captcha_secret')" for="st-ts-secret">
                  <input
                    id="st-ts-secret"
                    v-model="form.registration.captcha.turnstile_secret"
                    autocomplete="off"
                    :class="inputClass"
                  />
                </FormField>
              </template>
              <template v-else>
                <FormField :label="t('webui.admin.settings.captcha_server_address')" for="st-cap-endpoint">
                  <input
                    id="st-cap-endpoint"
                    v-model="form.registration.captcha.cap_endpoint"
                    type="url"
                    placeholder="https://cap.example.com"
                    :class="inputClass"
                  />
                </FormField>
                <FormField :label="t('webui.admin.settings.captcha_site_key')" for="st-cap-site">
                  <input id="st-cap-site" v-model="form.registration.captcha.cap_sitekey" :class="inputClass" />
                </FormField>
                <FormField :label="t('webui.admin.settings.captcha_secret')" for="st-cap-secret">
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
              <legend class="mb-2 text-small font-semibold text-mute">
                {{ t('webui.admin.settings.captcha_ask_on') }}
              </legend>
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
              {{ t('webui.admin.settings.captcha_note') }}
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
          <h2 id="st-media" class="text-title">{{ t('webui.admin.settings.section_media') }}</h2>
          <div class="grid grid-cols-2 gap-3.5 sm:grid-cols-4">
            <label class="flex flex-col gap-1.5 text-small font-semibold">
              {{ t('webui.admin.settings.max_photo') }}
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
              {{ t('webui.admin.settings.photos_per_post') }}
              <input
                v-model.number="form.media.max_album_length"
                type="number"
                min="1"
                max="20"
                :class="numberClass"
                :aria-invalid="!inRange(form.media.max_album_length, 1, 20)"
              />
            </label>
            <label class="flex flex-col gap-1.5 text-small font-semibold">
              {{ t('webui.admin.settings.caption_length') }}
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
              {{ t('webui.admin.settings.alt_length') }}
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
          <fieldset class="m-0 flex flex-col gap-2 border-0 p-0">
            <legend class="mb-2 text-small font-semibold text-mute">
              {{ t('webui.admin.settings.allowed_formats') }}
            </legend>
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
              :label="t('webui.admin.settings.optimize_photos')"
              :hint="t('webui.admin.settings.optimize_photos_hint')"
            >
              <label v-if="form.media.optimize_image" class="mt-2 flex items-center gap-2 text-small font-semibold">
                {{ t('webui.admin.settings.quality') }}
                <input
                  v-model.number="form.media.image_quality"
                  :aria-label="t('webui.admin.settings.quality_label')"
                  type="number"
                  min="1"
                  max="100"
                  class="h-10 w-[76px] rounded-xl border border-edge bg-surface px-3 text-[15px] font-normal tabular-nums"
                  :aria-invalid="!inRange(form.media.image_quality, 1, 100)"
                />
                <span class="font-normal text-mute">{{ t('webui.admin.settings.quality_suffix') }}</span>
              </label>
            </AdminSwitchRow>
            <div data-camera-admin class="flex flex-col gap-2 border-t border-line py-3">
              <span class="flex flex-col">
                <span id="st-camera" class="font-semibold">{{ t('webui.admin.settings.camera_details') }}</span>
                <span class="text-small text-mute">
                  {{ t('webui.admin.settings.camera_details_hint') }}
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
              :label="t('webui.admin.settings.optimize_videos')"
              :hint="t('webui.admin.settings.optimize_videos_hint')"
            />
            <AdminSwitchRow
              v-model="form.media.post_embeds"
              :label="t('webui.admin.settings.post_embeds')"
              :hint="t('webui.admin.settings.post_embeds_hint')"
            />
            <AdminSwitchRow
              v-model="form.media.profile_embeds"
              :label="t('webui.admin.settings.profile_embeds')"
              :hint="t('webui.admin.settings.profile_embeds_hint')"
            />
            <AdminSwitchRow
              v-model="form.media.gifs"
              :label="t('webui.admin.settings.gifs')"
              :hint="t('webui.admin.settings.gifs_hint')"
              data-klipy-admin
            />
            <div v-if="form.media.gifs" class="flex flex-col gap-2 pb-3">
              <FormField :label="t('webui.admin.settings.klipy_key')" for="st-klipy-key">
                <input
                  id="st-klipy-key"
                  v-model="form.media.klipy_key"
                  autocomplete="off"
                  spellcheck="false"
                  :placeholder="t('webui.admin.settings.klipy_key_placeholder')"
                  :class="inputClass"
                />
              </FormField>
              <span class="text-small text-mute">
                <template v-if="!form.media.klipy_key">{{ t('webui.admin.settings.klipy_hidden') }}</template>
                <I18nT keypath="webui.admin.settings.klipy_hint" tag="span" scope="global">
                  <template #link>
                    <a
                      href="https://partner.klipy.com"
                      target="_blank"
                      rel="noopener noreferrer"
                      class="font-semibold text-ink underline-offset-2 hover:underline"
                    >
                      partner.klipy.com
                    </a>
                  </template>
                </I18nT>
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
          <h2 id="st-federation" class="mb-2 text-title">{{ t('webui.admin.settings.section_federation') }}</h2>
          <AdminSwitchRow
            v-model="form.federation.activitypub"
            :label="t('webui.admin.settings.section_federation')"
            :hint="t('webui.admin.settings.federation_hint')"
          />
          <AdminSwitchRow
            v-model="form.federation.authorized_fetch"
            :label="t('webui.admin.settings.authorized_fetch')"
            :hint="t('webui.admin.settings.authorized_fetch_hint')"
          />
          <AdminSwitchRow
            v-model="form.federation.backfill_replies"
            :label="t('webui.admin.settings.backfill_replies')"
            :hint="t('webui.admin.settings.backfill_replies_hint')"
          />
          <AdminSwitchRow
            v-model="form.federation.backfill_profiles"
            :label="t('webui.admin.settings.backfill_profiles')"
            :hint="t('webui.admin.settings.backfill_profiles_hint')"
          />
          <AdminSwitchRow
            v-model="form.federation.migration"
            :label="t('webui.admin.settings.migration')"
            :hint="t('webui.admin.settings.migration_hint')"
          />
          <SettingsTranslation
            v-model:enabled="form.federation.translation"
            v-model:source="form.federation.translation_source"
          />
          <p class="flex flex-col gap-0.5 border-t border-line pt-3 text-small" data-island-note>
            <span class="font-semibold">
              {{ data?.federation.island ? t('webui.admin.settings.island_on') : t('webui.admin.settings.island_off') }}
            </span>
            <span class="text-mute">
              {{
                data?.federation.island
                  ? t('webui.admin.settings.island_on_hint')
                  : t('webui.admin.settings.island_off_hint')
              }}
            </span>
          </p>
          <div class="flex flex-wrap gap-x-5 gap-y-1 border-t border-line pt-3">
            <RouterLink v-if="can('delivery')" :to="{ name: 'adminDelivery' }" :class="textButton">
              {{ t('webui.admin.settings.delivery_link') }}
            </RouterLink>
            <RouterLink v-if="can('servers')" :to="{ name: 'adminServers' }" :class="textButton">
              {{ t('webui.admin.settings.servers_link') }}
            </RouterLink>
            <RouterLink v-if="can('emoji')" :to="{ name: 'adminEmoji' }" :class="textButton">
              {{ t('webui.admin.settings.emoji_link') }}
            </RouterLink>
            <RouterLink v-if="can('stories')" :to="{ name: 'adminStories' }" :class="textButton">
              {{ t('webui.admin.settings.stories_link') }}
            </RouterLink>
          </div>
        </section>

        <section
          id="settings-moderation"
          :ref="bind('moderation')"
          data-section="moderation"
          aria-labelledby="st-moderation"
          class="flex scroll-mt-[160px] flex-col gap-4 rounded-[28px] bg-tile p-[22px] sm:p-[26px]"
        >
          <h2 id="st-moderation" class="text-title">{{ t('webui.admin.settings.section_moderation') }}</h2>
          <div class="grid gap-3.5 sm:grid-cols-3">
            <label class="flex flex-col gap-1.5 text-small font-semibold">
              {{ t('webui.admin.settings.max_blocks') }}
              <input
                v-model.number="form.moderation.max_user_blocks"
                type="number"
                min="0"
                max="5000"
                :class="numberClass"
              />
            </label>
            <label class="flex flex-col gap-1.5 text-small font-semibold">
              {{ t('webui.admin.settings.max_mutes') }}
              <input
                v-model.number="form.moderation.max_user_mutes"
                type="number"
                min="0"
                max="5000"
                :class="numberClass"
              />
            </label>
            <label class="flex flex-col gap-1.5 text-small font-semibold">
              {{ t('webui.admin.settings.max_domain_blocks') }}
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
              :label="t('webui.admin.settings.autofollow')"
              :hint="t('webui.admin.settings.autofollow_hint', { count: options.max_autofollow })"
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
                    :aria-label="t('webui.admin.settings.autofollow_remove', { name })"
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
                <label for="st-autofollow" class="sr-only">{{ t('webui.admin.settings.autofollow_label') }}</label>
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
                  {{ t('webui.common.add') }}
                </button>
              </form>
            </div>
          </div>
          <div class="flex flex-wrap gap-x-5 gap-y-1 border-t border-line pt-3">
            <RouterLink v-if="can('autospam')" :to="{ name: 'adminAutospam' }" :class="textButton">
              {{ t('webui.admin.settings.autospam_link') }}
            </RouterLink>
            <RouterLink v-if="can('signups')" :to="{ name: 'adminSignups' }" :class="textButton">
              {{ t('webui.admin.settings.signups_link') }}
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
          <h2 id="st-email-h" class="text-title">{{ t('webui.common.email') }}</h2>
          <dl class="m-0 flex flex-col">
            <div class="flex items-center justify-between gap-3 border-t border-line py-2.5 text-[15px]">
              <dt class="text-mute">{{ t('webui.admin.settings.email_mailer') }}</dt>
              <dd class="m-0 font-semibold">{{ data.email.mailer || t('webui.admin.settings.email_not_set') }}</dd>
            </div>
            <div
              v-if="data.email.host"
              class="flex items-center justify-between gap-3 border-t border-line py-2.5 text-[15px]"
            >
              <dt class="text-mute">{{ t('webui.admin.settings.email_host') }}</dt>
              <dd class="m-0 min-w-0 truncate font-semibold">
                {{ data.email.host }}
                <template v-if="data.email.port">:{{ data.email.port }}</template>
                <template v-if="data.email.encryption">({{ data.email.encryption }})</template>
              </dd>
            </div>
            <div class="flex items-center justify-between gap-3 border-t border-line py-2.5 text-[15px]">
              <dt class="text-mute">{{ t('webui.admin.settings.email_from') }}</dt>
              <dd class="m-0 min-w-0 truncate font-semibold">
                {{
                  data.email.from_name
                    ? `${data.email.from_name} <${data.email.from_address}>`
                    : data.email.from_address || t('webui.admin.settings.email_not_set')
                }}
              </dd>
            </div>
          </dl>
          <p class="m-0 text-small text-mute">{{ t('webui.admin.settings.email_note') }}</p>
          <div class="flex flex-wrap items-center gap-3">
            <button type="button" :class="secondaryButton" :disabled="testEmail.isPending.value" @click="sendTest">
              {{ testEmail.isPending.value ? t('webui.common.sending') : t('webui.admin.settings.email_send_test') }}
            </button>
            <span v-if="emailNotice" class="text-small text-ink-soft" role="status">{{ emailNotice }}</span>
            <span v-if="emailError" class="text-small text-like" role="alert">{{ emailError }}</span>
          </div>
        </section>

        <section
          id="settings-storage"
          :ref="bind('storage')"
          data-section="storage"
          aria-labelledby="st-storage"
          class="flex scroll-mt-[160px] flex-col gap-4 rounded-[28px] bg-tile p-[22px] sm:p-[26px]"
        >
          <h2 id="st-storage" class="text-title">{{ t('webui.admin.settings.section_storage') }}</h2>
          <div class="flex flex-col gap-2">
            <span id="st-primary" class="text-small font-semibold text-mute">
              {{ t('webui.admin.settings.storage_primary') }}
            </span>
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
                {{
                  where === 'local' ? t('webui.admin.settings.storage_local') : t('webui.admin.settings.storage_cloud')
                }}
              </button>
            </div>
            <span class="text-small text-mute">
              {{
                form.storage.primary === 'cloud'
                  ? t('webui.admin.settings.storage_cloud_hint')
                  : t('webui.admin.settings.storage_local_hint')
              }}
            </span>
          </div>
          <fieldset class="m-0 flex flex-col gap-3 rounded-[20px] bg-surface p-4">
            <legend class="sr-only">{{ t('webui.admin.settings.storage_cloud') }}</legend>
            <div class="flex flex-col">
              <span class="font-semibold">
                {{
                  t('webui.admin.settings.storage_cloud_disk', {
                    disk: data.storage.cloud_disk === 'spaces' ? 'Spaces' : 'S3',
                  })
                }}
              </span>
              <span class="text-small text-mute">
                {{ t('webui.admin.settings.storage_cloud_checked') }}
              </span>
            </div>
            <div class="grid gap-3 sm:grid-cols-2">
              <FormField :label="t('webui.admin.settings.storage_access_key')" for="st-s3-key">
                <input id="st-s3-key" v-model="form.storage.cloud.key" autocomplete="off" :class="inputClass" />
              </FormField>
              <FormField :label="t('webui.admin.settings.storage_secret_key')" for="st-s3-secret">
                <input id="st-s3-secret" v-model="form.storage.cloud.secret" autocomplete="off" :class="inputClass" />
              </FormField>
              <FormField :label="t('webui.admin.settings.storage_bucket')" for="st-s3-bucket">
                <input id="st-s3-bucket" v-model="form.storage.cloud.bucket" :class="inputClass" />
              </FormField>
              <FormField :label="t('webui.admin.settings.storage_region')" for="st-s3-region">
                <input
                  id="st-s3-region"
                  v-model="form.storage.cloud.region"
                  placeholder="us-east-1"
                  :class="inputClass"
                />
              </FormField>
              <FormField :label="t('webui.admin.settings.storage_endpoint')" for="st-s3-endpoint">
                <input
                  id="st-s3-endpoint"
                  v-model="form.storage.cloud.endpoint"
                  type="url"
                  placeholder="https://s3.us-east-1.amazonaws.com"
                  :class="inputClass"
                />
              </FormField>
              <FormField :label="t('webui.admin.settings.storage_public_url')" for="st-s3-url">
                <input
                  id="st-s3-url"
                  v-model="form.storage.cloud.url"
                  type="url"
                  placeholder="https://media.example.com"
                  :class="inputClass"
                />
              </FormField>
              <FormField :label="t('webui.admin.settings.storage_visibility')" for="st-s3-visibility">
                <select id="st-s3-visibility" v-model="form.storage.cloud.visibility" :class="selectClass">
                  <option value="public">{{ t('webui.common.public') }}</option>
                  <option value="private">{{ t('webui.common.private') }}</option>
                </select>
              </FormField>
            </div>
            <AdminSwitchRow
              v-model="form.storage.cloud.path_style"
              :label="t('webui.admin.settings.storage_path_style')"
              :hint="t('webui.admin.settings.storage_path_style_hint')"
            />
          </fieldset>
          <AdminSwitchRow
            v-model="form.storage.enforce_limit"
            :label="t('webui.admin.settings.storage_enforce')"
            :hint="t('webui.admin.settings.storage_enforce_hint')"
          >
            <label v-if="form.storage.enforce_limit" class="mt-2 flex items-center gap-2 text-small font-semibold">
              {{ t('webui.admin.settings.storage_limit') }}
              <input
                v-model.number="storageGb"
                :aria-label="t('webui.admin.settings.storage_limit_label')"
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
          <h2 id="st-advanced" class="mb-2 text-title">{{ t('webui.admin.settings.section_advanced') }}</h2>
          <AdminSwitchRow
            :model-value="form.advanced.oauth"
            :label="t('webui.admin.settings.oauth')"
            :hint="t('webui.admin.settings.oauth_hint')"
            @update:model-value="setOauth"
          />
          <AdminSwitchRow
            v-model="form.advanced.instagram_import"
            :label="t('webui.admin.settings.instagram_import')"
            :hint="t('webui.admin.settings.instagram_import_hint')"
          />
          <AdminSwitchRow
            v-model="form.advanced.show_custom_css"
            :label="t('webui.admin.settings.custom_css')"
            :hint="t('webui.admin.settings.custom_css_hint')"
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
      <span class="min-w-0 flex-1 text-small font-semibold">
        {{ problems[0] ?? t('webui.admin.settings.unsaved') }}
      </span>
      <button type="button" class="h-10 rounded-full px-4 text-small font-semibold" @click="discard">
        {{ t('webui.common.discard') }}
      </button>
      <button
        type="button"
        class="h-10 rounded-full bg-bg px-4 text-small font-semibold text-ink disabled:opacity-40"
        :disabled="problems.length > 0 || save.isPending.value"
        @click="submit"
      >
        {{ save.isPending.value ? t('webui.common.saving') : t('webui.common.save') }}
      </button>
    </div>

    <ConfirmModal
      v-if="leaving"
      :title="t('webui.admin.settings.leave_title')"
      :body="t('webui.admin.settings.leave_body')"
      :confirm-label="t('webui.common.leave')"
      tone="danger"
      @confirm="leave"
      @close="leaving = null"
    />
    <ConfirmModal
      v-if="confirmOauth"
      :title="t('webui.admin.settings.oauth_off_title')"
      :body="t('webui.admin.settings.oauth_off_body')"
      :confirm-label="t('webui.common.turn_off')"
      tone="danger"
      @confirm="((confirmOauth = false), form && (form.advanced.oauth = false))"
      @close="confirmOauth = false"
    />
  </div>
</template>
