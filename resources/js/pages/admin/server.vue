<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue'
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

type Flag = 'blocked' | 'unlisted' | 'sensitive'

const FLAGS: { key: Flag; label: string; hint: string }[] = [
  {
    key: 'blocked',
    label: 'Block',
    hint: 'Nothing is sent there or accepted from there, and its people and posts are hidden here.',
  },
  {
    key: 'unlisted',
    label: 'Hide from public feeds',
    hint: 'New posts from there stay out of public and network feeds.',
  },
  { key: 'sensitive', label: 'Mark posts sensitive', hint: 'New posts from there are shown behind a warning.' },
]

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
    s.first_seen_at ? `first seen ${formatDate(s.first_seen_at)}` : '',
    s.last_seen_at ? `last activity ${timeAgo(s.last_seen_at)}` : 'no activity yet',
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
  let body = 'Deliveries are going through.'

  if (s.blocked) {
    body = 'Nothing is delivered while this server is blocked.'
  } else if (d.state === 'failing') {
    body = `The last ${d.failures} deliveries failed. Delivery pauses after ${s.breaker.threshold} in a row.`
  } else if (d.state === 'open') {
    body = `Paused after ${d.failures} failures in a row. Nothing is sent until the next try.`
  } else if (d.state === 'half_open') {
    body = 'The pause is over. The next delivery is a test, and one success clears it.'
  } else if (d.state === 'failed') {
    body = `Stopped after ${s.breaker.fail_after_days} days without an answer. It starts again when this server sends us something, or when you retry.`
  }

  if (d.state !== 'closed') {
    facts.push({ label: 'Failures in a row', value: formatCount(d.failures) })
    if (s.last_error) {
      facts.push({ label: 'Last error', value: s.last_error })
    }
  }
  if (d.down_since) {
    facts.push({ label: 'Down since', value: clockTime(d.down_since) })
  }
  if (d.next_attempt_at) {
    facts.push({ label: 'Next try', value: clockTime(d.next_attempt_at) })
  }
  if (d.failed_at) {
    facts.push({ label: 'Stopped', value: formatDate(d.failed_at) })
  }

  return { body, facts }
})

const info = computed(() => {
  const s = data.value
  if (!s) {
    return []
  }
  return [
    { label: 'Name', value: s.name || 'Not shared' },
    { label: 'Software', value: softwareLabel(s.software) },
    { label: 'Info updated', value: s.nodeinfo_at ? timeAgo(s.nodeinfo_at) : 'Never' },
    { label: 'Added', value: s.manually_added ? 'By staff' : 'When it first talked to us' },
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
              ? `${value.domain} is blocked.`
              : `${value.domain} is no longer blocked.`
            : 'Saved.',
        )
      },
      onError: (error) => {
        saveError.value = getErrorMessage(error, 'That change could not be saved.')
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
            ? `${value.domain} is no longer allowed.`
            : value.allow_subdomains
              ? `${value.domain} and its subdomains are allowed.`
              : `${value.domain} is allowed.`,
        ),
      onError: (error) => {
        accessError.value = getErrorMessage(error, 'That change could not be saved.')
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
    onSuccess: () => showNotice(`Deliveries to ${s.domain} start again.`),
    onError: (error) => showNotice(getErrorMessage(error, 'That server could not be retried.')),
  })
}

