<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import { onBeforeRouteLeave, useRoute, useRouter, type RouteLocationRaw } from 'vue-router'
import AnnouncementCard from '@/components/AnnouncementCard.vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import AdminSwitchRow from '@/components/admin/AdminSwitchRow.vue'
import RichTextEditor from '@/components/admin/RichTextEditor.vue'
import {
  useDeleteNewsroomPost,
  useNewsroom,
  useNewsroomAction,
  useNewsroomPost,
  useNewsroomStyle,
  useSaveNewsroomPost,
} from '@/composables/useAdminServer'
import { getErrorMessage } from '@/lib/http'
import type { NewsroomAction, NewsroomInput, NewsroomPost, NewsroomState } from '@/types/admin'
import type { AnnouncementStyle } from '@/types/pixelfed'
import { inputClass, primaryButton, secondaryButton, textareaClass, textButton } from '@/utils/form'
import { formatCount, formatDate, formatDateTime, timeAgo } from '@/utils/format'

type Form = {
  title: string
  summary: string
  body: string
  show_timeline: boolean
  notify: boolean
  auth_only: boolean
  when: 'now' | 'later'
  at: string
}

const STATES: Record<NewsroomState, { label: string; dot: string }> = {
  live: { label: 'Live', dot: 'bg-accent' },
  scheduled: { label: 'Scheduled', dot: 'bg-mute' },
  draft: { label: 'Draft', dot: 'bg-faint' },
  archived: { label: 'Archived', dot: 'bg-faint' },
}

const route = useRoute()
const router = useRouter()
const page = ref(1)
const list = useNewsroom(page)
const editingId = ref<string | null>(null)
const post = useNewsroomPost(editingId)
const save = useSaveNewsroomPost()
const act = useNewsroomAction()
const remove = useDeleteNewsroomPost()

const form = reactive<Form>(blank())
const baseline = ref(JSON.stringify(form))
const loadedId = ref<string | null>(null)
const notice = ref('')
const error = ref('')
const writer = ref<HTMLElement | null>(null)
const confirmNotify = ref(false)
const confirmDelete = ref(false)
const pendingEdit = ref<string | null | undefined>(undefined)
const leaving = ref<RouteLocationRaw | null>(null)
let allowLeave = false
let noticeTimer: ReturnType<typeof setTimeout> | undefined

const data = computed(() => list.data.value)
const stats = computed(() => data.value?.stats)
const live = computed(() => stats.value?.live ?? null)
const domain = computed(() => data.value?.domain ?? window.location.host)
const rows = computed(() => data.value?.data ?? [])
const current = computed<NewsroomPost | null>(() => (editingId.value ? (post.data.value ?? null) : null))
const published = computed(() => current.value?.state === 'live' || current.value?.state === 'archived')
const sent = computed(() => !!current.value?.notified_at)
const dirty = computed(() => JSON.stringify(form) !== baseline.value)
const busy = computed(() => save.isPending.value || act.isPending.value || remove.isPending.value)
const loadingPost = computed(() => !!editingId.value && !current.value)

const minAt = computed(() => toLocalInput(new Date(Date.now() + 5 * 60_000).toISOString()))

const problem = computed(() => {
  if (!form.title.trim()) {
    return 'Add a title.'
  }
  if (!published.value && form.when === 'later') {
    if (!form.at) {
      return 'Pick when to publish.'
    }
    const at = new Date(form.at).getTime()
    if (!Number.isFinite(at) || at < Date.now()) {
      return 'Pick a time in the future.'
    }
    if (at > Date.now() + 365 * 86_400_000) {
      return 'Pick a time within the next year.'
    }
  }
  return ''
})

const primaryLabel = computed(() => {
  if (save.isPending.value) {
    return 'Saving'
  }
  if (published.value) {
    return 'Save changes'
  }
  return form.when === 'later' ? 'Schedule' : 'Publish'
})

const stateLine = computed(() => {
  const p = current.value
  if (!p) {
    return ''
  }
  switch (p.state) {
    case 'live':
      return `Live since ${formatDateTime(p.published_at)}`
    case 'archived':
      return `Published ${formatDateTime(p.published_at)}. Not shown in the app.`
    case 'scheduled':
      return `Scheduled for ${formatDateTime(p.published_at)}`
    default:
      return `Draft, saved ${timeAgo(p.updated_at)}`
  }
})

