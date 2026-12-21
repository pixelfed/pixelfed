<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import AdminMediaPreview from '@/components/admin/AdminMediaPreview.vue'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import DropdownItem from '@/components/DropdownItem.vue'
import DropdownMenu from '@/components/DropdownMenu.vue'
import EmojiText from '@/components/EmojiText.vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import { useCloseReporter, useReportAction } from '@/composables/useAdminModeration'
import { getErrorMessage } from '@/lib/http'
import type { AdminStatus, ReportAction, ReportDetail } from '@/types/admin'
import { reasonLabel, REPORT_KIND_LABELS, reportActionCopy, type ReportActionCopy } from '@/utils/admin'
import { textButton } from '@/utils/form'
import { formatCount, timeAgo } from '@/utils/format'

const props = defineProps<{
  detail: ReportDetail
}>()

const emit = defineEmits<{
  done: [message: string]
}>()

const REPORTER_PREVIEW = 3
const PRIMARY: ReportAction[] = ['post.delete', 'story.delete', 'account.unlist']
const SECONDARY: ReportAction[] = ['post.cw', 'account.unlist']
const REMOTE_SECONDARY: ReportAction[] = ['post.cw']

const { t } = useI18n()
const act = useReportAction()
const closeReporter = useCloseReporter()
const pending = ref<ReportAction | null>(null)
const confirming = ref<ReportAction | null>(null)
const error = ref('')
const showAllReports = ref(false)
const closingReporter = ref<string | null>(null)

watch(
  () => `${props.detail.source}:${props.detail.id}`,
  () => {
    confirming.value = null
    error.value = ''
    showAllReports.value = false
  },
)

const acct = computed(() => props.detail.account?.acct ?? t('webui.admin.report_detail_panel.deleted_account_acct'))
const kindLabel = computed(() => REPORT_KIND_LABELS[props.detail.kind])
const isRemote = computed(() => props.detail.source === 'remote')
const context = computed(() => ({
  kind: props.detail.kind,
  source: props.detail.source,
  acct: acct.value,
  instance: props.detail.instance,
  posts: props.detail.posts ?? 1,
}))

function copy(action: ReportAction): ReportActionCopy {
  return reportActionCopy(action, context.value)
}

const reasonsText = computed(() => {
  const labels = Object.keys(props.detail.reasons).map((key) => reasonLabel(key).toLowerCase())
  if (labels.length === 0) {
    return t('webui.admin.report_detail_panel.reasons_none')
  }
  if (labels.length === 1) {
    return labels[0]
  }
  return t('webui.admin.report_detail_panel.reasons_and', {
    list: labels.slice(0, -1).join(', '),
    last: labels[labels.length - 1],
  })
})

const title = computed(() =>
  isRemote.value
    ? t('webui.admin.report_detail_panel.title_remote', {
        instance: props.detail.instance ?? t('webui.admin.report_detail_panel.another_server'),
      })
    : t('webui.admin.report_detail_panel.title_local', { reasons: reasonsText.value }),
)

const kicker = computed(() => {
  if (isRemote.value) {
    const posts = props.detail.posts ?? 0
    const instance = props.detail.instance ?? t('webui.admin.report_detail_panel.another_server')
    return posts
      ? t(
          'webui.admin.report_detail_panel.kicker_remote_posts',
          { instance, count: formatCount(posts), acct: acct.value },
          posts,
        )
      : t('webui.admin.report_detail_panel.kicker_remote_account', { instance, acct: acct.value })
  }
  const total = props.detail.reports
  return props.detail.kind === 'account'
    ? t('webui.admin.report_detail_panel.kicker_account', { acct: acct.value, count: formatCount(total) }, total)
    : t(
        'webui.admin.report_detail_panel.kicker_content',
        { kind: kindLabel.value, acct: acct.value, count: formatCount(total) },
        total,
      )
})

