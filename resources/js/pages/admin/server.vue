<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { RouterLink, useRoute } from 'vue-router'
import AppIcon from '@/components/AppIcon.vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import AdminSwitch from '@/components/admin/AdminSwitch.vue'
import ModeratedProfilesPanel from '@/components/admin/ModeratedProfilesPanel.vue'
import ServerBlockModal from '@/components/admin/ServerBlockModal.vue'
import { useAdminSession } from '@/composables/useAdmin'
import { useRefreshServer, useRetryServer, useServer, useUpdateServer } from '@/composables/useAdminFederation'
import { getErrorMessage, getErrorStatus } from '@/lib/http'
import type { ServerDetail } from '@/types/admin'
import {
  clockTime,
  compactNumber,
  formatSpan,
  SERVER_STATE_DOTS,
  serverStateLabel,
  softwareLabel,
  toneFor,
} from '@/utils/admin'
import { primaryButton, secondaryButton, textareaClass, textButton } from '@/utils/form'
import { formatCount, formatDate, timeAgo } from '@/utils/format'
const { t } = useI18n()

type Flag = 'blocked' | 'unlisted' | 'sensitive'

const FLAGS = computed<{ key: Flag; label: string; hint: string }[]>(() => [
  {
    key: 'blocked',
    label: t('webui.common.block'),
    hint: t('webui.admin.server.flag_blocked_hint'),
  },
  {
    key: 'unlisted',
    label: t('webui.admin.server.flag_unlisted'),
    hint: t('webui.admin.server.flag_unlisted_hint'),
  },
  {
    key: 'sensitive',
    label: t('webui.admin.server.flag_sensitive'),
    hint: t('webui.admin.server.flag_sensitive_hint'),
  },
])

const route = useRoute()
const { can } = useAdminSession()
const domain = computed(() => (typeof route.params.domain === 'string' ? route.params.domain.toLowerCase() : ''))

const server = useServer(domain)
const save = useUpdateServer()
const access = useUpdateServer()
const retry = useRetryServer()
const refresh = useRefreshServer()

const form = ref<Record<Flag, boolean>>({ blocked: false, unlisted: false, sensitive: false })
const notes = ref('')
const saveError = ref('')
const accessError = ref('')
const notice = ref('')
const confirmingBlock = ref(false)
const blockingUnknown = ref(false)
let noticeTimer: ReturnType<typeof setTimeout> | undefined

const data = computed(() => server.data.value ?? null)
const missing = computed(() => server.isError.value && getErrorStatus(server.error.value) === 404)

const dirty = computed(() => {
  const s = data.value
  if (!s) {
    return false
  }
  return (
    form.value.blocked !== s.blocked ||
    form.value.unlisted !== s.unlisted ||
    form.value.sensitive !== s.sensitive ||
    notes.value.trim() !== s.notes
  )
})

const subtitle = computed(() => {
  const s = data.value
  if (!s) {
    return ''
  }
  return [
    softwareLabel(s.software),
    s.first_seen_at ? t('webui.admin.server.subtitle_first_seen', { date: formatDate(s.first_seen_at) }) : '',
    s.last_seen_at
      ? t('webui.admin.server.subtitle_last_activity', { time: timeAgo(s.last_seen_at) })
      : t('webui.admin.server.subtitle_no_activity'),
  ]
    .filter(Boolean)
    .join(' · ')
})

const delivery = computed(() => {
  const s = data.value
  if (!s) {
    return null
  }
  const d = s.delivery
  const facts: { label: string; value: string }[] = []
  let body = t('webui.admin.server.delivery_ok')

  if (s.blocked) {
    body = t('webui.admin.server.delivery_blocked')
  } else if (d.state === 'failing') {
    body = t('webui.admin.server.delivery_failing', { count: d.failures, threshold: s.breaker.threshold })
  } else if (d.state === 'open') {
    body = t('webui.admin.server.delivery_open', { count: d.failures })
  } else if (d.state === 'half_open') {
    body = t('webui.admin.server.delivery_half_open')
  } else if (d.state === 'failed') {
    body = t('webui.admin.server.delivery_failed', { days: s.breaker.fail_after_days })
  }

  if (d.state !== 'closed') {
    facts.push({ label: t('webui.admin.server.fact_failures'), value: formatCount(d.failures) })
    if (s.last_error) {
      facts.push({ label: t('webui.admin.server.fact_last_error'), value: s.last_error })
    }
  }
  if (d.down_since) {
    facts.push({ label: t('webui.admin.server.fact_down_since'), value: clockTime(d.down_since) })
  }
  if (d.next_attempt_at) {
    facts.push({ label: t('webui.admin.server.fact_next_try'), value: clockTime(d.next_attempt_at) })
  }
  if (d.failed_at) {
    facts.push({ label: t('webui.admin.server.fact_stopped'), value: formatDate(d.failed_at) })
  }

  return { body, facts }
})

