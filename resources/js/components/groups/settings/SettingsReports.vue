<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import { useGroupReports, useReportAction } from '@/composables/useGroupAdmin'
import { useInfiniteScroll } from '@/composables/useInfiniteScroll'
import { getErrorMessage } from '@/lib/http'
import type { Group, GroupReport } from '@/types/groups'
import { formatCount, timeAgo } from '@/utils/format'
import { groupPostRoute, reportReasonLabel } from '@/utils/groups'
const { t } = useI18n()

const props = defineProps<{
  group: Group
}>()

const scope = ref<'open' | 'closed'>('open')
const reports = useGroupReports(() => props.group.id, scope)
const act = useReportAction(() => props.group.id)

const sentinel = ref<HTMLElement | null>(null)
const acting = ref<string | null>(null)
const failure = ref('')
const deleting = ref<GroupReport | null>(null)

const list = computed(() => reports.data.value?.pages.flatMap((page) => page.data) ?? [])

function account(report: GroupReport) {
  return report.post?.account ?? report.comment?.account ?? null
}

function text(report: GroupReport): string {
  return report.post?.content_text ?? report.comment?.content_text ?? ''
}

function run(report: GroupReport, action: 'dismiss' | 'delete' | 'sensitive') {
  acting.value = report.id
  failure.value = ''
  act.mutate(
    { report, action },
    {
      onSuccess: () => {
        deleting.value = null
      },
      onError: (error) => {
        failure.value = getErrorMessage(error, t('webui.groups.settings_reports.update_failed'))
      },
      onSettled: () => {
        acting.value = null
      },
    },
  )
}

useInfiniteScroll(sentinel, () => {
  if (reports.hasNextPage.value && !reports.isFetchingNextPage.value) {
    reports.fetchNextPage()
  }
})

const button = 'inline-flex h-10 shrink-0 items-center rounded-full px-4 text-[14px] font-semibold disabled:opacity-40'
</script>