const actions = computed(() => props.detail.actions.filter((action) => !action.startsWith('dismiss')))
const primary = computed(() => PRIMARY.find((action) => actions.value.includes(action)) ?? null)
const secondary = computed(() =>
  (isRemote.value ? REMOTE_SECONDARY : SECONDARY).filter(
    (action) => action !== primary.value && actions.value.includes(action),
  ),
)
const more = computed(() =>
  props.detail.actions.filter(
    (action) => action !== 'dismiss' && action !== primary.value && !secondary.value.includes(action),
  ),
)
const canDismiss = computed(() => props.detail.actions.includes('dismiss') && props.detail.open > 0)

const facts = computed(() => {
  const d = props.detail
  const rows: { k: string; v: string }[] = []
  if (!isRemote.value) {
    rows.push({
      k: t('webui.admin.report_detail_panel.fact_reasons'),
      v: Object.entries(d.reasons)
        .map(([key, count]) => `${reasonLabel(key)} ${formatCount(count)}`)
        .join(', '),
    })
  } else if (d.instance) {
    rows.push({ k: t('webui.common.server'), v: d.instance })
  }
  if (d.account?.created_at) {
    rows.push({ k: t('webui.common.joined'), v: timeAgo(d.account.created_at) })
  }
  if (d.account) {
    rows.push({
      k: t('webui.common.account'),
      v: t(
        d.account.local
          ? 'webui.admin.report_detail_panel.account_summary'
          : 'webui.admin.report_detail_panel.account_summary_remote',
        {
          followers: t(
            'webui.admin.report_detail_panel.follower_count',
            { count: formatCount(d.account.followers_count) },
            d.account.followers_count,
          ),
          posts: t(
            'webui.admin.report_detail_panel.post_count',
            { count: formatCount(d.account.statuses_count) },
            d.account.statuses_count,
          ),
        },
      ),
    })
  }
  if (d.network) {
    const asn = d.network.asn ? `AS${d.network.asn}${d.network.asn_name ? ` ${d.network.asn_name}` : ''}` : ''
    rows.push({
      k: t('webui.admin.report_detail_panel.fact_signup'),
      v: [d.network.country, asn].filter(Boolean).join(' · '),
    })
  }
  if (d.history) {
    const parts = [
      d.history.reports
        ? t(
            'webui.admin.report_detail_panel.history_reports',
            { count: formatCount(d.history.reports) },
            d.history.reports,
          )
        : '',
      d.history.remote
        ? t('webui.admin.report_detail_panel.history_remote', { count: formatCount(d.history.remote) })
        : '',
      d.history.held ? t('webui.admin.report_detail_panel.history_held', { count: formatCount(d.history.held) }) : '',
      d.history.warnings
        ? t(
            'webui.admin.report_detail_panel.history_warnings',
            { count: formatCount(d.history.warnings) },
            d.history.warnings,
          )
        : '',
    ].filter(Boolean)
    rows.push({
      k: t('webui.admin.report_detail_panel.fact_history'),
      v: parts.length ? parts.join(' · ') : t('webui.admin.report_detail_panel.history_none'),
    })
  }
  if (d.open > 0 && d.first_at) {
    rows.push({ k: t('webui.admin.report_detail_panel.fact_waiting'), v: timeAgo(d.first_at).replace(/ ago$/, '') })
  } else if (d.closed_at || d.last_at) {
    rows.push({
      k: t('webui.admin.report_detail_panel.fact_status'),
      v: t('webui.admin.report_detail_panel.status_closed'),
    })
  }
  return rows
})

const reports = computed(() => props.detail.reports_list ?? [])
const visibleReports = computed(() => (showAllReports.value ? reports.value : reports.value.slice(0, REPORTER_PREVIEW)))

const statuses = computed<AdminStatus[]>(() => {
  if (props.detail.status) {
    return [props.detail.status]
  }
  return props.detail.statuses ?? []
})

const storyMedia = computed(() => {
  const story = props.detail.story
  if (!story?.media_src) {
    return []
  }
  return [
    {
      id: String(story.id),
      type: story.type === 'video' ? 'video' : 'image',
      url: story.media_src,
      preview_url: story.type === 'video' ? null : story.media_src,
      description: null,
    },
  ]
})