const notifyHint = computed(() => {
  if (current.value?.notified_at) {
    return `Sent ${timeAgo(current.value.notified_at)}. It can't be taken back.`
  }
  if (published.value && form.notify && !current.value?.notify) {
    return 'Sends as soon as you save.'
  }
  return 'Use sparingly, it reaches everyone'
})

const previewTitle = computed(() => form.title.trim() || 'Your title')
const styleSave = useNewsroomStyle()
const picked = ref<AnnouncementStyle | null>(null)
const bannerStyle = computed<AnnouncementStyle>(() => picked.value ?? data.value?.banner_style ?? 'strip')
const STYLE_OPTIONS: { key: AnnouncementStyle; label: string }[] = [
  { key: 'strip', label: 'Strip' },
  { key: 'card', label: 'Card' },
  { key: 'raised', label: 'Raised' },
  { key: 'blue', label: 'Blue' },
  { key: 'ring', label: 'Ring' },
]

function pickStyle(style: AnnouncementStyle) {
  if (style === bannerStyle.value || styleSave.isPending.value) {
    return
  }
  const before = bannerStyle.value
  picked.value = style
  styleSave.mutate(style, {
    onSuccess: () => showNotice('Banner style saved'),
    onError: (err) => {
      picked.value = before
      showNotice(getErrorMessage(err))
    },
  })
}
const previewSummary = computed(() => form.summary.trim())
const hasBody = computed(
  () =>
    form.body
      .replace(/<[^>]*>/g, '')
      .replace(/&nbsp;/g, ' ')
      .trim() !== '',
)

function blank(): Form {
  return {
    title: '',
    summary: '',
    body: '',
    show_timeline: true,
    notify: false,
    auth_only: false,
    when: 'now',
    at: '',
  }
}

