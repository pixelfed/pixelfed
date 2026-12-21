<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { RouterLink } from 'vue-router'
import Avatar from '@/components/Avatar.vue'
import FormField from '@/components/FormField.vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import AdminSwitch from '@/components/admin/AdminSwitch.vue'
import DirectoryPostsModal from '@/components/admin/DirectoryPostsModal.vue'
import TestimonialModal from '@/components/admin/TestimonialModal.vue'
import { useAdminSession } from '@/composables/useAdmin'
import {
  useDirectory,
  useRemoveFromDirectory,
  useSaveDirectory,
  useSubmitDirectory,
} from '@/composables/useAdminFederation'
import { appConfig } from '@/lib/config'
import { getErrorMessage } from '@/lib/http'
import type {
  DirectoryListing,
  DirectoryPost,
  DirectorySignups,
  DirectoryState,
  DirectoryTestimonial,
} from '@/types/admin'
import { inputClass, primaryButton, secondaryButton, selectClass, textareaClass, textButton } from '@/utils/form'
import { formatCount, timeAgo } from '@/utils/format'
const { t } = useI18n()

const STATES = computed<Record<DirectoryState, { label: string; dot: string }>>(() => ({
  not_listed: { label: t('webui.admin.directory.status_not_listed'), dot: 'bg-faint' },
  submitted: { label: t('webui.admin.directory.status_submitted'), dot: 'bg-mute' },
  pending: { label: t('webui.common.waiting_for_approval'), dot: 'bg-mute' },
  listed: { label: t('webui.admin.directory.status_listed'), dot: 'bg-accent' },
  updating: { label: t('webui.admin.directory.status_updating'), dot: 'bg-accent' },
  removing: { label: t('webui.admin.directory.status_removing'), dot: 'bg-mute' },
}))

const SIGNUPS = computed<Record<DirectorySignups, { label: string; join: string }>>(() => ({
  open: { label: t('webui.admin.directory.signup_open'), join: t('webui.admin.directory.join_open') },
  approval: { label: t('webui.admin.directory.signup_approval'), join: t('webui.admin.directory.join_approval') },
  closed: { label: t('webui.admin.directory.signup_closed'), join: t('webui.admin.directory.join_closed') },
}))

const PLEDGE = computed(() => [
  t('webui.admin.directory.pledge_analytics'),
  t('webui.admin.directory.pledge_sold'),
  t('webui.admin.directory.pledge_stored'),
  t('webui.admin.directory.pledge_two_factor'),
  t('webui.admin.directory.pledge_support'),
  t('webui.admin.directory.pledge_notice'),
])

const directory = useDirectory()
const save = useSaveDirectory()
const submit = useSubmitDirectory()
const remove = useRemoveFromDirectory()
const { can } = useAdminSession()

const empty: DirectoryListing = {
  summary: '',
  topics: [],
  languages: [],
  location: null,
  contact_email: null,
  admin: null,
  privacy_pledge: false,
  show_users: true,
  show_registration: true,
  posts: [],
}

const form = ref<DirectoryListing>({ ...empty })
const posts = ref<DirectoryPost[]>([])
const notice = ref('')
const saveError = ref('')
const brokenBanner = ref<string | null>(null)
const choosingPosts = ref(false)
const confirmingRemove = ref(false)
const removeError = ref('')
const testimonial = ref<DirectoryTestimonial | null>(null)
const addingTestimonial = ref(false)
let noticeTimer: ReturnType<typeof setTimeout> | undefined

const data = computed(() => directory.data.value ?? null)
const options = computed(() => data.value?.options ?? null)
const banner = computed(() =>
  data.value?.banner && data.value.banner !== brokenBanner.value ? data.value.banner : null,
)
const state = computed(() => (data.value ? STATES.value[data.value.status.state] : null))
const signups = computed(() => (data.value ? SIGNUPS.value[data.value.facts.signups] : null))

const languageNames = computed(() => {
  const all = options.value?.languages ?? []
  return form.value.languages.map((code) => all.find((item) => item.code === code)?.name ?? code)
})

