<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { RouterLink, useRoute } from 'vue-router'
import AdminMediaPreview from '@/components/admin/AdminMediaPreview.vue'
import Avatar from '@/components/Avatar.vue'
import EmojiText from '@/components/EmojiText.vue'
import SegmentedTabs from '@/components/SegmentedTabs.vue'
import { useAppealAction, useAppeals } from '@/composables/useAdminModeration'
import { getErrorMessage } from '@/lib/http'
import type { Appeal, AppealStatus } from '@/types/admin'
import { appealCopy, compactNumber } from '@/utils/admin'
import { textButton } from '@/utils/form'
import { formatCount, timeAgo } from '@/utils/format'
const { t } = useI18n()

const route = useRoute()
const status = ref<AppealStatus>('open')
const list = useAppeals(status)
const act = useAppealAction()

const appeals = computed<Appeal[]>(() => list.data.value?.pages.flatMap((page) => page.data) ?? [])
const stats = computed(() => list.data.value?.pages[0]?.stats ?? null)
const highlight = computed(() => (typeof route.query.id === 'string' ? route.query.id : null))
const pending = ref<{ id: string; action: 'approve' | 'dismiss' } | null>(null)
const error = ref<{ id: string; message: string } | null>(null)
const notice = ref('')
let noticeTimer: ReturnType<typeof setTimeout> | undefined

const tabs = computed(() => [
  {
    key: 'open' as const,
    label: stats.value
      ? t('webui.admin.appeals.tab_open_count', { count: compactNumber(stats.value.open) })
      : t('webui.common.open'),
  },
  { key: 'decided' as const, label: t('webui.admin.appeals.tab_decided') },
])

const tiles = computed(() => {
  const s = stats.value
  if (!s) {
    return []
  }
  return [
    { label: t('webui.admin.appeals.tile_open'), value: compactNumber(s.open), dark: true },
    { label: t('webui.admin.appeals.tile_decided'), value: compactNumber(s.decided_month), dark: false },
    { label: t('webui.admin.appeals.tile_overturned'), value: compactNumber(s.overturned_month), dark: false },
  ]
})

function memberFor(since: string | null): string {
  if (!since) {
    return ''
  }
  return t('webui.admin.appeals.member_for', { time: timeAgo(since).replace(/ ago$/, '') })
}

function contextLine(appeal: Appeal): string {
  return [
    memberFor(appeal.member_since),
    appeal.history.decisions
      ? t(
          'webui.admin.appeals.history_decisions',
          { count: formatCount(appeal.history.decisions) },
          appeal.history.decisions,
        )
      : t('webui.admin.appeals.history_none'),
    appeal.history.appeals
      ? t('webui.admin.appeals.history_appeals', { count: formatCount(appeal.history.appeals) }, appeal.history.appeals)
      : t('webui.admin.appeals.history_first'),
  ]
    .filter(Boolean)
    .join(' · ')
}

function outcomeText(appeal: Appeal): string {
  if (appeal.outcome === 'approved') {
    return appealCopy(appeal.type).approved
  }
  if (appeal.outcome === 'dismissed') {
    return appeal.kind === 'account'
      ? t('webui.admin.appeals.outcome_kept_suspended')
      : t('webui.admin.appeals.outcome_kept')
  }
  return t('webui.admin.appeals.outcome_decided', { time: timeAgo(appeal.handled_at) })
}

function decide(appeal: Appeal, action: 'approve' | 'dismiss') {
  if (pending.value) {
    return
  }
  pending.value = { id: appeal.id, action }
  error.value = null
  act.mutate(
    { id: appeal.id, action, kind: appeal.kind },
    {
      onSuccess: () => {
        const who = `@${appeal.account?.acct ?? t('webui.admin.appeals.this_account')}`
        notice.value =
          action === 'approve'
            ? t('webui.admin.appeals.notice_approved', { outcome: appealCopy(appeal.type).approved, who })
            : appeal.kind === 'account'
              ? t('webui.admin.appeals.notice_stays_suspended', { who })
              : t('webui.admin.appeals.notice_kept', { who })
        clearTimeout(noticeTimer)
        noticeTimer = setTimeout(() => (notice.value = ''), 6000)
      },
      onError: (err) => {
        error.value = { id: appeal.id, message: getErrorMessage(err, t('webui.admin.appeals.action_failed')) }
      },
      onSettled: () => {
        pending.value = null
      },
    },
  )
}

async function focusHighlight() {
  if (!highlight.value) {
    return
  }
  await nextTick()
  document.getElementById(`appeal-${highlight.value}`)?.scrollIntoView({ block: 'center' })
}

watch(
  () => appeals.value.length,
  (length, previous) => {
    if (length && !previous) {
      focusHighlight()
    }
  },
)