function toLocalInput(iso: string | null): string {
  if (!iso) {
    return ''
  }
  const date = new Date(iso)
  if (!Number.isFinite(date.getTime())) {
    return ''
  }
  const pad = (n: number) => String(n).padStart(2, '0')
  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`
}

function fromPost(p: NewsroomPost): Form {
  return {
    title: p.title,
    summary: p.summary,
    body: p.body ?? '',
    show_timeline: p.show_timeline,
    notify: p.notify,
    auth_only: p.auth_only,
    when: p.state === 'scheduled' ? 'later' : 'now',
    at: p.state === 'scheduled' ? toLocalInput(p.published_at) : '',
  }
}

function fill(next: Form) {
  Object.assign(form, next)
  baseline.value = JSON.stringify(form)
  error.value = ''
}

function syncUrl(id: string | null) {
  const url = new URL(window.location.href)
  url.searchParams.delete('new')
  if (id) {
    url.searchParams.set('id', id)
  } else {
    url.searchParams.delete('id')
  }
  window.history.replaceState(window.history.state, '', url.pathname + url.search + url.hash)
}

function showNotice(message: string) {
  notice.value = message
  clearTimeout(noticeTimer)
  noticeTimer = setTimeout(() => (notice.value = ''), 6000)
}

function scrollToWriter() {
  void nextTick(() => writer.value?.scrollIntoView({ behavior: 'smooth', block: 'start' }))
}

function open(id: string | null, scroll = true) {
  if (id === editingId.value && (id || !dirty.value)) {
    if (scroll) {
      scrollToWriter()
    }
    return
  }
  if (dirty.value) {
    pendingEdit.value = id
    return
  }
  switchTo(id, scroll)
}

function switchTo(id: string | null, scroll = true) {
  editingId.value = id
  loadedId.value = null
  syncUrl(id)
  if (!id) {
    fill(blank())
  }
  if (scroll) {
    scrollToWriter()
  }
}

function confirmSwitch() {
  const id = pendingEdit.value
  pendingEdit.value = undefined
  if (id !== undefined) {
    switchTo(id)
  }
}

function payload(state: 'draft' | 'publish'): NewsroomInput {
  return {
    title: form.title.trim(),
    summary: form.summary.trim(),
    body: hasBody.value ? form.body : '',
    show_timeline: form.show_timeline,
    notify: form.notify,
    auth_only: form.auth_only,
    state,
    publish_at:
      state === 'publish' && !published.value && form.when === 'later' && form.at
        ? new Date(form.at).toISOString()
        : null,
  }
}

function submit(state: 'draft' | 'publish') {
  if (busy.value || (state === 'publish' && problem.value) || !form.title.trim()) {
    return
  }
  if (state === 'publish' && form.notify && !sent.value && !confirmNotify.value) {
    confirmNotify.value = true
    return
  }
  confirmNotify.value = false
  error.value = ''
  const wasPublished = published.value
  save.mutate(
    { id: editingId.value, input: payload(state) },
    {
      onSuccess: (result) => {
        editingId.value = result.id
        loadedId.value = result.id
        syncUrl(result.id)
        fill(fromPost(result))
        if (result.state === 'draft') {
          showNotice('Draft saved.')
        } else if (result.state === 'scheduled') {
          showNotice(`Scheduled for ${formatDateTime(result.published_at)}.`)
        } else {
          showNotice(wasPublished ? 'Changes saved.' : `${result.title} is published.`)
        }
      },
      onError: (failure) => {
        error.value = getErrorMessage(failure, 'The post could not be saved.')
      },
    },
  )
}

function runAction(id: string, action: NewsroomAction) {
  error.value = ''
  act.mutate(
    { id, action },
    {
      onSuccess: (result) => {
        if (result.id === editingId.value) {
          const keep = dirty.value ? { ...form } : null
          fill(fromPost(result))
          if (keep) {
            Object.assign(form, keep, { show_timeline: result.show_timeline })
          }
        }
        showNotice(
          action === 'unpublish'
            ? `${result.title} is back in drafts.`
            : action === 'archive'
              ? `${result.title} is no longer shown in the app.`
              : `${result.title} is shown in the app again.`,
        )
      },
      onError: (failure) => {
        error.value = getErrorMessage(failure, 'That did not work.')
        showNotice(error.value)
      },
    },
  )
}

function destroy() {
  const id = editingId.value
  if (!id) {
    return
  }
  remove.mutate(id, {
    onSuccess: () => {
      confirmDelete.value = false
      const title = form.title
      editingId.value = null
      loadedId.value = null
      syncUrl(null)
      fill(blank())
      showNotice(`${title} is deleted.`)
    },
    onError: (failure) => {
      confirmDelete.value = false
      error.value = getErrorMessage(failure, 'The post could not be deleted.')
    },
  })
}

function rowDate(p: NewsroomPost): string {
  if (p.state === 'draft') {
    return `Edited ${timeAgo(p.updated_at)}`
  }
  return p.state === 'scheduled' ? formatDateTime(p.published_at) : formatDate(p.published_at)
}

function seenLabel(p: NewsroomPost | null): string {
  if (!p) {
    return ''
  }
  const people = `Seen by ${formatCount(p.seen)} ${p.seen === 1 ? 'person' : 'people'}`
  const active = stats.value?.active ?? 0
  if (!active || !p.seen) {
    return people
  }
  return `${people}, ${Math.min(100, Math.round((p.seen / active) * 100))}% of active accounts`
}

function leave() {
  const target = leaving.value
  leaving.value = null
  if (target) {
    allowLeave = true
    router.push(target)
  }
}

function beforeUnload(event: BeforeUnloadEvent) {
  if (dirty.value) {
    event.preventDefault()
  }
}

watch(
  () => post.data.value,
  (value) => {
    if (value && value.id === editingId.value && loadedId.value !== value.id) {
      loadedId.value = value.id
      fill(fromPost(value))
    }
  },
  { immediate: true },
)

watch(
  () => post.isError.value,
  (failed) => {
    if (failed && editingId.value) {
      showNotice('That post could not be found.')
      editingId.value = null
      syncUrl(null)
      fill(blank())
    }
  },
)

watch(
  () => [route.query.id, route.query.new] as const,
  ([id, isNew]) => {
    if (typeof id === 'string' && /^\d+$/.test(id)) {
      open(id, true)
    } else if (isNew) {
      open(null, true)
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

onMounted(() => window.addEventListener('beforeunload', beforeUnload))

onBeforeUnmount(() => {
  clearTimeout(noticeTimer)
  window.removeEventListener('beforeunload', beforeUnload)
})
</script>

<template>
  <div class="mx-auto flex w-full max-w-[1320px] flex-col gap-6">
    <div class="flex flex-wrap items-end gap-x-6 gap-y-4">
      <div class="flex flex-[1_1_420px] flex-col gap-2">
        <h1 class="font-display text-[44px] leading-none font-extrabold tracking-[-0.05em] sm:text-[56px]">Newsroom</h1>
        <p class="text-body-lg text-ink-soft">Announcements for everyone on {{ domain }}</p>
      </div>
      <a href="/site/newsroom" target="_blank" rel="noopener" :class="secondaryButton">View the newsroom</a>
    </div>

    <p
      v-if="notice"
      role="status"
      class="inline-flex min-h-10 items-center self-start rounded-full bg-tile px-4 py-2 text-body font-semibold"
    >
      {{ notice }}
    </p>

    <div v-if="list.isError.value && !data" class="rounded-[32px] bg-tile p-8">
      <p class="text-body-lg font-semibold">The newsroom could not be loaded.</p>
      <p class="mt-1 text-body text-mute">{{ getErrorMessage(list.error.value) }}</p>
      <button type="button" :class="textButton" @click="list.refetch()">Try again</button>
    </div>

    <div v-else class="grid grid-cols-2 gap-3.5 lg:grid-cols-4" :aria-busy="!data">
      <template v-if="stats">
        <section
          aria-labelledby="nr-live"
          class="col-span-2 flex min-w-0 flex-col gap-2 rounded-[28px] bg-ink p-[22px] text-bg sm:rounded-[32px] sm:p-7"
        >
          <template v-if="live">
            <span class="text-small font-semibold opacity-75">
              Live now · published {{ timeAgo(live.published_at) }}
            </span>
            <h2
              id="nr-live"
              class="font-display text-[32px] leading-[1.02] font-extrabold tracking-[-0.05em] break-words sm:text-[44px]"
            >
              {{ live.title }}
            </h2>
            <span class="text-body opacity-75">{{ seenLabel(live) }}</span>
            <div class="mt-2 flex flex-wrap gap-2">
              <button
                type="button"
                class="h-10 rounded-full bg-bg px-[18px] text-small font-semibold text-ink"
                @click="open(live.id)"
              >
                Edit
              </button>
              <button
                type="button"
                class="h-10 rounded-full border border-bg/30 px-[18px] text-small font-semibold disabled:opacity-50"
                :disabled="act.isPending.value"
                @click="runAction(live.id, 'archive')"
              >
                Stop showing
              </button>
              <button
                type="button"
                class="h-10 rounded-full px-3 text-small font-semibold opacity-75 hover:opacity-100 disabled:opacity-50"
                :disabled="act.isPending.value"
                @click="runAction(live.id, 'unpublish')"
              >
                Unpublish
              </button>
            </div>
          </template>
          <template v-else>
            <span class="text-small font-semibold opacity-75">Live now</span>
            <h2
              id="nr-live"
              class="font-display text-[32px] leading-[1.02] font-extrabold tracking-[-0.05em] sm:text-[44px]"
            >
              Nothing live
            </h2>
            <span class="text-body opacity-75">Published posts with a banner show at the top of Home.</span>
          </template>
        </section>
        <section aria-label="Drafts" class="flex min-w-0 flex-col gap-1.5 rounded-[28px] bg-tile p-[22px] sm:p-[26px]">
          <span class="text-small font-semibold text-mute">Drafts</span>
          <span
            class="font-display text-[34px] leading-none font-extrabold tracking-[-0.045em] tabular-nums sm:text-[40px]"
          >
            {{ formatCount(stats.drafts) }}
          </span>
          <span class="text-small text-ink-soft">
            {{ stats.last_draft_at ? `Last edited ${timeAgo(stats.last_draft_at)}` : 'None waiting' }}
          </span>
        </section>
        <section
          aria-label="Scheduled"
          class="flex min-w-0 flex-col gap-1.5 rounded-[28px] bg-tile p-[22px] sm:p-[26px]"
        >
          <span class="text-small font-semibold text-mute">Scheduled</span>
          <span
            class="font-display text-[34px] leading-none font-extrabold tracking-[-0.045em] tabular-nums sm:text-[40px]"
          >
            {{ formatCount(stats.scheduled) }}
          </span>
          <span class="text-small text-ink-soft">
            {{ stats.next_at ? `Next ${formatDateTime(stats.next_at)}` : 'Nothing coming up' }}
          </span>
        </section>
      </template>
      <template v-else>
        <div class="col-span-2 h-[220px] rounded-[32px] bg-tile" />
        <div v-for="n in 2" :key="n" class="h-[220px] rounded-[28px] bg-tile" />
      </template>
    </div>

    <div class="flex flex-wrap items-start gap-5">
      <section
        ref="writer"
        aria-labelledby="nr-write"
        class="flex min-w-0 flex-[2_1_540px] scroll-mt-6 flex-col gap-[18px] rounded-[28px] bg-tile p-[22px] sm:rounded-[32px] sm:p-[30px]"
        :aria-busy="loadingPost"
      >
        <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
          <h2 id="nr-write" class="flex-1 text-title">{{ editingId ? 'Edit post' : 'Write a post' }}</h2>
          <button v-if="editingId" type="button" :class="textButton" @click="open(null)">New post</button>
        </div>
        <p v-if="current" class="-mt-3 text-small text-mute">
          {{ stateLine }}
          <template v-if="current.url">
            ·
            <a :href="current.url" target="_blank" rel="noopener" class="font-semibold text-accent">View post</a>
          </template>
        </p>

        <template v-if="loadingPost">
          <div class="h-12 rounded-xl bg-surface" />
          <div class="h-24 rounded-xl bg-surface" />
          <div class="h-[260px] rounded-[18px] bg-surface" />
        </template>
        <template v-else>
          <label class="flex flex-col gap-1.5 text-small font-semibold">
            Title
            <input
              v-model="form.title"
              type="text"
              maxlength="100"
              :class="inputClass"
              class="bg-surface text-[17px] font-semibold"
            />
          </label>
          <label class="flex flex-col gap-1.5 text-small font-semibold">
            <span class="flex items-baseline gap-2">
              <span class="flex-1">Summary</span>
              <span class="font-normal text-mute tabular-nums">{{ form.summary.length }}/200</span>
            </span>
            <textarea
              v-model="form.summary"
              rows="2"
              maxlength="200"
              :class="textareaClass"
              class="bg-surface font-normal"
              aria-describedby="nr-summary-hint"
            />
            <span id="nr-summary-hint" class="font-normal text-mute">Shown on the banner and in other apps.</span>
          </label>
          <div class="flex flex-col gap-1.5">
            <span class="text-small font-semibold">Full post</span>
            <RichTextEditor
              v-model="form.body"
              label="Full post"
              placeholder="Optional. Adds a Read more link to the banner."
              :min-height="220"
            />
          </div>

          <div class="flex flex-col">
            <AdminSwitchRow
              v-model="form.show_timeline"
              label="Show a banner in the app"
              hint="At the top of Home until people close it"
            />
            <AdminSwitchRow v-model="form.notify" label="Send a notification" :hint="notifyHint" :disabled="sent" />
            <AdminSwitchRow
              v-model="form.auth_only"
              label="Only for people signed in"
              hint="Hide the full post from visitors"
            />
            <div v-if="!published" class="flex flex-wrap items-center gap-3.5 border-t border-line py-3">
              <label for="nr-when" class="flex-1 font-semibold">Publish</label>
              <input
                v-if="form.when === 'later'"
                v-model="form.at"
                type="datetime-local"
                aria-label="Publish at"
                :min="minAt"
                class="h-10 rounded-xl border border-edge bg-surface px-3 text-[15px] outline-none focus-visible:border-ink"
              />
              <select
                id="nr-when"
                v-model="form.when"
                class="h-10 w-[150px] rounded-xl border border-edge bg-surface px-3 text-[15px] outline-none focus-visible:border-ink"
              >
                <option value="now">Right away</option>
                <option value="later">Later</option>
              </select>
            </div>
          </div>

          <div class="flex flex-wrap items-center gap-2.5">
            <button
              type="button"
              :class="primaryButton"
              :disabled="busy || !!problem || (published && !dirty)"
              @click="submit('publish')"
            >
              {{ primaryLabel }}
            </button>
            <button
              v-if="!published"
              type="button"
              :class="secondaryButton"
              class="bg-surface"
              :disabled="busy || !form.title.trim() || (current?.state === 'draft' && !dirty)"
              @click="submit('draft')"
            >
              {{ current?.state === 'scheduled' ? 'Move to drafts' : 'Save draft' }}
            </button>
            <button
              v-if="published && current"
              type="button"
              :class="secondaryButton"
              class="bg-surface"
              :disabled="busy"
              @click="runAction(current.id, 'unpublish')"
            >
              Unpublish
            </button>
            <span v-if="problem && form.title.trim()" class="text-small text-mute">{{ problem }}</span>
            <button
              v-if="editingId && current"
              type="button"
              class="ml-auto h-10 rounded-full px-3 text-small font-semibold text-like disabled:opacity-50"
              :disabled="busy"
              @click="confirmDelete = true"
            >
              Delete
            </button>
            <span v-if="error" class="basis-full text-small text-like" role="alert">{{ error }}</span>
          </div>
        </template>
      </section>

      <aside aria-labelledby="nr-preview" class="flex min-w-0 flex-[1_1_320px] flex-col gap-3.5">
        <h2 id="nr-preview" class="text-small font-semibold text-mute">In the app</h2>
        <div class="flex flex-col gap-2" data-newsroom-style>
          <span id="nr-style" class="text-body font-semibold">Banner style</span>
          <div role="radiogroup" aria-labelledby="nr-style" class="flex flex-wrap gap-1.5">
            <button
              v-for="option in STYLE_OPTIONS"
              :key="option.key"
              type="button"
              role="radio"
              :aria-checked="bannerStyle === option.key"
              class="inline-flex h-9 items-center rounded-full px-3.5 text-small font-semibold whitespace-nowrap"
              :class="bannerStyle === option.key ? 'bg-primary text-on-primary' : 'bg-tile hover:bg-screen'"
              :data-banner-style="option.key"
              @click="pickStyle(option.key)"
            >
              {{ option.label }}
            </button>
          </div>
          <p class="m-0 text-small text-mute">
            How live posts look at the top of Home, for everyone on this server. Saves right away.
          </p>
        </div>
        <div class="flex flex-col gap-2.5 rounded-[32px] bg-screen p-4" aria-hidden="true">
          <div class="flex h-10 items-center gap-2 rounded-[14px] bg-surface px-3">
            <span class="size-[22px] rounded-full bg-ink" />
            <span class="text-small font-semibold">Home</span>
          </div>
          <div v-if="form.show_timeline" inert data-newsroom-preview>
            <AnnouncementCard
              :look="bannerStyle"
              :title="previewTitle"
              :summary="previewSummary || null"
              :url="hasBody ? '#' : null"
              :domain="domain"
              compact
            />
          </div>
          <div v-else class="rounded-[20px] bg-surface px-[18px] py-4 text-caption text-mute">
            No banner. The post only appears in the newsroom.
          </div>
          <span class="h-[120px] rounded-[20px] bg-surface/60" />
          <span class="h-[80px] rounded-[20px] bg-surface/40" />
        </div>
        <div v-if="form.notify" class="flex items-center gap-3 rounded-[20px] bg-tile px-4 py-3.5" aria-hidden="true">
          <span class="size-9 flex-none rounded-[10px] bg-ink" />
          <span class="flex min-w-0 flex-col">
            <span class="text-caption text-mute">{{ domain }}</span>
            <span class="truncate text-small font-semibold">{{ previewTitle }}</span>
          </span>
        </div>
        <p class="m-0 text-small text-mute">
          Other apps get the post through the announcements API, with the summary as its text.
        </p>
      </aside>
    </div>

    <section aria-labelledby="nr-all" class="flex flex-col gap-2">
      <h2 id="nr-all" class="text-title">All posts</h2>
      <div v-if="list.isPending.value" class="flex flex-col gap-1 pt-2" aria-busy="true">
        <div v-for="n in 5" :key="n" class="h-[52px] rounded-[16px] bg-tile" />
      </div>
      <div v-else-if="!rows.length" class="flex flex-col gap-1.5 rounded-[32px] bg-tile p-12 text-center">
        <span class="font-display text-title">No posts yet</span>
        <span class="text-body text-mute">Your first announcement shows up here.</span>
      </div>
      <div v-else class="relative overflow-x-auto" :aria-busy="list.isFetching.value">
        <table class="w-full min-w-[760px] border-collapse text-[14px]">
          <thead>
            <tr class="text-left text-caption font-semibold text-mute">
              <th class="border-b border-line px-2 py-3">Title</th>
              <th class="border-b border-line px-2 py-3">Status</th>
              <th class="border-b border-line px-2 py-3">Date</th>
              <th class="border-b border-line px-2 py-3 text-right">Seen by</th>
              <th class="w-20 border-b border-line px-2 py-3"><span class="sr-only">Edit</span></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="row in rows" :key="row.id" :class="row.id === editingId ? 'bg-tile' : ''">
              <td class="max-w-[420px] border-b border-line px-2 py-2.5 font-semibold">
                <span class="line-clamp-2 break-words">{{ row.title }}</span>
              </td>
              <td class="border-b border-line px-2 py-2.5 whitespace-nowrap">
                <span class="inline-flex items-center gap-2 font-semibold">
                  <span class="size-2 rounded-full" :class="STATES[row.state].dot" aria-hidden="true" />
                  {{ STATES[row.state].label }}
                </span>
              </td>
              <td class="border-b border-line px-2 py-2.5 whitespace-nowrap text-ink-soft">{{ rowDate(row) }}</td>
              <td class="border-b border-line px-2 py-2.5 text-right whitespace-nowrap tabular-nums">
                {{ row.state === 'live' || row.state === 'archived' ? formatCount(row.seen) : 'Not yet' }}
              </td>
              <td class="border-b border-line px-2 py-2.5 text-right">
                <button type="button" class="font-semibold" :aria-label="`Edit ${row.title}`" @click="open(row.id)">
                  Edit
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      <div v-if="page > 1 || data?.meta.has_more" class="flex flex-wrap items-center gap-2.5 pt-2">
        <span class="flex-1 text-small text-mute">Page {{ formatCount(page) }}</span>
        <button type="button" :class="secondaryButton" :disabled="page <= 1" @click="page -= 1">Previous</button>
        <button type="button" :class="secondaryButton" :disabled="!data?.meta.has_more" @click="page += 1">Next</button>
      </div>
    </section>

    <ConfirmModal
      v-if="confirmNotify"
      title="Notify everyone"
      :body="`Everyone with an account on ${domain} gets a notification ${form.when === 'later' && !published ? 'when this publishes' : 'right away'}. It can't be taken back.`"
      :confirm-label="form.when === 'later' && !published ? 'Schedule and notify' : 'Publish and notify'"
      @confirm="submit('publish')"
      @close="confirmNotify = false"
    />
    <ConfirmModal
      v-if="confirmDelete"
      title="Delete this post"
      :body="
        sent
          ? 'The post, its banner and the notifications already sent are removed.'
          : 'The post and its banner are removed.'
      "
      confirm-label="Delete"
      pending-label="Deleting"
      tone="danger"
      :pending="remove.isPending.value"
      @confirm="destroy"
      @close="confirmDelete = false"
    />
    <ConfirmModal
      v-if="pendingEdit !== undefined"
      title="Discard your changes"
      body="Your changes to this post are not saved yet."
      confirm-label="Discard"
      tone="danger"
      @confirm="confirmSwitch"
      @close="pendingEdit = undefined"
    />
    <ConfirmModal
      v-if="leaving"
      title="Leave without saving"
      body="Your changes to this post are not saved yet."
      confirm-label="Leave"
      tone="danger"
      @confirm="leave"
      @close="leaving = null"
    />
  </div>
</template>