const confirmCopy = computed(() => (confirming.value ? copy(confirming.value) : null))

function run(action: ReportAction) {
  const text = copy(action)
  if (text.confirm) {
    error.value = ''
    act.reset()
    confirming.value = action
    return
  }
  perform(action)
}

function perform(action: ReportAction) {
  if (act.isPending.value) {
    return
  }
  pending.value = action
  error.value = ''
  act.mutate(
    { source: props.detail.source, id: props.detail.id, action },
    {
      onSuccess: (result) => {
        confirming.value = null
        const closed = result.closed ?? 0
        emit(
          'done',
          closed > 1
            ? t('webui.admin.report_detail_panel.done_closed', { done: copy(action).done, count: formatCount(closed) })
            : t('webui.admin.report_detail_panel.done_sentence', { done: copy(action).done }),
        )
      },
      onError: (err) => {
        error.value = getErrorMessage(err, t('webui.admin.report_detail_panel.action_failed'))
      },
      onSettled: () => {
        pending.value = null
      },
    },
  )
}

function confirmRun() {
  if (confirming.value) {
    perform(confirming.value)
  }
}

function closeFromReporter(reportId: string, reporter: string) {
  closingReporter.value = reportId
  error.value = ''
  closeReporter.mutate(reportId, {
    onSuccess: (result) => {
      emit(
        'done',
        t(
          'webui.admin.report_detail_panel.closed_from_reporter',
          { count: formatCount(result.closed), reporter },
          result.closed,
        ),
      )
    },
    onError: (err) => {
      error.value = getErrorMessage(err, t('webui.admin.report_detail_panel.close_failed'))
    },
    onSettled: () => {
      closingReporter.value = null
    },
  })
}
</script>