onMounted(focusHighlight)
onBeforeUnmount(() => clearTimeout(noticeTimer))
</script>

<template>
  <div class="mx-auto flex w-full max-w-[1320px] flex-col gap-6">
    <div class="flex flex-wrap items-end gap-x-6 gap-y-3">
      <div class="flex min-w-[min(100%,420px)] flex-1 flex-col gap-2">
        <h1 class="font-display text-[44px] leading-none font-extrabold tracking-[-0.05em] sm:text-[56px]">
          {{ t('webui.admin.appeals.title') }}
        </h1>
        <p class="text-body-lg text-ink-soft">{{ t('webui.admin.appeals.subtitle') }}</p>
      </div>
      <SegmentedTabs v-model="status" :options="tabs" :label="t('webui.admin.appeals.status_label')" variant="pill" />
    </div>

    <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-3" :aria-busy="!stats">
      <template v-if="stats">
        <section
          v-for="tile in tiles"
          :key="tile.label"
          :aria-label="tile.label"
          class="flex items-baseline gap-3.5 rounded-[28px] px-[26px] py-[22px]"
          :class="tile.dark ? 'bg-ink text-bg' : 'bg-tile'"
        >
          <span class="font-display text-[48px] leading-none font-extrabold tracking-[-0.05em] tabular-nums">
            {{ tile.value }}
          </span>
          <span class="text-[15px] font-semibold opacity-75">{{ tile.label }}</span>
        </section>
      </template>
      <template v-else>
        <div v-for="n in 3" :key="n" class="h-[92px] rounded-[28px] bg-tile" />
      </template>
    </div>

    <p
      v-if="notice"
      role="status"
      class="inline-flex h-10 items-center self-start rounded-full bg-tile px-4 text-body font-semibold"
    >
      {{ notice }}
    </p>

    <div v-if="list.isError.value && !appeals.length" class="rounded-[32px] bg-tile p-8">
      <p class="text-body-lg font-semibold">{{ t('webui.admin.appeals.load_failed') }}</p>
      <p class="mt-1 text-body text-mute">{{ getErrorMessage(list.error.value) }}</p>
      <button type="button" :class="textButton" @click="list.refetch()">{{ t('webui.common.try_again') }}</button>
    </div>

    <div v-else-if="list.isPending.value" class="flex flex-col gap-3.5" aria-busy="true">
      <div v-for="n in 3" :key="n" class="h-[260px] rounded-[32px] bg-tile" />
    </div>

    <div v-else-if="!appeals.length" class="flex flex-col gap-1.5 rounded-[32px] bg-tile p-12 text-center">
      <span class="font-display text-title">
        {{
          status === 'open' ? t('webui.admin.appeals.empty_open_title') : t('webui.admin.appeals.empty_decided_title')
        }}
      </span>
      <span class="text-body text-mute">
        {{ status === 'open' ? t('webui.admin.appeals.empty_open_body') : t('webui.admin.appeals.empty_decided_body') }}
      </span>
    </div>

    <template v-else>
      <div class="flex flex-col gap-3.5">
        <article
          v-for="appeal in appeals"
          :id="`appeal-${appeal.id}`"
          :key="appeal.id"
          :aria-labelledby="`appeal-title-${appeal.id}`"
          class="flex scroll-mt-24 flex-wrap gap-6 rounded-[32px] bg-tile p-6"
          :class="highlight === appeal.id ? 'ring-2 ring-accent' : ''"
        >
          <div class="w-full shrink-0 sm:w-[168px]">
            <div
              v-if="appeal.kind === 'account'"
              class="flex aspect-square w-full items-center justify-center rounded-[20px] bg-surface"
              data-appeal-account
            >
              <Avatar
                :src="appeal.account?.avatar ?? null"
                :name="appeal.account?.acct ?? t('webui.admin.appeals.deleted_account')"
                :size="88"
              />
            </div>
            <AdminMediaPreview
              v-else-if="appeal.status?.media.length"
              :media="appeal.status.media"
              :sensitive="appeal.status.sensitive"
              aspect="aspect-square"
              :controls="false"
            />
            <div
              v-else
              class="flex aspect-square w-full items-center justify-center overflow-hidden rounded-[20px] bg-surface p-4"
            >
              <p class="m-0 line-clamp-6 text-body break-words text-ink-soft">
                <EmojiText v-if="appeal.text" :text="appeal.text" :emojis="appeal.status?.emojis" />
                <template v-else>{{ t('webui.admin.appeals.no_text') }}</template>
              </p>
            </div>
          </div>

          <div class="flex min-w-0 flex-[1_1_420px] flex-col gap-3">
            <span class="text-label text-mute">
              {{ appealCopy(appeal.type).what }} · {{ timeAgo(appeal.decided_at) }}
            </span>
            <h2
              :id="`appeal-title-${appeal.id}`"
              class="m-0 flex items-center gap-3 font-display text-[28px] leading-[1.1] font-extrabold tracking-[-0.04em] sm:text-[32px]"
            >
              <Avatar
                :src="appeal.account?.avatar ?? null"
                :name="appeal.account?.acct ?? t('webui.admin.appeals.deleted_account')"
                :size="36"
              />
              <span class="min-w-0 break-words">
                {{
                  t(appeal.kind === 'account' ? 'webui.admin.appeals.asks_lift' : 'webui.admin.appeals.asks_review', {
                    acct: appeal.account?.acct ?? t('webui.admin.appeals.deleted_account_handle'),
                  })
                }}
              </span>
            </h2>
            <figure class="m-0 flex flex-col gap-2 rounded-[20px] bg-surface px-5 py-[18px]">
              <blockquote class="m-0 text-[18px] leading-[1.4] break-words whitespace-pre-line">
                {{ appeal.message || t('webui.admin.appeals.no_message') }}
              </blockquote>
              <figcaption class="text-small text-mute">
                {{
                  t('webui.admin.appeals.caption', {
                    acct: appeal.account?.acct ?? t('webui.admin.appeals.deleted_account_handle'),
                    time: timeAgo(appeal.appealed_at),
                  })
                }}
              </figcaption>
            </figure>
            <p v-if="appeal.status?.media.length && appeal.text" class="m-0 line-clamp-2 text-body text-ink-soft">
              <EmojiText :text="appeal.text" :emojis="appeal.status?.emojis" />
            </p>
            <p v-if="appeal.kind === 'account'" class="m-0 text-body break-words text-ink-soft">
              <span class="font-semibold text-ink">{{ t('webui.admin.appeals.reason_label') }}</span>
              {{ appeal.suspension?.reason || t('webui.admin.appeals.no_reason') }}
            </p>
            <span class="text-body text-ink-soft">{{ contextLine(appeal) }}</span>
            <RouterLink
              v-if="appeal.kind === 'account' && appeal.suspension?.user_id"
              :to="{ name: 'adminUser', params: { id: appeal.suspension.user_id } }"
              class="self-start text-small font-semibold text-accent"
            >
              {{ t('webui.admin.appeals.open_user') }}
            </RouterLink>
            <a
              v-if="appeal.url && !appeal.gone"
              :href="appeal.url"
              target="_blank"
              rel="noopener"
              class="self-start text-small font-semibold text-accent"
            >
              {{ t('webui.common.open_post') }}
            </a>
            <span v-if="appeal.gone" class="text-small text-mute">{{ t('webui.admin.appeals.post_gone') }}</span>
          </div>

          <div class="flex w-full flex-col justify-center gap-2 sm:w-auto sm:flex-[0_1_220px]">
            <template v-if="!appeal.handled_at">
              <button
                v-if="appealCopy(appeal.type).approve"
                type="button"
                class="h-12 rounded-full bg-ink px-5 font-semibold text-bg disabled:opacity-40"
                :disabled="!!pending || !appeal.can_approve"
                @click="decide(appeal, 'approve')"
              >
                {{
                  pending?.id === appeal.id && pending.action === 'approve'
                    ? t('webui.common.saving')
                    : appealCopy(appeal.type).approve
                }}
              </button>
              <button
                type="button"
                class="h-12 rounded-full bg-surface px-5 font-semibold text-ink hover:bg-screen disabled:opacity-40"
                :disabled="!!pending"
                @click="decide(appeal, 'dismiss')"
              >
                {{
                  pending?.id === appeal.id && pending.action === 'dismiss'
                    ? t('webui.common.saving')
                    : (appealCopy(appeal.type).keep ?? t('webui.admin.appeals.keep_decision'))
                }}
              </button>
              <p v-if="!appealCopy(appeal.type).approve" class="m-0 text-center text-small text-mute">
                {{ t('webui.admin.appeals.cannot_restore') }}
              </p>
              <p v-if="error?.id === appeal.id" class="m-0 text-center text-small text-like" role="alert">
                {{ error.message }}
              </p>
            </template>
            <span v-else class="text-center font-semibold">{{ outcomeText(appeal) }}</span>
          </div>
        </article>
      </div>
      <button
        v-if="list.hasNextPage.value"
        type="button"
        :class="textButton"
        class="self-center"
        :disabled="list.isFetchingNextPage.value"
        @click="list.fetchNextPage()"
      >
        {{ list.isFetchingNextPage.value ? t('webui.common.loading') : t('webui.common.show_more') }}
      </button>
    </template>
  </div>
</template>