<template>
  <div class="flex flex-col gap-5">
    <div
      role="radiogroup"
      :aria-label="t('webui.groups.settings_reports.status_label')"
      class="flex gap-1 self-start rounded-full bg-tile p-1"
    >
      <button
        v-for="option in ['open', 'closed'] as const"
        :key="option"
        type="button"
        role="radio"
        :aria-checked="scope === option"
        class="h-9 rounded-full px-4 text-small font-semibold"
        :class="
          scope === option ? 'bg-surface text-ink shadow-[0_1px_3px_rgb(0_0_0/0.08)] dark:bg-screen' : 'text-mute'
        "
        @click="scope = option"
      >
        {{ option === 'open' ? t('webui.common.open') : t('webui.groups.settings_reports.scope_resolved') }}
      </button>
    </div>

    <p v-if="failure" class="text-small text-like" role="alert">{{ failure }}</p>

    <div v-if="reports.isPending.value" class="flex flex-col gap-3" aria-busy="true">
      <div v-for="index in 2" :key="index" class="h-40 rounded-tile bg-tile" />
    </div>

    <p v-else-if="reports.isError.value" class="py-10 text-center text-mute">
      {{ t('webui.groups.settings_reports.load_failed') }}
    </p>

    <div
      v-else-if="list.length === 0"
      class="flex flex-col items-center gap-2 rounded-tile bg-tile px-6 py-12 text-center"
    >
      <AppIcon name="shield-checkmark-outline" :size="32" class="text-mute" />
      <p class="font-semibold">
        {{
          scope === 'open'
            ? t('webui.groups.settings_reports.empty_open')
            : t('webui.groups.settings_reports.empty_resolved')
        }}
      </p>
      <p v-if="scope === 'open'" class="max-w-[320px] text-small text-pretty text-mute">
        {{ t('webui.groups.settings_reports.empty_hint') }}
      </p>
    </div>

    <ul v-else class="flex flex-col gap-3">
      <li v-for="report in list" :key="report.id" class="flex flex-col gap-4 rounded-tile bg-tile p-5">
        <div class="flex flex-wrap items-center gap-2">
          <span
            v-for="reason in report.reasons"
            :key="reason.type"
            class="inline-flex h-7 items-center gap-1 rounded-full bg-surface px-3 text-caption font-semibold dark:bg-screen"
          >
            {{ reportReasonLabel(reason.type) }}
            <span v-if="reason.count > 1" class="text-mute">×{{ reason.count }}</span>
          </span>
          <span class="ml-auto text-caption text-mute">
            {{ t('webui.groups.settings_reports.report_count', { count: formatCount(report.total) }, report.total) }}
            <template v-if="report.latest_at">· {{ timeAgo(report.latest_at, 'short') }}</template>
          </span>
        </div>

        <ul v-if="report.notes?.length" class="flex flex-col gap-1.5" data-group-report-notes>
          <li v-for="(note, index) in report.notes" :key="index" class="text-small text-pretty text-ink-soft">
            <span v-if="note.domain" class="inline-flex items-center gap-0.5 font-semibold text-ink">
              <AppIcon name="globe-outline" :size="12" />
              {{ note.domain }}:
            </span>
            {{ note.text }}
          </li>
        </ul>

        <div v-if="account(report)" class="flex items-start gap-3">
          <Avatar :src="account(report)?.avatar" :name="account(report)?.username" :size="36" />
          <div class="flex min-w-0 flex-1 flex-col gap-1">
            <span class="text-small">
              <strong class="font-semibold">{{ account(report)?.acct }}</strong>
              <span class="text-mute">
                ·
                {{
                  report.item_type === 'post' ? t('webui.groups.settings_reports.item_post') : t('webui.common.comment')
                }}
              </span>
            </span>
            <p v-if="text(report)" class="line-clamp-4 text-[15px] wrap-anywhere whitespace-pre-line">
              {{ text(report) }}
            </p>
            <div v-if="report.post?.media_attachments.length" class="flex gap-1.5 pt-1">
              <img
                v-for="media in report.post.media_attachments.slice(0, 4)"
                :key="media.id"
                :src="media.preview_url || media.url"
                :alt="media.description || ''"
                class="size-20 rounded-lg object-cover"
                :class="report.post.sensitive ? 'blur-md' : ''"
              />
            </div>
            <RouterLink
              v-if="report.post"
              :to="groupPostRoute(group.id, report.post.id)"
              class="self-start pt-1 text-small font-semibold text-accent"
            >
              {{ t('webui.common.open_post') }}
            </RouterLink>
            <RouterLink
              v-else-if="report.comment"
              :to="groupPostRoute(group.id, report.comment.post_id)"
              class="self-start pt-1 text-small font-semibold text-accent"
            >
              {{ t('webui.groups.settings_reports.open_comment') }}
            </RouterLink>
          </div>
        </div>
        <p v-else class="text-[15px] text-mute">{{ t('webui.groups.settings_reports.removed') }}</p>

        <div v-if="scope === 'open'" class="flex flex-wrap justify-end gap-2">
          <button
            type="button"
            :class="[button, 'bg-surface text-ink dark:bg-screen']"
            :disabled="acting === report.id"
            @click="run(report, 'dismiss')"
          >
            {{ t('webui.common.dismiss') }}
          </button>
          <button
            v-if="report.post?.media_attachments.length && !report.post.sensitive"
            type="button"
            :class="[button, 'bg-surface text-ink dark:bg-screen']"
            :disabled="acting === report.id"
            @click="run(report, 'sensitive')"
          >
            {{ t('webui.groups.settings_reports.mark_sensitive') }}
          </button>
          <button
            v-if="account(report)"
            type="button"
            :class="[button, 'bg-like text-white']"
            :disabled="acting === report.id"
            @click="deleting = report"
          >
            {{
              report.item_type === 'post'
                ? t('webui.groups.settings_reports.delete_post')
                : t('webui.groups.settings_reports.delete_comment')
            }}
          </button>
        </div>
      </li>
    </ul>

    <p v-if="reports.isFetchingNextPage.value" class="py-4 text-center text-small text-mute">
      {{ t('webui.common.loading_more') }}
    </p>
    <div ref="sentinel" class="h-px" />

    <ConfirmModal
      v-if="deleting"
      :title="
        deleting.item_type === 'post'
          ? t('webui.groups.settings_reports.delete_post')
          : t('webui.groups.settings_reports.delete_comment')
      "
      :body="
        deleting.item_type === 'post'
          ? t('webui.groups.settings_reports.delete_post_body')
          : t('webui.groups.settings_reports.delete_comment_body')
      "
      :confirm-label="t('webui.common.delete')"
      :pending-label="t('webui.common.deleting')"
      tone="danger"
      :pending="act.isPending.value"
      :error="act.isError.value ? getErrorMessage(act.error.value) : ''"
      @confirm="run(deleting, 'delete')"
      @close="deleting = null"
    />
  </div>
</template>