<template>
  <article
    aria-labelledby="admin-report-title"
    class="flex min-w-0 flex-col gap-[22px] rounded-[32px] bg-tile p-6 sm:p-8"
  >
    <header class="flex flex-col gap-1.5">
      <span class="text-label text-mute">{{ kicker }}</span>
      <h2
        id="admin-report-title"
        class="font-display text-[32px] leading-[1.05] font-extrabold tracking-[-0.045em] sm:text-[40px]"
      >
        {{ title }}
      </h2>
    </header>

    <div class="flex flex-wrap gap-6">
      <div class="flex min-w-0 flex-[1_1_280px] flex-col gap-3">
        <p v-if="detail.gone" class="rounded-[20px] bg-surface px-[18px] py-4 text-body text-ink-soft">
          {{ t('webui.admin.report_detail_panel.gone', { kind: kindLabel.toLowerCase() }) }}
        </p>

        <template v-for="status in statuses" :key="status.id">
          <AdminMediaPreview v-if="status.media.length" :media="status.media" :sensitive="status.sensitive" />
          <div class="flex flex-col gap-2 rounded-[20px] bg-surface px-[18px] py-4">
            <span
              v-if="status.spoiler_text"
              class="self-start rounded-full bg-tile px-2.5 py-0.5 text-caption font-semibold text-ink-soft"
            >
              {{ t('webui.admin.report_detail_panel.warning') }}
              <EmojiText :text="status.spoiler_text" :emojis="status.emojis" />
            </span>
            <p class="text-body-lg break-words whitespace-pre-line">
              <strong class="font-semibold">@{{ acct }}</strong>
              <EmojiText
                :text="` ${status.text || t('webui.admin.report_detail_panel.no_caption')}`"
                :emojis="status.emojis"
              />
            </p>
            <a
              v-if="status.url"
              :href="status.url"
              target="_blank"
              rel="noopener"
              class="inline-flex items-center gap-1 self-start text-small font-semibold text-accent"
            >
              {{
                status.in_reply_to_id ? t('webui.admin.report_detail_panel.open_comment') : t('webui.common.open_post')
              }}
              <AppIcon name="open-outline" :size="14" />
            </a>
          </div>
        </template>

        <AdminMediaPreview v-if="storyMedia.length" :media="storyMedia" aspect="aspect-[9/16] max-h-[420px]" />

        <div v-if="detail.direct_message" class="flex flex-col gap-2 rounded-[20px] bg-surface px-[18px] py-4">
          <span class="text-caption font-semibold text-mute">
            {{ t('webui.admin.report_detail_panel.direct_message') }}
          </span>
          <p class="text-body-lg break-words whitespace-pre-line">
            <strong class="font-semibold">@{{ acct }}</strong>
            <EmojiText
              :text="` ${detail.direct_message.text || t('webui.admin.report_detail_panel.no_text')}`"
              :emojis="detail.direct_message.emojis"
            />
          </p>
        </div>

        <div
          v-if="detail.kind === 'account' && detail.account && !statuses.length"
          class="flex items-start gap-3 rounded-[20px] bg-surface px-[18px] py-4"
        >
          <Avatar :src="detail.account.avatar" :name="detail.account.acct" :size="48" />
          <div class="flex min-w-0 flex-col gap-0.5">
            <span class="truncate font-semibold">
              <EmojiText
                v-if="detail.account.display_name"
                :text="detail.account.display_name"
                :emojis="detail.account.emojis"
              />
              <template v-else>{{ detail.account.acct }}</template>
            </span>
            <span class="truncate text-small text-mute">@{{ detail.account.acct }}</span>
            <p v-if="detail.account.note" class="mt-1 text-body break-words">
              <EmojiText :text="detail.account.note" :emojis="detail.account.emojis" />
            </p>
          </div>
        </div>
      </div>

      <dl class="m-0 grid flex-[1_1_220px] grid-cols-[auto_1fr] content-start gap-x-[18px] gap-y-3 text-body">
        <template v-for="fact in facts" :key="fact.k">
          <dt class="text-mute">{{ fact.k }}</dt>
          <dd class="m-0 font-semibold break-words">{{ fact.v }}</dd>
        </template>
      </dl>
    </div>

    <figure
      v-if="isRemote && detail.message"
      class="m-0 flex flex-col gap-1.5 rounded-[20px] bg-surface px-5 py-[18px]"
    >
      <blockquote class="m-0 text-body-lg break-words whitespace-pre-line">{{ detail.message }}</blockquote>
      <figcaption class="text-small text-mute">
        {{
          t('webui.admin.report_detail_panel.sent_by', {
            instance: detail.instance ?? t('webui.admin.report_detail_panel.another_server'),
          })
        }}
      </figcaption>
    </figure>

    <section
      v-if="reports.length"
      :aria-label="t('webui.admin.report_detail_panel.reports_label')"
      class="flex flex-col gap-2"
    >
      <div
        v-for="entry in visibleReports"
        :key="entry.id"
        class="flex flex-col gap-1.5 rounded-[20px] bg-surface px-5 py-4"
      >
        <div class="flex flex-wrap items-center gap-x-2.5 gap-y-1">
          <Avatar
            :src="entry.reporter?.avatar ?? null"
            :name="entry.reporter?.acct ?? t('webui.admin.report_detail_panel.deleted_account')"
            :size="24"
          />
          <span class="font-semibold">
            @{{ entry.reporter?.acct ?? t('webui.admin.report_detail_panel.deleted_account_acct') }}
          </span>
          <span class="rounded-full bg-tile px-2.5 py-0.5 text-caption font-semibold text-ink-soft">
            {{ reasonLabel(entry.reason) }}
          </span>
          <span class="text-small text-mute">{{ timeAgo(entry.created_at) }}</span>
          <span v-if="entry.closed_at" class="text-small text-mute">
            {{ t('webui.admin.report_detail_panel.closed_suffix') }}
          </span>
          <span class="flex-1" />
          <button
            v-if="entry.reporter && !entry.closed_at && !isRemote"
            type="button"
            class="text-small font-semibold text-accent disabled:opacity-40"
            :disabled="closingReporter === entry.id"
            @click="closeFromReporter(entry.id, entry.reporter.acct)"
          >
            {{ t('webui.admin.report_detail_panel.close_all_from', { name: entry.reporter.acct }) }}
          </button>
        </div>
        <blockquote v-if="entry.message" class="m-0 text-body-lg break-words whitespace-pre-line">
          {{ entry.message }}
        </blockquote>
      </div>
      <button
        v-if="reports.length > REPORTER_PREVIEW"
        type="button"
        :class="textButton"
        class="self-start"
        @click="showAllReports = !showAllReports"
      >
        {{
          showAllReports
            ? t('webui.admin.report_detail_panel.show_fewer')
            : t('webui.admin.report_detail_panel.show_all', { count: formatCount(reports.length) })
        }}
      </button>
    </section>

    <p v-if="detail.protected" class="rounded-[18px] bg-surface px-[18px] py-3.5 text-body text-ink-soft">
      {{ t('webui.admin.report_detail_panel.staff_account') }}
    </p>

    <div class="flex flex-wrap items-center gap-2.5">
      <button
        v-if="primary"
        type="button"
        class="inline-flex h-12 items-center rounded-full bg-ink px-[22px] font-semibold text-bg disabled:opacity-40"
        :disabled="act.isPending.value"
        @click="run(primary)"
      >
        {{ pending === primary ? t('webui.admin.report_detail_panel.working') : copy(primary).label }}
      </button>
      <button
        v-for="action in secondary"
        :key="action"
        type="button"
        class="inline-flex h-12 items-center rounded-full bg-surface px-[22px] font-semibold text-ink hover:bg-screen disabled:opacity-40"
        :disabled="act.isPending.value"
        @click="run(action)"
      >
        {{ pending === action ? t('webui.admin.report_detail_panel.working') : copy(action).label }}
      </button>
      <DropdownMenu v-if="more.length" :label="t('webui.admin.report_detail_panel.more_actions')" :width="300">
        <template #trigger="{ toggle, expanded }">
          <button
            type="button"
            class="inline-flex h-12 items-center gap-1.5 rounded-full bg-surface px-[18px] font-semibold text-ink hover:bg-screen disabled:opacity-40"
            aria-haspopup="menu"
            :aria-expanded="expanded"
            :disabled="act.isPending.value"
            @click="toggle"
          >
            {{ t('webui.common.more') }}
            <AppIcon name="chevron-down" :size="16" />
          </button>
        </template>
        <DropdownItem
          v-for="action in more"
          :key="action"
          :tone="copy(action).danger ? 'danger' : 'default'"
          :divided="action === 'account.delete'"
          @select="run(action)"
        >
          {{ copy(action).label }}
        </DropdownItem>
      </DropdownMenu>
      <button
        v-if="canDismiss"
        type="button"
        class="inline-flex h-12 items-center px-3 font-semibold text-accent disabled:opacity-40"
        :disabled="act.isPending.value"
        @click="run('dismiss')"
      >
        {{ pending === 'dismiss' ? t('webui.admin.report_detail_panel.dismissing') : t('webui.common.dismiss') }}
      </button>
      <span v-if="!canDismiss && detail.open === 0" class="text-body text-mute">
        {{ t('webui.admin.report_detail_panel.all_closed') }}
      </span>
    </div>
    <p v-if="error && !confirming" class="-mt-2 text-small text-like" role="alert">{{ error }}</p>

    <ConfirmModal
      v-if="confirming && confirmCopy"
      :title="confirmCopy.confirm ?? confirmCopy.label"
      :body="confirmCopy.body"
      :confirm-label="confirmCopy.confirm ?? confirmCopy.label"
      :pending-label="t('webui.admin.report_detail_panel.working')"
      :tone="confirmCopy.danger ? 'danger' : 'default'"
      :pending="act.isPending.value"
      :error="error"
      @confirm="confirmRun"
      @close="confirming = null"
    />
  </article>
</template>