const unusedLanguages = computed(() =>
  (options.value?.languages ?? []).filter((item) => !form.value.languages.includes(item.code)),
)

const facts = computed(() => {
  const d = data.value
  if (!d) {
    return ''
  }
  return [
    form.value.show_users ? t('webui.admin.directory.facts_people', { count: formatCount(d.facts.people) }) : '',
    form.value.show_registration && signups.value ? signups.value.label : '',
    languageNames.value.join(', '),
  ]
    .filter(Boolean)
    .join(' · ')
})

const dirty = computed(() => {
  const d = data.value
  if (!d) {
    return false
  }
  const current = {
    ...form.value,
    summary: form.value.summary.trim(),
    contact_email: form.value.contact_email?.trim() || null,
    posts: posts.value.map((post) => post.id),
  }
  return JSON.stringify(current) !== JSON.stringify(d.listing)
})

const summaryValid = computed(() => form.value.summary.length <= 140)
const emailValid = computed(
  () => !form.value.contact_email || /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(form.value.contact_email),
)
const submitting = computed(() => submit.isPending.value)
const primaryLabel = computed(() => {
  if (submitting.value) {
    return data.value?.status.submitted ? t('webui.admin.directory.syncing') : t('webui.admin.directory.submitting')
  }
  return data.value?.status.submitted ? t('webui.admin.directory.sync_now') : t('webui.admin.directory.submit')
})
const missing = computed(() => data.value?.checks.filter((check) => !check.ok) ?? [])

function reset() {
  const d = data.value
  if (!d) {
    return
  }
  form.value = { ...d.listing, topics: [...d.listing.topics], languages: [...d.listing.languages] }
  posts.value = [...d.posts]
}

function showNotice(message: string) {
  notice.value = message
  clearTimeout(noticeTimer)
  noticeTimer = setTimeout(() => (notice.value = ''), 6000)
}

function toggleTopic(topic: string) {
  const topics = form.value.topics
  if (topics.includes(topic)) {
    form.value.topics = topics.filter((item) => item !== topic)
  } else if (topics.length < (options.value?.max_topics ?? 3)) {
    form.value.topics = [...topics, topic]
  }
}

function addLanguage(event: Event) {
  const select = event.target as HTMLSelectElement
  const code = select.value
  select.value = ''
  if (
    code &&
    !form.value.languages.includes(code) &&
    form.value.languages.length < (options.value?.max_languages ?? 3)
  ) {
    form.value.languages = [...form.value.languages, code]
  }
}

function removeLanguage(code: string) {
  form.value.languages = form.value.languages.filter((item) => item !== code)
}

function savePosts(picked: DirectoryPost[]) {
  posts.value = picked
  choosingPosts.value = false
}

function saveListing() {
  if (!dirty.value || !summaryValid.value || !emailValid.value || save.isPending.value) {
    return
  }
  saveError.value = ''
  save.mutate(
    {
      ...form.value,
      summary: form.value.summary.trim(),
      contact_email: form.value.contact_email?.trim() || null,
      posts: posts.value.map((post) => post.id),
    },
    {
      onSuccess: (page) => {
        reset()
        showNotice(
          page.status.submitted
            ? t('webui.admin.directory.notice_saved_synced')
            : t('webui.admin.directory.notice_saved'),
        )
      },
      onError: (error) => {
        saveError.value = getErrorMessage(error, t('webui.admin.directory.save_failed'))
      },
    },
  )
}

function send() {
  if (!data.value?.eligible || dirty.value || submitting.value) {
    return
  }
  const wasSubmitted = data.value.status.submitted
  submit.mutate(undefined, {
    onSuccess: () =>
      showNotice(wasSubmitted ? t('webui.admin.directory.notice_sent') : t('webui.admin.directory.notice_submitted')),
    onError: (error) => showNotice(getErrorMessage(error, t('webui.admin.directory.send_failed'))),
  })
}

