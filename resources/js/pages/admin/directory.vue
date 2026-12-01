<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import Avatar from '@/components/Avatar.vue'
import FormField from '@/components/FormField.vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import AdminSwitch from '@/components/admin/AdminSwitch.vue'
import DirectoryPostsModal from '@/components/admin/DirectoryPostsModal.vue'
import TestimonialModal from '@/components/admin/TestimonialModal.vue'
import {
  useDirectory,
  useDirectoryBanner,
  useRemoveDirectoryBanner,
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
import { formatBytes, formatCount, timeAgo } from '@/utils/format'

const STATES: Record<DirectoryState, { label: string; dot: string }> = {
  not_listed: { label: 'Not listed', dot: 'bg-faint' },
  submitted: { label: 'Submitted', dot: 'bg-mute' },
  pending: { label: 'Waiting for approval', dot: 'bg-mute' },
  listed: { label: 'Listed', dot: 'bg-accent' },
  updating: { label: 'Listed, update waiting for approval', dot: 'bg-accent' },
  removing: { label: 'Leaving the directory', dot: 'bg-mute' },
}

const SIGNUPS: Record<DirectorySignups, { label: string; join: string }> = {
  open: { label: 'Open to everyone', join: 'Join' },
  approval: { label: 'Open with approval', join: 'Apply to join' },
  closed: { label: 'Closed for now', join: 'Closed' },
}

const PLEDGE = [
  'No analytics or third party trackers',
  'Data is never sold to third parties',
  'Data is stored securely, following industry standards',
  'Admin accounts are protected with two-factor',
  'Strict support procedures keep accounts safe',
  'At least 6 months notice before shutting down',
]

const BANNER_MAX = 5_000_000

const directory = useDirectory()
const save = useSaveDirectory()
const submit = useSubmitDirectory()
const remove = useRemoveFromDirectory()
const banner = useDirectoryBanner()
const removeBanner = useRemoveDirectoryBanner()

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
const bannerError = ref('')
const choosingPosts = ref(false)
const confirmingRemove = ref(false)
const removeError = ref('')
const testimonial = ref<DirectoryTestimonial | null>(null)
const addingTestimonial = ref(false)
const bannerEl = ref<HTMLInputElement | null>(null)
let noticeTimer: ReturnType<typeof setTimeout> | undefined

const data = computed(() => directory.data.value ?? null)
const options = computed(() => data.value?.options ?? null)
const state = computed(() => (data.value ? STATES[data.value.status.state] : null))
const signups = computed(() => (data.value ? SIGNUPS[data.value.facts.signups] : null))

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
    form.value.show_users ? `${formatCount(d.facts.people)} people` : '',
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
    return data.value?.status.submitted ? 'Syncing' : 'Submitting'
  }
  return data.value?.status.submitted ? 'Sync now' : 'Submit to directory'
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
        showNotice(page.status.submitted ? 'Saved. Sync to send the changes to pixelfed.org.' : 'Listing saved.')
      },
      onError: (error) => {
        saveError.value = getErrorMessage(error, 'The listing could not be saved.')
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
      showNotice(wasSubmitted ? 'Sent to pixelfed.org.' : 'Submitted. pixelfed.org reviews new listings by hand.'),
    onError: (error) => showNotice(getErrorMessage(error, 'The listing could not be sent.')),
  })
}

function leave() {
  removeError.value = ''
  remove.mutate(undefined, {
    onSuccess: () => {
      confirmingRemove.value = false
      showNotice('Removed. pixelfed.org drops the listing the next time it checks.')
    },
    onError: (error) => {
      removeError.value = getErrorMessage(error, 'The listing could not be removed.')
    },
  })
}

function pickBanner(event: Event) {
  const input = event.target as HTMLInputElement
  const file = input.files?.[0]
  input.value = ''
  if (!file) {
    return
  }
  bannerError.value = ''
  if (file.size > BANNER_MAX) {
    bannerError.value = `That image is ${formatBytes(file.size)}. The limit is ${formatBytes(BANNER_MAX)}.`
    return
  }
  banner.mutate(file, {
    onSuccess: () => showNotice('Banner updated.'),
    onError: (error) => {
      bannerError.value = getErrorMessage(error, 'The banner could not be uploaded.')
    },
  })
}

