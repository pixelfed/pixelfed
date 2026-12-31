<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch, type Component, type Ref } from 'vue'
import {
  onBeforeRouteLeave,
  onBeforeRouteUpdate,
  RouterLink,
  useRoute,
  useRouter,
  type RouteLocationNormalized,
} from 'vue-router'
import AdvancedSettings from '@/components/admin/settings/AdvancedSettings.vue'
import AppearanceSettings from '@/components/admin/settings/AppearanceSettings.vue'
import BrandingSettings from '@/components/admin/settings/BrandingSettings.vue'
import EmailSettings from '@/components/admin/settings/EmailSettings.vue'
import FederationSettings from '@/components/admin/settings/FederationSettings.vue'
import GeneralSettings from '@/components/admin/settings/GeneralSettings.vue'
import LandingSettings from '@/components/admin/settings/LandingSettings.vue'
import MediaSettings from '@/components/admin/settings/MediaSettings.vue'
import ModerationSettings from '@/components/admin/settings/ModerationSettings.vue'
import RegistrationSettings from '@/components/admin/settings/RegistrationSettings.vue'
import StorageSettings from '@/components/admin/settings/StorageSettings.vue'
import AppIcon from '@/components/AppIcon.vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import { useSaveSettings, useSettings } from '@/composables/useAdminServer'
import { useDocumentTitle } from '@/composables/useDocumentTitle'
import { inRange, provideSettingsForm, type SettingsForm } from '@/composables/useSettingsForm'
import { appConfig } from '@/lib/config'
import { getErrorMessage } from '@/lib/http'
import type { AdminSettings, SettingsSection, SettingsUpdate } from '@/types/admin'
import { SETTINGS_SECTIONS } from '@/utils/admin'
import { primaryButton, secondaryButton, textButton } from '@/utils/form'

const PAGES: Record<SettingsSection, Component> = {
  general: GeneralSettings,
  landing: LandingSettings,
  branding: BrandingSettings,
  appearance: AppearanceSettings,
  registration: RegistrationSettings,
  media: MediaSettings,
  federation: FederationSettings,
  moderation: ModerationSettings,
  email: EmailSettings,
  storage: StorageSettings,
  advanced: AdvancedSettings,
}

const route = useRoute()
const router = useRouter()
const settings = useSettings()
const save = useSaveSettings()

const form = ref<SettingsForm | null>(null)
const base = ref<SettingsForm | null>(null)
const saveError = ref('')
const notice = ref('')
const leaving = ref<string | null>(null)
let noticeTimer: ReturnType<typeof setTimeout> | undefined

const data = computed(() => settings.data.value ?? null)
const options = computed(() => data.value?.options ?? null)
const section = computed(() => SETTINGS_SECTIONS.find((item) => item.key === route.params.section))
const current = computed(() => section.value ?? SETTINGS_SECTIONS[0])

useDocumentTitle(() => (section.value ? `${section.value.label} settings` : 'Settings'))

provideSettingsForm({
  form: form as Ref<SettingsForm>,
  base: base as Ref<SettingsForm>,
  data: data as Ref<AdminSettings>,
  options: options as Ref<AdminSettings['options']>,
  showNotice,
})

function clone<T>(value: T): T {
  return JSON.parse(JSON.stringify(value)) as T
}

function pick(value: AdminSettings): SettingsForm {
  const {
    general,
    branding,
    appearance,
    landing,
    registration,
    media,
    federation,
    moderation,
    emails,
    storage,
    advanced,
  } = value
  return clone({
    general,
    branding,
    appearance,
    landing,
    registration,
    media,
    federation,
    moderation,
    emails,
    storage,
    advanced,
  })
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
    'branding',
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
  if (f.storage.source !== b.storage.source) {
    storage.source = f.storage.source
  } else if (JSON.stringify(f.storage.cloud) !== JSON.stringify(b.storage.cloud)) {
    storage.cloud = clone(f.storage.cloud)
  }
  if (Object.keys(storage).length) {
    out.storage = storage
  }
  return out
})

const dirty = computed(() => Object.keys(changes.value).length > 0)

const isPixelfed = computed(() => {
  const look = form.value?.branding
  return look?.logo === 'mark' && look.color === '#111113' && look.level === 'buttons'
})