const info = computed(() => {
  const s = data.value
  if (!s) {
    return []
  }
  return [
    { label: t('webui.common.name'), value: s.name || t('webui.admin.server.info_not_shared') },
    { label: t('webui.admin.server.info_software'), value: softwareLabel(s.software) },
    {
      label: t('webui.admin.server.info_updated'),
      value: s.nodeinfo_at ? timeAgo(s.nodeinfo_at) : t('webui.common.never'),
    },
    {
      label: t('webui.common.added'),
      value: s.manually_added ? t('webui.admin.server.info_by_staff') : t('webui.admin.server.info_first_talked'),
    },
  ]
})

function showNotice(message: string) {
  notice.value = message
  clearTimeout(noticeTimer)
  noticeTimer = setTimeout(() => (notice.value = ''), 6000)
}

function reset(value: ServerDetail) {
  form.value = { blocked: value.blocked, unlisted: value.unlisted, sensitive: value.sensitive }
  notes.value = value.notes
}

function submit(confirmed = false) {
  const s = data.value
  if (!s || !dirty.value || save.isPending.value) {
    return
  }
  if (form.value.blocked && !s.blocked && !confirmed) {
    confirmingBlock.value = true
    return
  }
  saveError.value = ''
  save.mutate(
    {
      domain: s.domain,
      input: { ...form.value, notes: notes.value.trim() || null },
    },
    {
      onSuccess: (value) => {
        confirmingBlock.value = false
        reset(value)
        showNotice(
          value.blocked !== s.blocked
            ? value.blocked
              ? t('webui.admin.server.notice_blocked', { domain: value.domain })
              : t('webui.admin.server.notice_unblocked', { domain: value.domain })
            : t('webui.common.saved'),
        )
      },
      onError: (error) => {
        saveError.value = getErrorMessage(error, t('webui.admin.server.save_failed'))
      },
    },
  )
}

function setAccess(input: { allowed?: boolean; subdomains?: boolean }) {
  const s = data.value
  if (!s || access.isPending.value) {
    return
  }
  accessError.value = ''
  access.mutate(
    { domain: s.domain, input },
    {
      onSuccess: (value) =>
        showNotice(
          !value.allowed
            ? t('webui.admin.server.notice_disallowed', { domain: value.domain })
            : value.allow_subdomains
              ? t('webui.admin.server.notice_allowed_subdomains', { domain: value.domain })
              : t('webui.admin.server.notice_allowed', { domain: value.domain }),
        ),
      onError: (error) => {
        accessError.value = getErrorMessage(error, t('webui.admin.server.save_failed'))
      },
    },
  )
}

function toggle(flag: Flag) {
  form.value[flag] = !form.value[flag]
}

function retryNow() {
  const s = data.value
  if (!s || retry.isPending.value) {
    return
  }
  retry.mutate(s.domain, {
    onSuccess: () => showNotice(t('webui.admin.server.notice_retried', { domain: s.domain })),
    onError: (error) => showNotice(getErrorMessage(error, t('webui.admin.server.retry_failed'))),
  })
}

function refreshInfo() {
  const s = data.value
  if (!s || refresh.isPending.value) {
    return
  }
  refresh.mutate(s.domain, {
    onSuccess: () => showNotice(t('webui.admin.server.notice_refresh')),
    onError: (error) => showNotice(getErrorMessage(error, t('webui.admin.server.refresh_failed'))),
  })
}

watch(
  data,
  (value, previous) => {
    if (value && (!previous || previous.domain !== value.domain || !dirty.value)) {
      reset(value)
    }
  },
  { immediate: true },
)

watch(dirty, (value) => {
  if (value) {
    saveError.value = ''
  }
})

onBeforeUnmount(() => clearTimeout(noticeTimer))
</script>