function leave() {
  removeError.value = ''
  remove.mutate(undefined, {
    onSuccess: () => {
      confirmingRemove.value = false
      showNotice(t('webui.admin.directory.notice_removed'))
    },
    onError: (error) => {
      removeError.value = getErrorMessage(error, t('webui.admin.directory.remove_failed'))
    },
  })
}

function testimonialSaved(message: string) {
  testimonial.value = null
  addingTestimonial.value = false
  showNotice(message)
}

watch(
  data,
  (value, previous) => {
    if (value && (!previous || !dirty.value)) {
      reset()
    }
  },
  { immediate: true },
)

watch(
  form,
  () => {
    saveError.value = ''
  },
  { deep: true },
)

onBeforeUnmount(() => clearTimeout(noticeTimer))
</script>

<template>
  <div class="mx-auto flex w-full max-w-[1320px] flex-col gap-6">
    <div class="flex flex-wrap items-end gap-x-6 gap-y-4">
      <div class="flex flex-[1_1_420px] flex-col gap-2">
        <h1 class="font-display text-[44px] leading-none font-extrabold tracking-[-0.05em] sm:text-[56px]">
          {{ t('webui.admin.directory.title') }}
        </h1>
        <p class="text-body-lg text-ink-soft">
          {{ t('webui.admin.directory.subtitle', { domain: appConfig.domain }) }}
        </p>
      </div>
      <template v-if="data && state">
        <span
          class="inline-flex h-10 items-center gap-2 rounded-full bg-tile px-4 text-small font-semibold"
          role="status"
          :aria-label="t('webui.admin.directory.status_label')"
        >
          <span class="size-2 rounded-full" :class="state.dot" aria-hidden="true" />
          {{ state.label }}
          <template v-if="data.status.synced_at && data.status.submitted">
            <span class="font-normal text-mute">
              {{ t('webui.admin.directory.sent_ago', { time: timeAgo(data.status.synced_at) }) }}
            </span>
          </template>
        </span>
        <button
          type="button"
          :class="primaryButton"
          :disabled="!data.eligible || dirty || submitting"
          :title="
            dirty
              ? t('webui.admin.directory.send_blocked_dirty')
              : !data.eligible
                ? t('webui.admin.directory.send_blocked_checklist')
                : undefined
          "
          @click="send"
        >
          {{ primaryLabel }}
        </button>
      </template>
    </div>

    <p
      v-if="notice"
      role="status"
      class="inline-flex min-h-10 items-center self-start rounded-full bg-tile px-4 py-2 text-body font-semibold"
    >
      {{ notice }}
    </p>

    <div v-if="directory.isError.value && !data" class="rounded-[32px] bg-tile p-8">
      <p class="text-body-lg font-semibold">{{ t('webui.admin.directory.load_failed') }}</p>
      <p class="mt-1 text-body text-mute">{{ getErrorMessage(directory.error.value) }}</p>
      <button type="button" :class="textButton" @click="directory.refetch()">{{ t('webui.common.try_again') }}</button>
    </div>

    <div v-else-if="!data" class="flex flex-wrap gap-5" aria-busy="true">
      <div class="h-[520px] flex-[1_1_380px] rounded-[32px] bg-tile" />
      <div class="h-[720px] flex-[2_1_560px] rounded-[32px] bg-tile" />
    </div>

    <div v-else class="flex flex-wrap items-start gap-5">
      <div class="flex min-w-0 flex-[1_1_380px] flex-col gap-3.5">
        <span class="text-small font-semibold text-mute">{{ t('webui.common.preview') }}</span>
        <article
          :aria-label="t('webui.admin.directory.preview_label')"
          class="overflow-hidden rounded-[32px] border border-line bg-surface"
        >
          <img
            v-if="banner"
            :src="banner"
            alt=""
            class="h-[150px] w-full object-cover"
            @error="brokenBanner = banner"
          />
          <div v-else class="h-[150px] bg-[#9fb4c7]" />
          <div class="flex flex-col gap-3 px-6 pb-6">
            <span
              class="-mt-8 flex size-16 items-center justify-center rounded-full border-4 border-surface bg-ink font-display text-[28px] font-extrabold text-bg"
              aria-hidden="true"
            >
              {{ data.domain.charAt(0).toUpperCase() }}
            </span>
            <div class="flex flex-col gap-0.5">
              <span class="font-display text-[28px] leading-tight font-extrabold tracking-[-0.04em] break-all">
                {{ data.domain }}
              </span>
              <span v-if="facts" class="text-small text-mute">{{ facts }}</span>
            </div>
            <p class="m-0 text-ink-soft">
              {{ form.summary.trim() || t('webui.admin.directory.summary_placeholder_text') }}
            </p>
            <div v-if="form.topics.length" class="flex flex-wrap gap-1.5">
              <span
                v-for="topic in form.topics"
                :key="topic"
                class="inline-flex h-7 items-center rounded-full bg-tile px-3 text-caption font-semibold"
              >
                {{ topic }}
              </span>
            </div>
            <div v-if="posts.length" class="grid grid-cols-3 gap-1.5">
              <img
                v-for="post in posts.slice(0, 3)"
                :key="post.id"
                :src="post.preview ?? undefined"
                alt=""
                class="aspect-square w-full rounded-[12px] object-cover"
              />
            </div>
            <span
              class="inline-flex h-10 items-center self-start rounded-full bg-ink px-5 text-small font-semibold text-bg"
            >
              {{ signups?.join }}
            </span>
          </div>
        </article>

        <section aria-labelledby="directory-ready" class="flex flex-col rounded-[28px] bg-tile p-[22px]">
          <h2 id="directory-ready" class="mb-2 text-title">{{ t('webui.admin.directory.ready_title') }}</h2>
          <ul class="m-0 flex list-none flex-col p-0" :aria-label="t('webui.admin.directory.checklist_label')">
            <li
              v-for="check in data.checks"
              :key="check.key"
              class="flex items-center gap-3 border-t border-line py-2.5 text-[14px]"
            >
              <svg v-if="check.ok" width="20" height="20" viewBox="0 0 24 24" aria-hidden="true" class="shrink-0">
                <circle cx="12" cy="12" r="10" class="fill-ink" />
                <path
                  d="M7.5 12.5l3 3 6-6.5"
                  fill="none"
                  class="stroke-bg"
                  stroke-width="2.2"
                  stroke-linecap="round"
                  stroke-linejoin="round"
                />
              </svg>
              <svg v-else width="20" height="20" viewBox="0 0 24 24" aria-hidden="true" class="shrink-0">
                <circle cx="12" cy="12" r="9.2" fill="none" class="stroke-like" stroke-width="1.8" />
                <path d="M12 7.5v5.5M12 16.2v.3" class="stroke-like" stroke-width="2" stroke-linecap="round" />
              </svg>
              <span class="flex-1 font-semibold">
                {{ check.label }}
                <span class="sr-only">
                  {{ check.ok ? t('webui.admin.directory.check_done') : t('webui.admin.directory.check_needed') }}
                </span>
              </span>
              <span class="min-w-0 truncate text-right" :class="check.ok ? 'text-mute' : 'text-like'">
                {{ check.value }}
              </span>
            </li>
          </ul>
          <p class="mt-2 text-small text-mute">
            <template v-if="missing.length">
              {{ t('webui.admin.directory.left_count', { count: missing.length }, missing.length) }}
            </template>
            <template v-else>{{ t('webui.admin.directory.ready_body', { version: data.version }) }}</template>
            <template v-if="dirty">{{ t('webui.admin.directory.checklist_dirty') }}</template>
          </p>
        </section>
      </div>

      <div class="flex min-w-0 flex-[2_1_560px] flex-col gap-5">
        <section aria-labelledby="directory-listing" class="flex flex-col gap-5 rounded-[32px] bg-tile p-[22px] sm:p-8">
          <h2 id="directory-listing" class="text-title">{{ t('webui.admin.directory.listing_title') }}</h2>
          <form class="flex flex-col gap-5" @submit.prevent="saveListing">
            <FormField
              :label="t('webui.admin.directory.summary_label')"
              for="directory-summary"
              :count="form.summary.length"
              :max="140"
              :error="summaryValid ? '' : t('webui.admin.directory.summary_error')"
            >
              <textarea
                id="directory-summary"
                v-model="form.summary"
                rows="3"
                :placeholder="t('webui.admin.directory.summary_placeholder')"
                :class="textareaClass"
                class="resize-y bg-surface"
              />
            </FormField>

            <fieldset class="m-0 flex flex-col gap-2.5 border-0 p-0">
              <legend class="mb-2.5 text-small font-semibold text-mute">
                {{ t('webui.admin.directory.topics_legend', { count: options?.max_topics ?? 3 }) }}
              </legend>
              <div class="flex flex-wrap gap-1.5">
                <button
                  v-for="topic in options?.topics ?? []"
                  :key="topic"
                  type="button"
                  :aria-pressed="form.topics.includes(topic)"
                  :disabled="!form.topics.includes(topic) && form.topics.length >= (options?.max_topics ?? 3)"
                  class="inline-flex h-[38px] items-center rounded-full px-4 text-small font-semibold disabled:opacity-40"
                  :class="
                    form.topics.includes(topic) ? 'bg-ink text-bg' : 'border border-edge bg-surface text-ink-soft'
                  "
                  @click="toggleTopic(topic)"
                >
                  {{ topic }}
                </button>
              </div>
            </fieldset>

            <div class="grid gap-3.5 sm:grid-cols-2">
              <div class="flex flex-col gap-1.5">
                <label for="directory-language" class="text-small font-semibold text-mute">
                  {{ t('webui.admin.directory.languages_label') }}
                </label>
                <div class="flex flex-wrap gap-1.5">
                  <span
                    v-for="(name, index) in languageNames"
                    :key="form.languages[index]"
                    class="inline-flex h-9 items-center gap-1 rounded-full bg-surface pr-1 pl-3 text-small font-semibold"
                  >
                    {{ name }}
                    <button
                      type="button"
                      class="flex size-7 items-center justify-center rounded-full text-mute hover:bg-tile"
                      :aria-label="t('webui.admin.directory.remove_language', { name })"
                      @click="removeLanguage(form.languages[index])"
                    >
                      ×
                    </button>
                  </span>
                </div>
                <select
                  v-if="form.languages.length < (options?.max_languages ?? 3)"
                  id="directory-language"
                  :class="selectClass"
                  class="bg-surface"
                  @change="addLanguage"
                >
                  <option value="">{{ t('webui.admin.directory.add_language') }}</option>
                  <option v-for="item in unusedLanguages" :key="item.code" :value="item.code">{{ item.name }}</option>
                </select>
              </div>
              <FormField :label="t('webui.common.country')" for="directory-country">
                <select id="directory-country" v-model="form.location" :class="selectClass" class="bg-surface">
                  <option :value="null">{{ t('webui.admin.directory.pick_country') }}</option>
                  <option v-for="country in options?.countries ?? []" :key="country" :value="country">
                    {{ country }}
                  </option>
                </select>
              </FormField>
              <FormField
                :label="t('webui.admin.directory.contact_email')"
                for="directory-email"
                :error="emailValid ? '' : t('webui.admin.directory.email_error')"
              >
                <input
                  id="directory-email"
                  v-model="form.contact_email"
                  type="email"
                  autocomplete="off"
                  placeholder="admin@example.com"
                  :class="inputClass"
                  class="bg-surface"
                />
              </FormField>
              <FormField :label="t('webui.admin.directory.admin_label')" for="directory-admin">
                <select
                  id="directory-admin"
                  v-model="form.admin"
                  :class="selectClass"
                  class="bg-surface"
                  :disabled="!options?.admins.length"
                >
                  <option :value="null">
                    {{
                      options?.admins.length
                        ? t('webui.admin.directory.pick_admin')
                        : t('webui.admin.directory.no_admin')
                    }}
                  </option>
                  <option v-for="admin in options?.admins ?? []" :key="admin.id" :value="admin.id">
                    @{{ admin.username }}
                  </option>
                </select>
              </FormField>
            </div>

            <div class="flex flex-wrap items-center gap-3.5 rounded-[18px] bg-surface px-[18px] py-3.5">
              <img
                v-if="banner"
                :src="banner"
                alt=""
                class="h-12 w-[88px] shrink-0 rounded-[10px] object-cover"
                @error="brokenBanner = banner"
              />
              <span v-else class="h-12 w-[88px] shrink-0 rounded-[10px] bg-[#9fb4c7]" aria-hidden="true" />
              <span class="flex min-w-[180px] flex-1 flex-col">
                <span class="font-semibold">{{ t('webui.admin.directory.banner_label') }}</span>
                <span class="text-small text-mute">
                  {{ data.banner ? t('webui.admin.directory.banner_has') : t('webui.admin.directory.banner_none') }}
                </span>
              </span>
              <RouterLink
                v-if="can('settings')"
                :to="{ name: 'adminSettings', query: { section: 'appearance' } }"
                class="inline-flex h-10 items-center rounded-full bg-tile px-4 text-small font-semibold"
              >
                {{ t('webui.admin.directory.open_settings') }}
              </RouterLink>
            </div>

            <div class="flex flex-wrap items-center gap-3.5 rounded-[18px] bg-surface px-[18px] py-3.5">
              <div class="flex shrink-0 -space-x-2">
                <img
                  v-for="post in posts.slice(0, 4)"
                  :key="post.id"
                  :src="post.preview ?? undefined"
                  alt=""
                  class="size-12 rounded-[10px] border-2 border-surface object-cover"
                />
                <span v-if="!posts.length" class="size-12 rounded-[10px] bg-tile" aria-hidden="true" />
              </div>
              <span class="flex min-w-[180px] flex-1 flex-col">
                <span class="font-semibold">{{ t('webui.admin.directory.featured_title') }}</span>
                <span class="text-small" :class="posts.length < (options?.min_posts ?? 3) ? 'text-like' : 'text-mute'">
                  {{
                    t('webui.admin.directory.featured_status', {
                      count: posts.length,
                      min: options?.min_posts ?? 3,
                      max: options?.max_posts ?? 12,
                    })
                  }}
                </span>
              </span>
              <button
                type="button"
                class="inline-flex h-10 items-center rounded-full bg-tile px-4 text-small font-semibold"
                @click="choosingPosts = true"
              >
                {{ t('webui.admin.directory.choose_posts') }}
              </button>
            </div>

            <div class="flex flex-col">
              <div class="flex items-center gap-3.5 border-t border-line py-3">
                <span class="flex flex-1 flex-col">
                  <span class="font-semibold">{{ t('webui.admin.directory.show_users') }}</span>
                  <span class="text-small text-mute">
                    {{ t('webui.admin.directory.show_users_hint', { count: formatCount(data.facts.people) }) }}
                  </span>
                </span>
                <AdminSwitch
                  :checked="form.show_users"
                  :label="t('webui.admin.directory.show_users')"
                  @toggle="form.show_users = !form.show_users"
                />
              </div>
              <div class="flex items-center gap-3.5 border-t border-line py-3">
                <span class="flex flex-1 flex-col">
                  <span class="font-semibold">{{ t('webui.admin.directory.show_registration') }}</span>
                  <span class="text-small text-mute">{{ signups?.label }}</span>
                </span>
                <AdminSwitch
                  :checked="form.show_registration"
                  :label="t('webui.admin.directory.show_registration')"
                  @toggle="form.show_registration = !form.show_registration"
                />
              </div>
              <div class="flex flex-col gap-2.5 border-t border-line py-3">
                <span class="font-semibold">{{ t('webui.admin.directory.pledge_title') }}</span>
                <ul class="m-0 flex list-disc flex-col gap-1 pl-5 text-small text-ink-soft">
                  <li v-for="line in PLEDGE" :key="line">{{ line }}</li>
                </ul>
                <span class="text-small text-mute">
                  {{ t('webui.admin.directory.pledge_note') }}
                </span>
                <label class="flex items-center gap-3 font-semibold">
                  <input v-model="form.privacy_pledge" type="checkbox" class="size-[18px] accent-ink" />
                  {{ t('webui.admin.directory.pledge_agree') }}
                </label>
              </div>
            </div>

            <div class="flex flex-wrap items-center gap-2.5">
              <button
                type="submit"
                :class="primaryButton"
                :disabled="!dirty || !summaryValid || !emailValid || save.isPending.value"
              >
                {{ save.isPending.value ? t('webui.common.saving') : t('webui.admin.directory.update_listing') }}
              </button>
              <button v-if="dirty" type="button" :class="textButton" @click="reset">
                {{ t('webui.admin.directory.undo_changes') }}
              </button>
              <button
                v-if="data.status.submitted"
                type="button"
                :class="textButton"
                class="ml-auto"
                @click="((removeError = ''), (confirmingRemove = true))"
              >
                {{ t('webui.admin.directory.remove_listing') }}
              </button>
              <span v-if="saveError" class="basis-full text-small text-like" role="alert">{{ saveError }}</span>
            </div>
          </form>
        </section>

        <section aria-labelledby="directory-testimonials" class="flex flex-col gap-3 rounded-[28px] bg-tile p-[22px]">
          <div class="flex flex-wrap items-center gap-3">
            <div class="flex flex-1 flex-col">
              <h2 id="directory-testimonials" class="text-title">
                {{ t('webui.admin.directory.testimonials_title') }}
              </h2>
              <span class="text-small text-mute">
                {{ t('webui.admin.directory.testimonials_hint', { count: options?.max_testimonials ?? 10 }) }}
              </span>
            </div>
            <button
              type="button"
              :class="secondaryButton"
              :disabled="data.testimonials.length >= (options?.max_testimonials ?? 10)"
              @click="addingTestimonial = true"
            >
              {{ t('webui.admin.directory.add_testimonial') }}
            </button>
          </div>
          <ul v-if="data.testimonials.length" class="m-0 flex list-none flex-col p-0">
            <li
              v-for="item in data.testimonials"
              :key="item.profile_id"
              class="flex items-start gap-3 border-t border-line py-3"
            >
              <Avatar :src="item.avatar" :name="item.username" :size="36" />
              <span class="flex min-w-0 flex-1 flex-col gap-0.5">
                <span class="truncate text-small font-semibold">@{{ item.username }}</span>
                <span class="text-small text-ink-soft">{{ item.body }}</span>
              </span>
              <button
                type="button"
                :class="textButton"
                :aria-label="t('webui.admin.directory.edit_testimonial', { name: item.username })"
                @click="testimonial = item"
              >
                {{ t('webui.common.edit') }}
              </button>
            </li>
          </ul>
          <p v-else class="m-0 border-t border-line pt-3 text-small text-mute">
            {{ t('webui.admin.directory.testimonials_empty') }}
          </p>
        </section>
      </div>
    </div>

    <DirectoryPostsModal
      v-if="choosingPosts && options"
      :selected="posts"
      :min="options.min_posts"
      :max="options.max_posts"
      @done="savePosts"
      @close="choosingPosts = false"
    />
    <TestimonialModal
      v-if="addingTestimonial || testimonial"
      :testimonial="testimonial"
      @saved="testimonialSaved"
      @close="((addingTestimonial = false), (testimonial = null))"
    />
    <ConfirmModal
      v-if="confirmingRemove"
      :title="t('webui.admin.directory.remove_title')"
      :body="t('webui.admin.directory.remove_body')"
      :confirm-label="t('webui.common.remove')"
      :pending-label="t('webui.common.removing')"
      tone="danger"
      :pending="remove.isPending.value"
      :error="removeError"
      @confirm="leave"
      @close="confirmingRemove = false"
    />
  </div>
</template>
