<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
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
const { t } = useI18n()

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

const STATES = computed<Record<NewsroomState, { label: string; dot: string }>>(() => ({
  live: { label: t('webui.admin.newsroom.state_live'), dot: 'bg-accent' },
  scheduled: { label: t('webui.admin.newsroom.state_scheduled'), dot: 'bg-mute' },
  draft: { label: t('webui.admin.newsroom.state_draft'), dot: 'bg-faint' },
  archived: { label: t('webui.admin.newsroom.state_archived'), dot: 'bg-faint' },
}))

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
    return t('webui.admin.newsroom.problem_title')
  }
  if (!published.value && form.when === 'later') {
    if (!form.at) {
      return t('webui.admin.newsroom.problem_when')
    }
    const at = new Date(form.at).getTime()
    if (!Number.isFinite(at) || at < Date.now()) {
      return t('webui.admin.newsroom.problem_future')
    }
    if (at > Date.now() + 365 * 86_400_000) {
      return t('webui.admin.newsroom.problem_year')
    }
  }
  return ''
})

const primaryLabel = computed(() => {
  if (save.isPending.value) {
    return t('webui.common.saving')
  }
  if (published.value) {
    return t('webui.common.save_changes')
  }
  return form.when === 'later' ? t('webui.admin.newsroom.schedule') : t('webui.admin.newsroom.publish')
})

const stateLine = computed(() => {
  const p = current.value
  if (!p) {
    return ''
  }
  switch (p.state) {
    case 'live':
      return t('webui.admin.newsroom.state_line_live', { date: formatDateTime(p.published_at) })
    case 'archived':
      return t('webui.admin.newsroom.state_line_archived', { date: formatDateTime(p.published_at) })
    case 'scheduled':
      return t('webui.admin.newsroom.state_line_scheduled', { date: formatDateTime(p.published_at) })
    default:
      return t('webui.admin.newsroom.state_line_draft', { time: timeAgo(p.updated_at) })
  }
})

const notifyHint = computed(() => {
  if (current.value?.notified_at) {
    return t('webui.admin.newsroom.notify_sent', { time: timeAgo(current.value.notified_at) })
  }
  if (published.value && form.notify && !current.value?.notify) {
    return t('webui.admin.newsroom.notify_hint_save')
  }
  return t('webui.admin.newsroom.notify_hint')
})

const previewTitle = computed(() => form.title.trim() || t('webui.admin.newsroom.preview_title_fallback'))
const styleSave = useNewsroomStyle()
const picked = ref<AnnouncementStyle | null>(null)
const bannerStyle = computed<AnnouncementStyle>(() => picked.value ?? data.value?.banner_style ?? 'strip')
const STYLE_OPTIONS = computed<{ key: AnnouncementStyle; label: string }[]>(() => [
  { key: 'strip', label: t('webui.admin.newsroom.style_strip') },
  { key: 'card', label: t('webui.admin.newsroom.style_card') },
  { key: 'raised', label: t('webui.admin.newsroom.style_raised') },
  { key: 'blue', label: t('webui.admin.newsroom.style_blue') },
  { key: 'ring', label: t('webui.admin.newsroom.style_ring') },
])

function pickStyle(style: AnnouncementStyle) {
  if (style === bannerStyle.value || styleSave.isPending.value) {
    return
  }
  const before = bannerStyle.value
  picked.value = style
  styleSave.mutate(style, {
    onSuccess: () => showNotice(t('webui.admin.newsroom.style_saved')),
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
          showNotice(t('webui.admin.newsroom.notice_draft'))
        } else if (result.state === 'scheduled') {
          showNotice(t('webui.admin.newsroom.notice_scheduled', { date: formatDateTime(result.published_at) }))
        } else {
          showNotice(
            wasPublished
              ? t('webui.admin.newsroom.notice_changes')
              : t('webui.admin.newsroom.notice_published', { title: result.title }),
          )
        }
      },
      onError: (failure) => {
        error.value = getErrorMessage(failure, t('webui.admin.newsroom.save_failed'))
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
            ? t('webui.admin.newsroom.notice_unpublished', { title: result.title })
            : action === 'archive'
              ? t('webui.admin.newsroom.notice_archived', { title: result.title })
              : t('webui.admin.newsroom.notice_restored', { title: result.title }),
        )
      },
      onError: (failure) => {
        error.value = getErrorMessage(failure, t('webui.admin.newsroom.action_failed'))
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
      showNotice(t('webui.admin.newsroom.notice_deleted', { title }))
    },
    onError: (failure) => {
      confirmDelete.value = false
      error.value = getErrorMessage(failure, t('webui.admin.newsroom.delete_failed'))
    },
  })
}