<template>
  <div class="mx-auto flex w-full max-w-[1320px] flex-col gap-6">
    <RouterLink :to="{ name: 'adminServers' }" :class="textButton" class="-mb-2 gap-1.5 self-start text-ink-soft">
      <AppIcon name="chevron-back" :size="16" />
      {{ t('webui.admin.server.back') }}
    </RouterLink>

    <div v-if="missing" class="flex flex-col items-start gap-2 rounded-[32px] bg-tile p-10">
      <span class="font-display text-title">{{ t('webui.admin.server.missing_title', { domain }) }}</span>
      <span class="text-body text-mute">
        {{ t('webui.admin.server.missing_body') }}
      </span>
      <button type="button" :class="primaryButton" class="mt-2" @click="blockingUnknown = true">
        {{ t('webui.admin.server.block_domain', { domain }) }}
      </button>
    </div>

    <div v-else-if="server.isError.value && !data" class="rounded-[32px] bg-tile p-8">
      <p class="text-body-lg font-semibold">{{ t('webui.admin.server.load_failed') }}</p>
      <p class="mt-1 text-body text-mute">{{ getErrorMessage(server.error.value) }}</p>
      <button type="button" :class="textButton" @click="server.refetch()">{{ t('webui.common.try_again') }}</button>
    </div>

    <div v-else-if="!data" class="flex flex-col gap-4" aria-busy="true">
      <div class="h-[72px] w-2/3 rounded-[20px] bg-tile" />
      <div class="grid grid-cols-2 gap-3.5 lg:grid-cols-4">
        <div v-for="n in 4" :key="n" class="h-[120px] rounded-[28px] bg-tile" />
      </div>
      <div class="h-[320px] rounded-[28px] bg-tile" />
    </div>

    <template v-else>
      <div class="flex flex-wrap items-end gap-x-6 gap-y-4">
        <div class="flex min-w-0 flex-[1_1_420px] items-center gap-4">
          <div class="flex min-w-0 flex-col gap-1.5">
            <h1
              class="font-display text-[32px] leading-none font-extrabold tracking-[-0.045em] break-all sm:text-[44px]"
            >
              {{ data.domain }}
            </h1>
            <p class="text-body text-ink-soft">{{ subtitle }}</p>
          </div>
        </div>
        <div class="flex flex-wrap items-center gap-2.5">
          <a :href="data.url" target="_blank" rel="noopener noreferrer" :class="secondaryButton" class="gap-1.5">
            {{ t('webui.admin.server.visit') }}
            <AppIcon name="open-outline" :size="16" />
          </a>
        </div>
      </div>

      <p v-if="data.blocked" class="rounded-[28px] bg-ink px-[22px] py-5 text-bg" role="status">
        <span class="block font-semibold">{{ t('webui.common.blocked') }}</span>
        <span class="text-body opacity-75">{{ t('webui.admin.server.blocked_notice', { domain: data.domain }) }}</span>
      </p>

      <p
        v-if="notice"
        role="status"
        class="inline-flex min-h-10 items-center self-start rounded-full bg-tile px-4 py-2 text-body font-semibold"
      >
        {{ notice }}
      </p>

      <div class="grid grid-cols-2 gap-3.5 lg:grid-cols-4">
        <section
          :aria-label="t('webui.admin.server.tile_known')"
          class="flex flex-col gap-1.5 rounded-[28px] bg-tile p-[22px] sm:p-[26px]"
        >
          <span class="text-small font-semibold text-mute">{{ t('webui.admin.server.tile_known') }}</span>
          <span
            class="font-display text-[34px] leading-none font-extrabold tracking-[-0.045em] tabular-nums sm:text-[40px]"
          >
            {{ compactNumber(data.known) }}
          </span>
          <span class="text-small text-ink-soft">{{ t('webui.admin.server.tile_known_hint') }}</span>
          <RouterLink
            v-if="can('users.view') && data.known"
            :to="{ name: 'adminUsers', query: { scope: 'remote', q: `server:${data.domain}` } }"
            class="mt-auto text-small font-semibold text-accent"
          >
            {{ t('webui.admin.server.see_accounts') }}
          </RouterLink>
        </section>
        <section
          :aria-label="t('webui.admin.server.tile_followed')"
          class="flex flex-col gap-1.5 rounded-[28px] bg-tile p-[22px] sm:p-[26px]"
        >
          <span class="text-small font-semibold text-mute">{{ t('webui.admin.server.tile_followed') }}</span>
          <span
            class="font-display text-[34px] leading-none font-extrabold tracking-[-0.045em] tabular-nums sm:text-[40px]"
          >
            {{ compactNumber(data.follows) }}
          </span>
          <span class="text-small text-ink-soft">{{ t('webui.admin.server.tile_followed_hint') }}</span>
        </section>
        <section
          :aria-label="t('webui.admin.server.tile_following')"
          class="flex flex-col gap-1.5 rounded-[28px] bg-tile p-[22px] sm:p-[26px]"
        >
          <span class="text-small font-semibold text-mute">{{ t('webui.admin.server.tile_following') }}</span>
          <span
            class="font-display text-[34px] leading-none font-extrabold tracking-[-0.045em] tabular-nums sm:text-[40px]"
          >
            {{ compactNumber(data.followers) }}
          </span>
          <span class="text-small text-ink-soft">{{ t('webui.admin.server.tile_following_hint') }}</span>
        </section>
        <section
          :aria-label="t('webui.admin.server.tile_rules')"
          class="flex flex-col gap-1.5 rounded-[28px] bg-tile p-[22px] sm:p-[26px]"
        >
          <span class="text-small font-semibold text-mute">{{ t('webui.admin.server.tile_rules') }}</span>
          <span
            class="font-display text-[34px] leading-none font-extrabold tracking-[-0.045em] tabular-nums sm:text-[40px]"
          >
            {{ compactNumber(data.moderated) }}
          </span>
          <span class="text-small text-ink-soft">{{ t('webui.admin.server.tile_rules_hint') }}</span>
        </section>
      </div>

      <div class="flex flex-wrap items-start gap-5">
        <div class="flex min-w-0 flex-[3_1_560px] flex-col gap-5">
          <section
            aria-labelledby="server-restrictions"
            class="flex flex-col rounded-[28px] bg-tile p-[22px] sm:p-[26px]"
          >
            <h2 id="server-restrictions" class="mb-2 text-title">{{ t('webui.admin.server.restrictions_title') }}</h2>
            <form class="flex flex-col" @submit.prevent="submit()">
              <div v-for="flag in FLAGS" :key="flag.key" class="flex items-center gap-3.5 border-t border-line py-3">
                <span class="flex flex-1 flex-col">
                  <span class="font-semibold">{{ flag.label }}</span>
                  <span class="text-small text-mute">{{ flag.hint }}</span>
                </span>
                <AdminSwitch
                  :checked="form[flag.key]"
                  :label="flag.label"
                  :disabled="flag.key !== 'blocked' && form.blocked"
                  @toggle="toggle(flag.key)"
                />
              </div>
              <label class="flex flex-col gap-1.5 border-t border-line py-3 font-semibold">
                {{ t('webui.admin.server.notes_label') }}
                <textarea
                  v-model="notes"
                  rows="3"
                  maxlength="500"
                  :placeholder="t('webui.admin.server.notes_placeholder')"
                  :class="textareaClass"
                  class="bg-surface font-normal"
                />
              </label>
              <div class="flex flex-wrap items-center gap-3 pt-1">
                <span v-if="saveError" class="flex-1 text-small text-like" role="alert">{{ saveError }}</span>
                <span v-else class="flex-1 text-small text-mute">{{ t('webui.admin.server.changes_hint') }}</span>
                <button
                  v-if="dirty"
                  type="button"
                  :class="textButton"
                  :disabled="save.isPending.value"
                  @click="reset(data)"
                >
                  {{ t('webui.admin.server.undo_changes') }}
                </button>
                <button type="submit" :class="primaryButton" :disabled="!dirty || save.isPending.value">
                  {{ save.isPending.value ? t('webui.common.saving') : t('webui.common.save') }}
                </button>
              </div>
            </form>
          </section>

          <section
            aria-labelledby="server-island"
            class="flex flex-col rounded-[28px] bg-tile p-[22px] sm:p-[26px]"
            data-island
          >
            <h2 id="server-island" class="mb-2 text-title">{{ t('webui.admin.server.island_title') }}</h2>
            <div class="flex items-center gap-3.5 border-t border-line py-3">
              <span class="flex flex-1 flex-col">
                <span class="font-semibold">{{ t('webui.admin.server.allow') }}</span>
                <span class="text-small text-mute">
                  {{ data.blocked ? t('webui.admin.server.allow_blocked_hint') : t('webui.admin.server.allow_hint') }}
                </span>
              </span>
              <AdminSwitch
                :checked="data.allowed"
                :label="t('webui.admin.server.allow')"
                :disabled="data.blocked || access.isPending.value"
                @toggle="setAccess({ allowed: !data.allowed })"
              />
            </div>
            <div class="flex items-center gap-3.5 border-t border-line py-3">
              <span class="flex flex-1 flex-col">
                <span class="font-semibold">{{ t('webui.admin.server.subdomains') }}</span>
                <span class="text-small text-mute">
                  {{ t('webui.admin.server.subdomains_hint', { domain: data.domain }) }}
                </span>
              </span>
              <AdminSwitch
                :checked="data.allow_subdomains"
                :label="t('webui.admin.server.subdomains')"
                :disabled="!data.allowed || access.isPending.value"
                @toggle="setAccess({ subdomains: !data.allow_subdomains })"
              />
            </div>
            <p v-if="accessError" class="text-small text-like" role="alert">{{ accessError }}</p>
          </section>

          <ModeratedProfilesPanel :domain="data.domain" compact />
        </div>

        <aside class="flex min-w-0 flex-[1_1_300px] flex-col gap-5">
          <section
            aria-labelledby="server-delivery"
            class="flex flex-col gap-3 rounded-[28px] bg-tile p-[22px] sm:p-[26px]"
          >
            <h2 id="server-delivery" class="text-title">{{ t('webui.admin.server.delivery_title') }}</h2>
            <span class="inline-flex items-center gap-2 text-body-lg font-semibold">
              <span class="size-2.5 rounded-full" :class="SERVER_STATE_DOTS[data.state]" aria-hidden="true" />
              {{
                data.blocked
                  ? t('webui.common.blocked')
                  : serverStateLabel(data.state === 'limited' ? 'healthy' : data.state, data.delivery)
              }}
            </span>
            <p class="text-small text-ink-soft">{{ delivery?.body }}</p>
            <dl v-if="delivery?.facts.length" class="m-0 flex flex-col">
              <div
                v-for="fact in delivery.facts"
                :key="fact.label"
                class="flex items-center justify-between gap-3 border-t border-line py-2 text-small"
              >
                <dt class="text-mute">{{ fact.label }}</dt>
                <dd class="m-0 font-semibold tabular-nums">{{ fact.value }}</dd>
              </div>
            </dl>
            <button
              v-if="data.delivery.state !== 'closed' && !data.blocked"
              type="button"
              :class="secondaryButton"
              class="self-start"
              :disabled="retry.isPending.value"
              @click="retryNow"
            >
              {{ retry.isPending.value ? t('webui.admin.server.retrying') : t('webui.admin.server.retry_now') }}
            </button>
            <p class="border-t border-line pt-3 text-caption text-mute">
              {{
                t('webui.admin.server.breaker_note', {
                  threshold: data.breaker.threshold,
                  span: formatSpan(data.breaker.max_backoff),
                  days: data.breaker.fail_after_days,
                })
              }}
            </p>
          </section>

          <section
            aria-labelledby="server-info"
            class="flex flex-col gap-2 rounded-[28px] bg-tile p-[22px] sm:p-[26px]"
          >
            <h2 id="server-info" class="text-title">{{ t('webui.admin.server.info_title') }}</h2>
            <dl class="m-0 flex flex-col">
              <div
                v-for="item in info"
                :key="item.label"
                class="flex items-center justify-between gap-3 border-t border-line py-2 text-small"
              >
                <dt class="text-mute">{{ item.label }}</dt>
                <dd class="m-0 min-w-0 truncate text-right font-semibold">{{ item.value }}</dd>
              </div>
            </dl>
            <button
              type="button"
              :class="textButton"
              class="self-start"
              :disabled="refresh.isPending.value || data.blocked"
              @click="refreshInfo"
            >
              {{ refresh.isPending.value ? t('webui.admin.server.refreshing') : t('webui.admin.server.refresh_info') }}
            </button>
          </section>
        </aside>
      </div>
    </template>

    <ConfirmModal
      v-if="confirmingBlock && data"
      :title="t('webui.admin.server.block_domain', { domain: data.domain })"
      :body="
        data.allowed
          ? t('webui.admin.server.block_body_allowed', { domain: data.domain })
          : t('webui.admin.server.block_body', { domain: data.domain })
      "
      :confirm-label="t('webui.common.block')"
      :pending-label="t('webui.common.blocking')"
      tone="danger"
      :pending="save.isPending.value"
      :error="saveError"
      @confirm="submit(true)"
      @close="confirmingBlock = false"
    />
    <ServerBlockModal
      v-if="blockingUnknown"
      :domain="domain"
      @saved="((blockingUnknown = false), server.refetch())"
      @close="blockingUnknown = false"
    />
  </div>
</template>