function resetBranding() {
  if (form.value) {
    Object.assign(form.value.branding, { logo: 'mark', color: '#111113', level: 'buttons' })
  }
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

function beforeUnload(event: BeforeUnloadEvent) {
  if (dirty.value) {
    event.preventDefault()
  }
}

function guard(to: RouteLocationNormalized) {
  if (dirty.value && to.path !== route.path) {
    leaving.value = to.fullPath
    return false
  }
  return true
}

function leave() {
  const target = leaving.value
  leaving.value = null
  discard()
  if (target) {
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
watch(current, () => (notice.value = ''))

onBeforeRouteLeave(guard)
onBeforeRouteUpdate(guard)

onMounted(() => window.addEventListener('beforeunload', beforeUnload))

onBeforeUnmount(() => {
  window.removeEventListener('beforeunload', beforeUnload)
  clearTimeout(noticeTimer)
})
</script>

<template>
  <div class="mx-auto flex w-full max-w-[1320px] items-start gap-6">
    <nav
      aria-label="Settings"
      class="w-full shrink-0 flex-col gap-0.5 lg:sticky lg:top-8 lg:flex lg:w-[200px]"
      :class="section ? 'hidden' : 'flex'"
    >
      <p
        class="mb-3 font-display text-[44px] leading-none font-extrabold tracking-[-0.05em] lg:px-3.5 lg:text-title lg:font-bold"
      >
        Settings
      </p>
      <div class="flex flex-col max-lg:rounded-[28px] max-lg:bg-tile max-lg:px-[18px] max-lg:py-1 lg:gap-0.5">
        <RouterLink
          v-for="item in SETTINGS_SECTIONS"
          :key="item.key"
          :to="{ name: 'adminSettings', params: { section: item.key } }"
          :aria-current="current.key === item.key ? 'page' : undefined"
          class="flex min-h-14 items-center justify-between text-[16px] font-semibold max-lg:border-b max-lg:border-line max-lg:last:border-0 lg:min-h-[42px] lg:rounded-[14px] lg:px-3.5 lg:text-[15px]"
          :class="current.key === item.key ? 'lg:bg-tile' : 'lg:text-ink-soft lg:hover:bg-tile'"
        >
          {{ item.label }}
          <AppIcon name="chevron-forward" :size="16" class="text-mute lg:hidden" />
        </RouterLink>
      </div>
    </nav>

    <div class="min-w-0 flex-1 flex-col gap-5 lg:flex" :class="section ? 'flex' : 'hidden'">
      <div class="-mx-1 flex flex-wrap items-end gap-x-6 gap-y-4 bg-bg px-1 pb-1 sm:sticky sm:top-0 sm:z-20 sm:py-2">
        <div class="flex flex-[1_1_320px] flex-col gap-2">
          <div class="flex items-center gap-1">
            <RouterLink
              :to="{ name: 'adminSettings' }"
              aria-label="Back to settings"
              class="-ml-3 flex size-touch shrink-0 items-center justify-center rounded-full hover:bg-tile lg:hidden"
            >
              <AppIcon name="chevron-back" :size="26" />
            </RouterLink>
            <h1
              id="settings-title"
              class="font-display text-[34px] leading-none font-extrabold tracking-[-0.05em] sm:text-[48px]"
            >
              {{ current.label }}
            </h1>
          </div>
          <p class="text-body-lg text-ink-soft">{{ current.hint(appConfig.domain) }}</p>
        </div>
        <div class="flex flex-wrap items-center gap-2.5 max-sm:hidden">
          <button
            v-if="current.key === 'branding' && form && !isPixelfed"
            type="button"
            class="inline-flex h-touch items-center rounded-full bg-tile px-[18px] text-[15px] font-semibold hover:bg-hover"
            @click="resetBranding"
          >
            Reset to Pixelfed
          </button>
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
      <div v-else-if="!form || !data || !options" class="h-[360px] rounded-[28px] bg-tile" aria-busy="true" />
      <component :is="PAGES[current.key]" v-else :key="current.key" />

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
    </div>

    <ConfirmModal
      v-if="leaving"
      title="Leave without saving"
      body="Your changes on this page are not saved yet."
      confirm-label="Leave"
      tone="danger"
      @confirm="leave"
      @close="leaving = null"
    />
  </div>
</template>