function rowDate(p: NewsroomPost): string {
  if (p.state === 'draft') {
    return t('webui.admin.newsroom.edited_ago', { time: timeAgo(p.updated_at) })
  }
  return p.state === 'scheduled' ? formatDateTime(p.published_at) : formatDate(p.published_at)
}

function seenLabel(p: NewsroomPost | null): string {
  if (!p) {
    return ''
  }
  const active = stats.value?.active ?? 0
  if (!active || !p.seen) {
    return t('webui.admin.newsroom.seen_by', { count: formatCount(p.seen) }, p.seen)
  }
  return t(
    'webui.admin.newsroom.seen_by_share',
    { count: formatCount(p.seen), percent: Math.min(100, Math.round((p.seen / active) * 100)) },
    p.seen,
  )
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
      showNotice(t('webui.admin.newsroom.not_found'))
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
        <h1 class="font-display text-[44px] leading-none font-extrabold tracking-[-0.05em] sm:text-[56px]">
          {{ t('webui.admin.newsroom.title') }}
        </h1>
        <p class="text-body-lg text-ink-soft">{{ t('webui.admin.newsroom.subtitle', { domain }) }}</p>
      </div>
      <a href="/site/newsroom" target="_blank" rel="noopener" :class="secondaryButton">
        {{ t('webui.admin.newsroom.view_newsroom') }}
      </a>
    </div>

    <p
      v-if="notice"
      role="status"
      class="inline-flex min-h-10 items-center self-start rounded-full bg-tile px-4 py-2 text-body font-semibold"
    >
      {{ notice }}
    </p>

    <div v-if="list.isError.value && !data" class="rounded-[32px] bg-tile p-8">
      <p class="text-body-lg font-semibold">{{ t('webui.admin.newsroom.load_failed') }}</p>
      <p class="mt-1 text-body text-mute">{{ getErrorMessage(list.error.value) }}</p>
      <button type="button" :class="textButton" @click="list.refetch()">{{ t('webui.common.try_again') }}</button>
    </div>

    <div v-else class="grid grid-cols-2 gap-3.5 lg:grid-cols-4" :aria-busy="!data">
      <template v-if="stats">
        <section
          aria-labelledby="nr-live"
          class="col-span-2 flex min-w-0 flex-col gap-2 rounded-[28px] bg-ink p-[22px] text-bg sm:rounded-[32px] sm:p-7"
        >
          <template v-if="live">
            <span class="text-small font-semibold opacity-75">
              {{ t('webui.admin.newsroom.live_since', { time: timeAgo(live.published_at) }) }}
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
                {{ t('webui.common.edit') }}
              </button>
              <button
                type="button"
                class="h-10 rounded-full border border-bg/30 px-[18px] text-small font-semibold disabled:opacity-50"
                :disabled="act.isPending.value"
                @click="runAction(live.id, 'archive')"
              >
                {{ t('webui.admin.newsroom.stop_showing') }}
              </button>
              <button
                type="button"
                class="h-10 rounded-full px-3 text-small font-semibold opacity-75 hover:opacity-100 disabled:opacity-50"
                :disabled="act.isPending.value"
                @click="runAction(live.id, 'unpublish')"
              >
                {{ t('webui.admin.newsroom.unpublish') }}
              </button>
            </div>
          </template>
          <template v-else>
            <span class="text-small font-semibold opacity-75">{{ t('webui.admin.newsroom.live_title') }}</span>
            <h2
              id="nr-live"
              class="font-display text-[32px] leading-[1.02] font-extrabold tracking-[-0.05em] sm:text-[44px]"
            >
              {{ t('webui.admin.newsroom.live_none') }}
            </h2>
            <span class="text-body opacity-75">{{ t('webui.admin.newsroom.live_none_hint') }}</span>
          </template>
        </section>
        <section
          :aria-label="t('webui.admin.newsroom.drafts')"
          class="flex min-w-0 flex-col gap-1.5 rounded-[28px] bg-tile p-[22px] sm:p-[26px]"
        >
          <span class="text-small font-semibold text-mute">{{ t('webui.admin.newsroom.drafts') }}</span>
          <span
            class="font-display text-[34px] leading-none font-extrabold tracking-[-0.045em] tabular-nums sm:text-[40px]"
          >
            {{ formatCount(stats.drafts) }}
          </span>
          <span class="text-small text-ink-soft">
            {{
              stats.last_draft_at
                ? t('webui.admin.newsroom.drafts_last', { time: timeAgo(stats.last_draft_at) })
                : t('webui.admin.newsroom.drafts_none')
            }}
          </span>
        </section>
        <section
          :aria-label="t('webui.admin.newsroom.state_scheduled')"
          class="flex min-w-0 flex-col gap-1.5 rounded-[28px] bg-tile p-[22px] sm:p-[26px]"
        >
          <span class="text-small font-semibold text-mute">{{ t('webui.admin.newsroom.state_scheduled') }}</span>
          <span
            class="font-display text-[34px] leading-none font-extrabold tracking-[-0.045em] tabular-nums sm:text-[40px]"
          >
            {{ formatCount(stats.scheduled) }}
          </span>
          <span class="text-small text-ink-soft">
            {{
              stats.next_at
                ? t('webui.admin.newsroom.scheduled_next', { date: formatDateTime(stats.next_at) })
                : t('webui.admin.newsroom.scheduled_none')
            }}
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
          <h2 id="nr-write" class="flex-1 text-title">
            {{ editingId ? t('webui.common.edit_post') : t('webui.admin.newsroom.write_new') }}
          </h2>
          <button v-if="editingId" type="button" :class="textButton" @click="open(null)">
            {{ t('webui.admin.newsroom.new_post') }}
          </button>
        </div>
        <p v-if="current" class="-mt-3 text-small text-mute">
          {{ stateLine }}
          <template v-if="current.url">
            ·
            <a :href="current.url" target="_blank" rel="noopener" class="font-semibold text-accent">
              {{ t('webui.admin.newsroom.view_post') }}
            </a>
          </template>
        </p>

        <template v-if="loadingPost">
          <div class="h-12 rounded-xl bg-surface" />
          <div class="h-24 rounded-xl bg-surface" />
          <div class="h-[260px] rounded-[18px] bg-surface" />
        </template>
        <template v-else>
          <label class="flex flex-col gap-1.5 text-small font-semibold">
            {{ t('webui.common.title') }}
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
              <span class="flex-1">{{ t('webui.admin.newsroom.summary_label') }}</span>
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
            <span id="nr-summary-hint" class="font-normal text-mute">{{ t('webui.admin.newsroom.summary_hint') }}</span>
          </label>
          <div class="flex flex-col gap-1.5">
            <span class="text-small font-semibold">{{ t('webui.admin.newsroom.body_label') }}</span>
            <RichTextEditor
              v-model="form.body"
              :label="t('webui.admin.newsroom.body_label')"
              :placeholder="t('webui.admin.newsroom.body_placeholder')"
              :min-height="220"
            />
          </div>

          <div class="flex flex-col">
            <AdminSwitchRow
              v-model="form.show_timeline"
              :label="t('webui.admin.newsroom.banner_label')"
              :hint="t('webui.admin.newsroom.banner_hint')"
            />
            <AdminSwitchRow
              v-model="form.notify"
              :label="t('webui.admin.newsroom.notify_label')"
              :hint="notifyHint"
              :disabled="sent"
            />
            <AdminSwitchRow
              v-model="form.auth_only"
              :label="t('webui.admin.newsroom.auth_label')"
              :hint="t('webui.admin.newsroom.auth_hint')"
            />
            <div v-if="!published" class="flex flex-wrap items-center gap-3.5 border-t border-line py-3">
              <label for="nr-when" class="flex-1 font-semibold">{{ t('webui.admin.newsroom.publish') }}</label>
              <input
                v-if="form.when === 'later'"
                v-model="form.at"
                type="datetime-local"
                :aria-label="t('webui.admin.newsroom.publish_at')"
                :min="minAt"
                class="h-10 rounded-xl border border-edge bg-surface px-3 text-[15px] outline-none focus-visible:border-ink"
              />
              <select
                id="nr-when"
                v-model="form.when"
                class="h-10 w-[150px] rounded-xl border border-edge bg-surface px-3 text-[15px] outline-none focus-visible:border-ink"
              >
                <option value="now">{{ t('webui.admin.newsroom.when_now') }}</option>
                <option value="later">{{ t('webui.admin.newsroom.when_later') }}</option>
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
              {{
                current?.state === 'scheduled'
                  ? t('webui.admin.newsroom.move_to_drafts')
                  : t('webui.admin.newsroom.save_draft')
              }}
            </button>
            <button
              v-if="published && current"
              type="button"
              :class="secondaryButton"
              class="bg-surface"
              :disabled="busy"
              @click="runAction(current.id, 'unpublish')"
            >
              {{ t('webui.admin.newsroom.unpublish') }}
            </button>
            <span v-if="problem && form.title.trim()" class="text-small text-mute">{{ problem }}</span>
            <button
              v-if="editingId && current"
              type="button"
              class="ml-auto h-10 rounded-full px-3 text-small font-semibold text-like disabled:opacity-50"
              :disabled="busy"
              @click="confirmDelete = true"
            >
              {{ t('webui.common.delete') }}
            </button>
            <span v-if="error" class="basis-full text-small text-like" role="alert">{{ error }}</span>
          </div>
        </template>
      </section>

      <aside aria-labelledby="nr-preview" class="flex min-w-0 flex-[1_1_320px] flex-col gap-3.5">
        <h2 id="nr-preview" class="text-small font-semibold text-mute">
          {{ t('webui.admin.newsroom.preview_title') }}
        </h2>
        <div class="flex flex-col gap-2" data-newsroom-style>
          <span id="nr-style" class="text-body font-semibold">{{ t('webui.admin.newsroom.style_label') }}</span>
          <div role="radiogroup" aria-labelledby="nr-style" class="flex flex-wrap gap-1.5">
            <button
              v-for="option in STYLE_OPTIONS"
              :key="option.key"
              type="button"
              role="radio"
              :aria-checked="bannerStyle === option.key"
              class="inline-flex h-9 items-center rounded-full px-3.5 text-small font-semibold whitespace-nowrap"
              :class="bannerStyle === option.key ? 'bg-ink text-bg' : 'bg-tile hover:bg-screen'"
              :data-banner-style="option.key"
              @click="pickStyle(option.key)"
            >
              {{ option.label }}
            </button>
          </div>
          <p class="m-0 text-small text-mute">
            {{ t('webui.admin.newsroom.style_hint') }}
          </p>
        </div>
        <div class="flex flex-col gap-2.5 rounded-[32px] bg-screen p-4" aria-hidden="true">
          <div class="flex h-10 items-center gap-2 rounded-[14px] bg-surface px-3">
            <span class="size-[22px] rounded-full bg-ink" />
            <span class="text-small font-semibold">{{ t('webui.common.home') }}</span>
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
            {{ t('webui.admin.newsroom.preview_no_banner') }}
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
          {{ t('webui.admin.newsroom.preview_api_hint') }}
        </p>
      </aside>
    </div>

    <section aria-labelledby="nr-all" class="flex flex-col gap-2">
      <h2 id="nr-all" class="text-title">{{ t('webui.admin.newsroom.all_title') }}</h2>
      <div v-if="list.isPending.value" class="flex flex-col gap-1 pt-2" aria-busy="true">
        <div v-for="n in 5" :key="n" class="h-[52px] rounded-[16px] bg-tile" />
      </div>
      <div v-else-if="!rows.length" class="flex flex-col gap-1.5 rounded-[32px] bg-tile p-12 text-center">
        <span class="font-display text-title">{{ t('webui.admin.newsroom.empty_title') }}</span>
        <span class="text-body text-mute">{{ t('webui.admin.newsroom.empty_body') }}</span>
      </div>
      <div v-else class="relative overflow-x-auto" :aria-busy="list.isFetching.value">
        <table class="w-full min-w-[760px] border-collapse text-[14px]">
          <thead>
            <tr class="text-left text-caption font-semibold text-mute">
              <th class="border-b border-line px-2 py-3">{{ t('webui.common.title') }}</th>
              <th class="border-b border-line px-2 py-3">{{ t('webui.admin.newsroom.column_status') }}</th>
              <th class="border-b border-line px-2 py-3">{{ t('webui.admin.newsroom.column_date') }}</th>
              <th class="border-b border-line px-2 py-3 text-right">{{ t('webui.admin.newsroom.column_seen') }}</th>
              <th class="w-20 border-b border-line px-2 py-3">
                <span class="sr-only">{{ t('webui.common.edit') }}</span>
              </th>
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
                {{
                  row.state === 'live' || row.state === 'archived'
                    ? formatCount(row.seen)
                    : t('webui.admin.newsroom.seen_none')
                }}
              </td>
              <td class="border-b border-line px-2 py-2.5 text-right">
                <button
                  type="button"
                  class="font-semibold"
                  :aria-label="t('webui.admin.newsroom.edit_row', { title: row.title })"
                  @click="open(row.id)"
                >
                  {{ t('webui.common.edit') }}
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      <div v-if="page > 1 || data?.meta.has_more" class="flex flex-wrap items-center gap-2.5 pt-2">
        <span class="flex-1 text-small text-mute">
          {{ t('webui.admin.newsroom.page', { page: formatCount(page) }) }}
        </span>
        <button type="button" :class="secondaryButton" :disabled="page <= 1" @click="page -= 1">
          {{ t('webui.common.previous') }}
        </button>
        <button type="button" :class="secondaryButton" :disabled="!data?.meta.has_more" @click="page += 1">
          {{ t('webui.common.next') }}
        </button>
      </div>
    </section>

    <ConfirmModal
      v-if="confirmNotify"
      :title="t('webui.admin.newsroom.notify_title')"
      :body="
        t(
          form.when === 'later' && !published
            ? 'webui.admin.newsroom.notify_body_later'
            : 'webui.admin.newsroom.notify_body_now',
          { domain },
        )
      "
      :confirm-label="
        form.when === 'later' && !published
          ? t('webui.admin.newsroom.notify_confirm_later')
          : t('webui.admin.newsroom.notify_confirm_now')
      "
      @confirm="submit('publish')"
      @close="confirmNotify = false"
    />
    <ConfirmModal
      v-if="confirmDelete"
      :title="t('webui.admin.newsroom.delete_title')"
      :body="sent ? t('webui.admin.newsroom.delete_body_sent') : t('webui.admin.newsroom.delete_body')"
      :confirm-label="t('webui.common.delete')"
      :pending-label="t('webui.common.deleting')"
      tone="danger"
      :pending="remove.isPending.value"
      @confirm="destroy"
      @close="confirmDelete = false"
    />
    <ConfirmModal
      v-if="pendingEdit !== undefined"
      :title="t('webui.admin.newsroom.discard_title')"
      :body="t('webui.admin.newsroom.unsaved_body')"
      :confirm-label="t('webui.common.discard')"
      tone="danger"
      @confirm="confirmSwitch"
      @close="pendingEdit = undefined"
    />
    <ConfirmModal
      v-if="leaving"
      :title="t('webui.admin.newsroom.leave_title')"
      :body="t('webui.admin.newsroom.unsaved_body')"
      :confirm-label="t('webui.common.leave')"
      tone="danger"
      @confirm="leave"
      @close="leaving = null"
    />
  </div>
</template>