function dropBanner() {
  bannerError.value = ''
  removeBanner.mutate(undefined, {
    onSuccess: () => showNotice('Banner removed.'),
    onError: (error) => {
      bannerError.value = getErrorMessage(error, 'The banner could not be removed.')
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
          Directory
        </h1>
        <p class="text-body-lg text-ink-soft">How {{ appConfig.domain }} appears in the Pixelfed server directory</p>
      </div>
      <template v-if="data && state">
        <span
          class="inline-flex h-10 items-center gap-2 rounded-full bg-tile px-4 text-small font-semibold"
          role="status"
          aria-label="Directory status"
        >
          <span class="size-2 rounded-full" :class="state.dot" aria-hidden="true" />
          {{ state.label }}
          <template v-if="data.status.synced_at && data.status.submitted">
            <span class="font-normal text-mute">· sent {{ timeAgo(data.status.synced_at) }}</span>
          </template>
        </span>
        <button
          type="button"
          :class="primaryButton"
          :disabled="!data.eligible || dirty || submitting"
          :title="dirty ? 'Save your changes first' : !data.eligible ? 'Finish the checklist first' : undefined"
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
      <p class="text-body-lg font-semibold">The directory listing could not be loaded.</p>
      <p class="mt-1 text-body text-mute">{{ getErrorMessage(directory.error.value) }}</p>
      <button type="button" :class="textButton" @click="directory.refetch()">Try again</button>
    </div>

    <div v-else-if="!data" class="flex flex-wrap gap-5" aria-busy="true">
      <div class="h-[520px] flex-[1_1_380px] rounded-[32px] bg-tile" />
      <div class="h-[720px] flex-[2_1_560px] rounded-[32px] bg-tile" />
    </div>

    <div v-else class="flex flex-wrap items-start gap-5">
      <div class="flex min-w-0 flex-[1_1_380px] flex-col gap-3.5">
        <span class="text-small font-semibold text-mute">Preview</span>
        <article
          aria-label="Directory listing preview"
          class="overflow-hidden rounded-[32px] border border-line bg-surface"
        >
          <img v-if="data.banner" :src="data.banner" alt="" class="h-[150px] w-full object-cover" />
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
              {{ form.summary.trim() || 'Your summary shows here.' }}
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
          <h2 id="directory-ready" class="mb-2 text-title">Ready to list</h2>
          <ul class="m-0 flex list-none flex-col p-0" aria-label="Directory checklist">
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
                <span class="sr-only">{{ check.ok ? 'done' : 'needed' }}</span>
              </span>
              <span class="min-w-0 truncate text-right" :class="check.ok ? 'text-mute' : 'text-like'">
                {{ check.value }}
              </span>
            </li>
          </ul>
          <p class="mt-2 text-small text-mute">
            <template v-if="missing.length">
              {{ missing.length === 1 ? 'One thing' : `${missing.length} things` }} left before you can submit.
            </template>
            <template v-else>Everything is ready. Pixelfed {{ data.version }}.</template>
            <template v-if="dirty"> The checklist updates when you save.</template>
          </p>
        </section>
      </div>

      <div class="flex min-w-0 flex-[2_1_560px] flex-col gap-5">
        <section aria-labelledby="directory-listing" class="flex flex-col gap-5 rounded-[32px] bg-tile p-[22px] sm:p-8">
          <h2 id="directory-listing" class="text-title">Listing</h2>
          <form class="flex flex-col gap-5" @submit.prevent="saveListing">
            <FormField
              label="Summary"
              for="directory-summary"
              :count="form.summary.length"
              :max="140"
              :error="summaryValid ? '' : 'Keep it to 140 characters.'"
            >
              <textarea
                id="directory-summary"
                v-model="form.summary"
                rows="3"
                placeholder="What makes this server worth joining, in a sentence or two"
                :class="textareaClass"
                class="resize-y bg-surface"
              />
            </FormField>

            <fieldset class="m-0 flex flex-col gap-2.5 border-0 p-0">
              <legend class="mb-2.5 text-small font-semibold text-mute">
                Topics, pick up to {{ options?.max_topics ?? 3 }}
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
                <label for="directory-language" class="text-small font-semibold text-mute">Languages</label>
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
                      :aria-label="`Remove ${name}`"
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
                  <option value="">Add a language</option>
                  <option v-for="item in unusedLanguages" :key="item.code" :value="item.code">{{ item.name }}</option>
                </select>
              </div>
              <FormField label="Country" for="directory-country">
                <select id="directory-country" v-model="form.location" :class="selectClass" class="bg-surface">
                  <option :value="null">Pick a country</option>
                  <option v-for="country in options?.countries ?? []" :key="country" :value="country">
                    {{ country }}
                  </option>
                </select>
              </FormField>
              <FormField
                label="Contact email"
                for="directory-email"
                :error="emailValid ? '' : 'Enter an email address like admin@example.com.'"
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
              <FormField label="Admin to list" for="directory-admin">
                <select
                  id="directory-admin"
                  v-model="form.admin"
                  :class="selectClass"
                  class="bg-surface"
                  :disabled="!options?.admins.length"
                >
                  <option :value="null">
                    {{ options?.admins.length ? 'Pick an admin' : 'No admin has two-factor on yet' }}
                  </option>
                  <option v-for="admin in options?.admins ?? []" :key="admin.id" :value="admin.id">
                    @{{ admin.username }}
                  </option>
                </select>
              </FormField>
            </div>

            <div class="flex flex-wrap items-center gap-3.5 rounded-[18px] bg-surface px-[18px] py-3.5">
              <img
                v-if="data.banner"
                :src="data.banner"
                alt=""
                class="h-12 w-[88px] shrink-0 rounded-[10px] object-cover"
              />
              <span v-else class="h-12 w-[88px] shrink-0 rounded-[10px] bg-[#9fb4c7]" aria-hidden="true" />
              <span class="flex min-w-[180px] flex-1 flex-col">
                <span class="font-semibold">Banner</span>
                <span class="text-small text-mute">
                  At least 1500 by 500, JPEG or PNG. Also your server's header image.
                </span>
                <span v-if="bannerError" class="text-small text-like" role="alert">{{ bannerError }}</span>
              </span>
              <input ref="bannerEl" type="file" accept="image/jpeg,image/png" class="sr-only" @change="pickBanner" />
              <button
                v-if="data.banner"
                type="button"
                :class="textButton"
                :disabled="removeBanner.isPending.value || banner.isPending.value"
                @click="dropBanner"
              >
                Remove
              </button>
              <button
                type="button"
                class="inline-flex h-10 items-center rounded-full bg-tile px-4 text-small font-semibold disabled:opacity-40"
                :disabled="banner.isPending.value"
                @click="bannerEl?.click()"
              >
                {{ banner.isPending.value ? 'Uploading' : 'Change' }}
              </button>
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
                <span class="font-semibold">Featured posts</span>
                <span class="text-small" :class="posts.length < (options?.min_posts ?? 3) ? 'text-like' : 'text-mute'">
                  {{ posts.length }} picked, {{ options?.min_posts ?? 3 }} to {{ options?.max_posts ?? 12 }} needed
                </span>
              </span>
              <button
                type="button"
                class="inline-flex h-10 items-center rounded-full bg-tile px-4 text-small font-semibold"
                @click="choosingPosts = true"
              >
                Choose posts
              </button>
            </div>

            <div class="flex flex-col">
              <div class="flex items-center gap-3.5 border-t border-line py-3">
                <span class="flex flex-1 flex-col">
                  <span class="font-semibold">Show how many people are here</span>
                  <span class="text-small text-mute">Shown as {{ formatCount(data.facts.people) }} people</span>
                </span>
                <AdminSwitch
                  :checked="form.show_users"
                  label="Show how many people are here"
                  @toggle="form.show_users = !form.show_users"
                />
              </div>
              <div class="flex items-center gap-3.5 border-t border-line py-3">
                <span class="flex flex-1 flex-col">
                  <span class="font-semibold">Show how to join</span>
                  <span class="text-small text-mute">{{ signups?.label }}</span>
                </span>
                <AdminSwitch
                  :checked="form.show_registration"
                  label="Show how to join"
                  @toggle="form.show_registration = !form.show_registration"
                />
              </div>
              <div class="flex flex-col gap-2.5 border-t border-line py-3">
                <span class="font-semibold">Privacy pledge</span>
                <ul class="m-0 flex list-disc flex-col gap-1 pl-5 text-small text-ink-soft">
                  <li v-for="line in PLEDGE" :key="line">{{ line }}</li>
                </ul>
                <span class="text-small text-mute">
                  Third party services like captchas are fine on specific pages, if your privacy policy names them.
                </span>
                <label class="flex items-center gap-3 font-semibold">
                  <input v-model="form.privacy_pledge" type="checkbox" class="size-[18px] accent-ink" />
                  I agree to uphold the privacy pledge
                </label>
              </div>
            </div>

            <div class="flex flex-wrap items-center gap-2.5">
              <button
                type="submit"
                :class="primaryButton"
                :disabled="!dirty || !summaryValid || !emailValid || save.isPending.value"
              >
                {{ save.isPending.value ? 'Saving' : 'Update listing' }}
              </button>
              <button v-if="dirty" type="button" :class="textButton" @click="reset">Undo changes</button>
              <button
                v-if="data.status.submitted"
                type="button"
                :class="textButton"
                class="ml-auto"
                @click="((removeError = ''), (confirmingRemove = true))"
              >
                Remove from directory
              </button>
              <span v-if="saveError" class="basis-full text-small text-like" role="alert">{{ saveError }}</span>
            </div>
          </form>
        </section>

        <section aria-labelledby="directory-testimonials" class="flex flex-col gap-3 rounded-[28px] bg-tile p-[22px]">
          <div class="flex flex-wrap items-center gap-3">
            <div class="flex flex-1 flex-col">
              <h2 id="directory-testimonials" class="text-title">Testimonials</h2>
              <span class="text-small text-mute">
                What people here say about it, up to {{ options?.max_testimonials ?? 10 }}
              </span>
            </div>
            <button
              type="button"
              :class="secondaryButton"
              :disabled="data.testimonials.length >= (options?.max_testimonials ?? 10)"
              @click="addingTestimonial = true"
            >
              Add a testimonial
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
                :aria-label="`Edit testimonial from @${item.username}`"
                @click="testimonial = item"
              >
                Edit
              </button>
            </li>
          </ul>
          <p v-else class="m-0 border-t border-line pt-3 text-small text-mute">
            None yet. A few words from people here help others decide to join.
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
      title="Remove from the directory"
      body="pixelfed.org stops getting your listing and drops it the next time it checks. Your listing details stay here, so you can submit again later."
      confirm-label="Remove"
      pending-label="Removing"
      tone="danger"
      :pending="remove.isPending.value"
      :error="removeError"
      @confirm="leave"
      @close="confirmingRemove = false"
    />
  </div>
</template>