function refreshInfo() {
  const s = data.value
  if (!s || refresh.isPending.value) {
    return
  }
  refresh.mutate(s.domain, {
    onSuccess: () => showNotice('Asking the server for fresh info. Check back in a minute.'),
    onError: (error) => showNotice(getErrorMessage(error, 'The info could not be refreshed.')),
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
      Servers
    </RouterLink>

    <div v-if="missing" class="flex flex-col items-start gap-2 rounded-[32px] bg-tile p-10">
      <span class="font-display text-title">We have not talked to {{ domain }}</span>
      <span class="text-body text-mute">
        It shows up here once someone here follows a person there, or it sends us something. You can still block it
        ahead of time.
      </span>
      <button type="button" :class="primaryButton" class="mt-2" @click="blockingUnknown = true">
        Block {{ domain }}
      </button>
    </div>

    <div v-else-if="server.isError.value && !data" class="rounded-[32px] bg-tile p-8">
      <p class="text-body-lg font-semibold">This server could not be loaded.</p>
      <p class="mt-1 text-body text-mute">{{ getErrorMessage(server.error.value) }}</p>
      <button type="button" :class="textButton" @click="server.refetch()">Try again</button>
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
            Visit
            <AppIcon name="open-outline" :size="16" />
          </a>
        </div>
      </div>

      <p v-if="data.blocked" class="rounded-[28px] bg-ink px-[22px] py-5 text-bg" role="status">
        <span class="block font-semibold">Blocked</span>
        <span class="text-body opacity-75">Nothing is sent to or accepted from {{ data.domain }}.</span>
      </p>

      <p
        v-if="notice"
        role="status"
        class="inline-flex min-h-10 items-center self-start rounded-full bg-tile px-4 py-2 text-body font-semibold"
      >
        {{ notice }}
      </p>

      <div class="grid grid-cols-2 gap-3.5 lg:grid-cols-4">
        <section aria-label="Known accounts" class="flex flex-col gap-1.5 rounded-[28px] bg-tile p-[22px] sm:p-[26px]">
          <span class="text-small font-semibold text-mute">Known accounts</span>
          <span
            class="font-display text-[34px] leading-none font-extrabold tracking-[-0.045em] tabular-nums sm:text-[40px]"
          >
            {{ compactNumber(data.known) }}
          </span>
          <span class="text-small text-ink-soft">People from there we have seen</span>
          <RouterLink
            v-if="can('users.view') && data.known"
            :to="{ name: 'adminUsers', query: { scope: 'remote', q: `server:${data.domain}` } }"
            class="mt-auto text-small font-semibold text-accent"
          >
            See accounts
          </RouterLink>
        </section>
        <section aria-label="Followed here" class="flex flex-col gap-1.5 rounded-[28px] bg-tile p-[22px] sm:p-[26px]">
          <span class="text-small font-semibold text-mute">Followed here</span>
          <span
            class="font-display text-[34px] leading-none font-extrabold tracking-[-0.045em] tabular-nums sm:text-[40px]"
          >
            {{ compactNumber(data.follows) }}
          </span>
          <span class="text-small text-ink-soft">Follows from people here</span>
        </section>
        <section
          aria-label="Following people here"
          class="flex flex-col gap-1.5 rounded-[28px] bg-tile p-[22px] sm:p-[26px]"
        >
          <span class="text-small font-semibold text-mute">Following people here</span>
          <span
            class="font-display text-[34px] leading-none font-extrabold tracking-[-0.045em] tabular-nums sm:text-[40px]"
          >
            {{ compactNumber(data.followers) }}
          </span>
          <span class="text-small text-ink-soft">Follows from people there</span>
        </section>
        <section aria-label="Profile rules" class="flex flex-col gap-1.5 rounded-[28px] bg-tile p-[22px] sm:p-[26px]">
          <span class="text-small font-semibold text-mute">Profile rules</span>
          <span
            class="font-display text-[34px] leading-none font-extrabold tracking-[-0.045em] tabular-nums sm:text-[40px]"
          >
            {{ compactNumber(data.moderated) }}
          </span>
          <span class="text-small text-ink-soft">People from there with their own rules</span>
        </section>
      </div>

      <div class="flex flex-wrap items-start gap-5">
        <div class="flex min-w-0 flex-[3_1_560px] flex-col gap-5">
          <section
            aria-labelledby="server-restrictions"
            class="flex flex-col rounded-[28px] bg-tile p-[22px] sm:p-[26px]"
          >
            <h2 id="server-restrictions" class="mb-2 text-title">Restrictions</h2>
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
                Notes for staff
                <textarea
                  v-model="notes"
                  rows="3"
                  maxlength="500"
                  placeholder="Why this server is restricted, with a link to the report if there is one"
                  :class="textareaClass"
                  class="bg-surface font-normal"
                />
              </label>
              <div class="flex flex-wrap items-center gap-3 pt-1">
                <span v-if="saveError" class="flex-1 text-small text-like" role="alert">{{ saveError }}</span>
                <span v-else class="flex-1 text-small text-mute">Changes apply to new posts from there.</span>
                <button
                  v-if="dirty"
                  type="button"
                  :class="textButton"
                  :disabled="save.isPending.value"
                  @click="reset(data)"
                >
                  Undo changes
                </button>
                <button type="submit" :class="primaryButton" :disabled="!dirty || save.isPending.value">
                  {{ save.isPending.value ? 'Saving' : 'Save' }}
                </button>
              </div>
            </form>
          </section>

          <section
            aria-labelledby="server-island"
            class="flex flex-col rounded-[28px] bg-tile p-[22px] sm:p-[26px]"
            data-island
          >
            <h2 id="server-island" class="mb-2 text-title">Island mode</h2>
            <div class="flex items-center gap-3.5 border-t border-line py-3">
              <span class="flex flex-1 flex-col">
                <span class="font-semibold">Allow</span>
                <span class="text-small text-mute">
                  {{
                    data.blocked
                      ? 'Unblock this server to allow it.'
                      : 'Island mode only federates with allowed servers.'
                  }}
                </span>
              </span>
              <AdminSwitch
                :checked="data.allowed"
                label="Allow"
                :disabled="data.blocked || access.isPending.value"
                @toggle="setAccess({ allowed: !data.allowed })"
              />
            </div>
            <div class="flex items-center gap-3.5 border-t border-line py-3">
              <span class="flex flex-1 flex-col">
                <span class="font-semibold">Include subdomains</span>
                <span class="text-small text-mute">
                  Also allows servers under {{ data.domain }}, like social.{{ data.domain }}.
                </span>
              </span>
              <AdminSwitch
                :checked="data.allow_subdomains"
                label="Include subdomains"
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
            <h2 id="server-delivery" class="text-title">Delivery</h2>
            <span class="inline-flex items-center gap-2 text-body-lg font-semibold">
              <span class="size-2.5 rounded-full" :class="SERVER_STATE_DOTS[data.state]" aria-hidden="true" />
              {{
                data.blocked
                  ? 'Blocked'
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
              {{ retry.isPending.value ? 'Retrying' : 'Retry now' }}
            </button>
            <p class="border-t border-line pt-3 text-caption text-mute">
              Delivery pauses after {{ data.breaker.threshold }} failures in a row, waits up to
              {{ formatSpan(data.breaker.max_backoff) }} between tries, and stops after
              {{ data.breaker.fail_after_days }} days without an answer.
            </p>
          </section>

          <section
            aria-labelledby="server-info"
            class="flex flex-col gap-2 rounded-[28px] bg-tile p-[22px] sm:p-[26px]"
          >
            <h2 id="server-info" class="text-title">Server info</h2>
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
              {{ refresh.isPending.value ? 'Refreshing' : 'Refresh info' }}
            </button>
          </section>
        </aside>
      </div>
    </template>

    <ConfirmModal
      v-if="confirmingBlock && data"
      :title="`Block ${data.domain}`"
      :body="`Nothing is sent to or accepted from ${data.domain}, and its people and posts are hidden here. Follows between people here and there stop working.${data.allowed ? ' It also comes off the allowlist.' : ''} You can unblock it later.`"
      confirm-label="Block"
      pending-label="Blocking"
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
