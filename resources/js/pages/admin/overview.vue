<script setup lang="ts">
import { computed, ref } from 'vue'
import { I18nT, useI18n } from 'vue-i18n'
import { RouterLink } from 'vue-router'
import AdminStatTile from '@/components/admin/AdminStatTile.vue'
import ChoiceChips from '@/components/Settings/ChoiceChips.vue'
import { useAdminCounts, useAdminOverview, useAdminSession, useRegistrationMode } from '@/composables/useAdmin'
import { appConfig } from '@/lib/config'
import { getErrorMessage } from '@/lib/http'
import type { AdminCountKey, RegistrationMode } from '@/types/admin'
import { COUNT_LABELS, compactNumber, resolveNav, RULE_TYPE_LABELS } from '@/utils/admin'
import { formatBytes, formatCount, timeAgo } from '@/utils/format'
const { t } = useI18n()

const { session } = useAdminSession()
const overview = useAdminOverview()
const counts = useAdminCounts()
const registration = useRegistrationMode()
const registrationError = ref('')

const data = computed(() => overview.data.value ?? null)
const today = new Intl.DateTimeFormat(undefined, { weekday: 'long', month: 'long', day: 'numeric' }).format(new Date())

const COUNT_ORDER: AdminCountKey[] = ['reports', 'autospam', 'appeals', 'onboarding', 'email', 'messages', 'apps']

interface QueueLink {
  to: { name: string; query?: Record<string, string> } | null
  href: string | null
}

const queueLinks = computed<Partial<Record<AdminCountKey, QueueLink>>>(() => {
  if (!session.value) {
    return {}
  }
  const links: Partial<Record<AdminCountKey, QueueLink>> = {}
  for (const item of resolveNav(session.value).flatMap((section) => section.items)) {
    if (item.count && (item.route || item.href)) {
      links[item.count] = item.route ? { to: { name: item.route }, href: null } : { to: null, href: item.href }
    }
  }
  links.email = { to: { name: 'adminUsers', query: { email_checks: '1' } }, href: null }
  return links
})

const queues = computed(() => {
  const source = counts.data.value ?? data.value?.counts ?? {}
  return COUNT_ORDER.filter((key) => source[key] !== undefined).map((key) => ({
    key,
    label: COUNT_LABELS[key],
    count: source[key] ?? 0,
    to: queueLinks.value[key]?.to ?? null,
    href: queueLinks.value[key]?.href ?? null,
  }))
})
const queueTotal = computed(() => queues.value.reduce((total, queue) => total + queue.count, 0))

const bars = computed(() => {
  const series = data.value?.people?.series ?? []
  const max = Math.max(1, ...series.map((point) => point.count))
  return series.map((point, index) => ({
    date: point.date,
    count: point.count,
    height: Math.max(4, Math.round((point.count / max) * 100)),
    last: index === series.length - 1,
  }))
})
const barsLabel = computed(() => {
  const series = data.value?.people?.series ?? []
  if (!series.length) {
    return ''
  }
  const total = series.reduce((sum, point) => sum + point.count, 0)
  const peak = series.reduce((best, point) => (point.count > best.count ? point : best), series[0])
  return t('webui.admin.overview.bars_label', { count: formatCount(total), peak: formatCount(peak.count) })
})

const firstRun = computed(() => !!data.value && !data.value.updated_at)
const freshness = computed(() => {
  const value = data.value
  if (!value || !value.updated_at) {
    return ''
  }
  return value.refreshing
    ? t('webui.admin.overview.freshness_updating', { time: timeAgo(value.updated_at) })
    : t('webui.admin.overview.freshness_updated', { time: timeAgo(value.updated_at) })
})

const storageTotal = computed(() => {
  const storage = data.value?.storage
  return storage ? (storage.local ?? 0) + (storage.remote ?? 0) : 0
})
const storageLocalShare = computed(() => {
  const storage = data.value?.storage
  return storage && storageTotal.value ? Math.round(((storage.local ?? 0) / storageTotal.value) * 100) : 0
})

const registrationOptions = computed<{ key: RegistrationMode; label: string }[]>(() => [
  { key: 'open', label: t('webui.common.open') },
  { key: 'filtered', label: t('webui.admin.overview.registration_approval') },
  { key: 'closed', label: t('webui.admin.overview.registration_closed') },
])
const registrationHints = computed<Record<RegistrationMode, string>>(() => ({
  open: t('webui.admin.overview.registration_open_hint'),
  filtered: t('webui.admin.overview.registration_filtered_hint'),
  closed: t('webui.admin.overview.registration_closed_hint'),
}))

const registrationMode = computed<RegistrationMode>({
  get: () => data.value?.server?.registration ?? 'open',
  set: (value) => {
    registrationError.value = ''
    registration.mutate(value, {
      onError: (error) => {
        registrationError.value = getErrorMessage(error, t('webui.admin.overview.registration_failed'))
      },
    })
  },
})

function ruleLabel(rule: { type: string; pattern: string; match_type: string }): string {
  const type = RULE_TYPE_LABELS[rule.type] ?? rule.type
  return rule.type === 'asn'
    ? t('webui.admin.overview.rule_asn', { type, pattern: rule.pattern })
    : t('webui.admin.overview.rule_pattern', { type, pattern: rule.pattern })
}
</script>

<template>
  <div class="mx-auto flex w-full max-w-[1320px] flex-col gap-6">
    <div class="flex flex-wrap items-end gap-x-6 gap-y-2">
      <h1 class="flex-1 font-display text-[44px] leading-none font-extrabold tracking-[-0.05em] sm:text-[56px]">
        {{ t('webui.admin.overview.title') }}
      </h1>
      <span class="text-body text-mute">
        {{ today }}
        <template v-if="freshness">· {{ freshness }}</template>
      </span>
    </div>

    <div v-if="overview.isError.value && !data" class="rounded-[32px] bg-tile p-8">
      <p class="text-body-lg font-semibold">{{ t('webui.admin.overview.load_failed') }}</p>
      <p class="mt-1 text-body text-mute">{{ getErrorMessage(overview.error.value) }}</p>
      <button
        type="button"
        class="mt-4 text-small font-semibold text-accent"
        :disabled="overview.isFetching.value"
        @click="overview.refetch()"
      >
        {{ t('webui.common.try_again') }}
      </button>
    </div>

    <div v-else-if="!data" class="grid grid-cols-1 gap-3.5 md:grid-cols-2 xl:grid-cols-4" aria-busy="true">
      <div class="h-[380px] rounded-[32px] bg-tile md:col-span-2 xl:row-span-2" />
      <div class="h-[180px] rounded-[32px] bg-tile md:col-span-2" />
      <div class="h-[180px] rounded-[32px] bg-tile" />
      <div class="h-[180px] rounded-[32px] bg-tile" />
    </div>

    <div v-else class="grid grid-flow-dense grid-cols-1 gap-3.5 md:grid-cols-2 xl:grid-cols-4">
      <section
        v-if="firstRun"
        role="status"
        class="flex flex-col gap-1 rounded-[32px] bg-tile p-[26px] md:col-span-2 xl:col-span-4"
      >
        <span class="text-body-lg font-semibold">{{ t('webui.admin.overview.first_run_title') }}</span>
        <span class="text-body text-mute">
          {{ t('webui.admin.overview.first_run_body') }}
        </span>
      </section>

      <section
        v-if="data.people"
        :aria-label="t('webui.admin.overview.people_label')"
        class="flex min-h-[380px] flex-col gap-2.5 rounded-[32px] bg-ink p-7 text-bg sm:p-8 md:col-span-2 xl:row-span-2"
      >
        <span class="text-[15px] font-semibold opacity-75">
          {{ t('webui.admin.overview.people_title', { domain: appConfig.domain }) }}
        </span>
        <span
          class="font-display text-[clamp(64px,9vw,112px)] leading-[0.95] font-extrabold tracking-[-0.06em] tabular-nums"
        >
          {{ formatCount(data.people.total) }}
        </span>
        <I18nT keypath="webui.admin.overview.people_note" tag="span" scope="global" class="text-body-lg">
          <template #today>
            <strong class="font-semibold">+{{ formatCount(data.people.today) }}</strong>
          </template>
          <template #week>
            <strong class="font-semibold">+{{ formatCount(data.people.week) }}</strong>
          </template>
          <template #active>{{ formatCount(data.people.active) }}</template>
        </I18nT>
        <div role="img" :aria-label="barsLabel" class="flex min-h-[110px] flex-1 items-end gap-1 pt-4">
          <span
            v-for="bar in bars"
            :key="bar.date"
            class="flex-1 rounded-t-[4px]"
            :class="bar.last ? 'bg-bg' : 'bg-mute'"
            :style="{ height: `${bar.height}%` }"
          />
        </div>
      </section>

      <section
        v-if="queues.length"
        aria-labelledby="admin-needs-you"
        class="flex flex-col gap-4 rounded-[32px] bg-tile p-[26px] md:col-span-2"
      >
        <div class="flex items-baseline justify-between gap-3">
          <h2 id="admin-needs-you" class="text-title">{{ t('webui.admin.overview.needs_title') }}</h2>
          <span class="text-small text-mute">
            {{
              queueTotal
                ? t('webui.admin.overview.needs_waiting', { count: formatCount(queueTotal) })
                : t('webui.admin.overview.needs_clear')
            }}
          </span>
        </div>
        <div class="grid grid-cols-2 gap-2 sm:grid-cols-3">
          <component
            :is="queue.to ? RouterLink : queue.href ? 'a' : 'div'"
            v-for="queue in queues"
            :key="queue.key"
            v-bind="queue.to ? { to: queue.to } : queue.href ? { href: queue.href } : {}"
            class="flex flex-col gap-0.5 rounded-[20px] bg-surface px-4 py-3.5"
            :class="queue.to || queue.href ? 'hover:bg-screen' : ''"
          >
            <span class="font-display text-[34px] leading-tight font-extrabold tracking-[-0.04em] tabular-nums">
              {{ formatCount(queue.count) }}
            </span>
            <span class="flex items-center gap-1.5 text-small font-semibold text-ink-soft">
              <span v-if="queue.count" aria-hidden="true" class="size-2 rounded-full bg-accent" />
              {{ queue.label }}
            </span>
          </component>
        </div>
      </section>

      <AdminStatTile
        v-if="data.posts"
        :label="t('webui.common.posts')"
        :value="compactNumber(data.posts.total)"
        :sub="t('webui.admin.overview.posts_sub', { count: formatCount(data.posts.today) })"
      />

      <AdminStatTile
        v-if="data.servers"
        :label="t('webui.admin.overview.servers_title')"
        :value="compactNumber(data.servers.known)"
        :sub="
          data.servers.paused
            ? t('webui.admin.overview.servers_paused', { count: formatCount(data.servers.paused) })
            : t('webui.admin.overview.servers_ok')
        "
      />

      <section
        v-if="data.networks"
        aria-labelledby="admin-networks"
        class="flex flex-col gap-3.5 rounded-[32px] bg-tile p-[26px] md:col-span-2"
      >
        <div class="flex items-baseline justify-between gap-3">
          <h2 id="admin-networks" class="text-title">{{ t('webui.admin.overview.networks_title') }}</h2>
          <span class="flex shrink-0 items-baseline gap-3 text-small">
            <span class="text-mute">{{ t('webui.admin.overview.networks_week') }}</span>
            <RouterLink :to="{ name: 'adminNetworks', query: { range: '7' } }" class="font-semibold text-accent">
              {{ t('webui.admin.overview.all_networks') }}
            </RouterLink>
          </span>
        </div>
        <p v-if="!data.networks.items.length" class="text-body text-mute">
          {{ t('webui.admin.overview.networks_empty') }}
        </p>
        <ul v-else class="flex flex-col gap-3">
          <li
            v-for="network in data.networks.items"
            :key="network.asn"
            class="grid grid-cols-[minmax(0,180px)_1fr_44px] items-center gap-3.5 text-body"
          >
            <RouterLink
              :to="{ name: 'adminNetwork', params: { asn: String(network.asn) } }"
              class="truncate font-semibold hover:underline"
              :title="network.label ?? undefined"
            >
              AS{{ network.asn }} {{ network.label ?? '' }}
            </RouterLink>
            <span class="h-2.5 overflow-hidden rounded-full bg-screen">
              <span class="block h-full rounded-full bg-ink" :style="{ width: `${Math.max(2, network.share)}%` }" />
            </span>
            <span class="text-right text-ink-soft tabular-nums">{{ network.share }}%</span>
          </li>
        </ul>
      </section>

      <AdminStatTile
        v-if="data.queues"
        :label="t('webui.admin.overview.queues_title')"
        :value="data.queues.per_minute === null ? t('webui.common.off') : compactNumber(data.queues.per_minute)"
        :sub="
          data.queues.per_minute === null
            ? t('webui.admin.overview.queues_no_horizon')
            : t(
                data.queues.failed_capped
                  ? 'webui.admin.overview.queues_sub_capped'
                  : 'webui.admin.overview.queues_sub',
                { count: formatCount(data.queues.failed) },
              )
        "
      >
        <RouterLink :to="{ name: 'adminQueues' }" class="mt-auto pt-3 text-small font-semibold text-accent">
          {{ t('webui.admin.overview.open_queues') }}
        </RouterLink>
      </AdminStatTile>

      <AdminStatTile
        v-if="data.storage"
        :label="t('webui.admin.overview.storage_title')"
        :value="formatBytes(storageTotal)"
      >
        <span
          aria-hidden="true"
          class="mt-2 flex h-3 overflow-hidden rounded-full bg-screen"
          :class="storageTotal ? '' : 'opacity-50'"
        >
          <span class="bg-ink" :style="{ width: `${storageLocalShare}%` }" />
          <span class="bg-dim" :style="{ width: `${100 - storageLocalShare}%` }" />
        </span>
        <span class="text-small text-ink-soft">
          {{
            t('webui.admin.overview.storage_split', {
              local: formatBytes(data.storage.local ?? 0),
              remote: formatBytes(data.storage.remote ?? 0),
            })
          }}
        </span>
        <span v-if="data.storage.updated_at" class="text-small text-mute">
          {{ t('webui.admin.overview.storage_counted', { time: timeAgo(data.storage.updated_at) }) }}
        </span>
      </AdminStatTile>
      <AdminStatTile
        v-else-if="data.storage === null"
        :label="t('webui.admin.overview.storage_title')"
        :value="t('webui.admin.overview.storage_counting')"
        :sub="t('webui.admin.overview.storage_counting_hint')"
      />

      <section
        v-if="data.signups"
        aria-labelledby="admin-signups"
        class="flex flex-wrap items-center gap-5 rounded-[32px] bg-tile p-[26px] md:col-span-2"
      >
        <div class="flex min-w-[200px] flex-1 flex-col gap-1">
          <h2 id="admin-signups" class="text-label text-mute">{{ t('webui.admin.overview.signups_title') }}</h2>
          <span class="font-display text-[44px] leading-none font-extrabold tracking-[-0.05em] sm:text-[52px]">
            {{ compactNumber(data.signups.stopped) }}
          </span>
          <span class="text-body text-ink-soft">{{ t('webui.admin.overview.signups_stopped') }}</span>
        </div>
        <ul v-if="data.signups.rules.length" class="flex min-w-[240px] flex-1 flex-col gap-2 text-body">
          <li
            v-for="rule in data.signups.rules"
            :key="rule.id"
            class="flex justify-between gap-3 rounded-[14px] bg-surface px-3.5 py-2.5"
          >
            <span class="truncate font-semibold">{{ ruleLabel(rule) }}</span>
            <span class="shrink-0 text-mute tabular-nums">{{ formatCount(rule.hits) }}</span>
          </li>
        </ul>
        <p v-else class="min-w-[240px] flex-1 text-body text-mute">{{ t('webui.admin.overview.signups_empty') }}</p>
      </section>

      <section
        v-if="data.server"
        aria-labelledby="admin-server"
        class="flex flex-wrap items-center gap-5 rounded-[32px] bg-tile p-[26px] md:col-span-2"
      >
        <div class="flex min-w-[180px] flex-1 flex-col gap-1">
          <h2 id="admin-server" class="text-label text-mute">Pixelfed</h2>
          <span class="font-display text-[44px] leading-none font-extrabold tracking-[-0.05em] sm:text-[52px]">
            {{ data.server.version }}
          </span>
          <span class="text-body text-ink-soft">
            {{ t('webui.admin.overview.server_version', { domain: appConfig.domain }) }}
          </span>
        </div>
        <div class="flex min-w-[240px] flex-1 flex-col gap-2 rounded-[20px] bg-surface p-3.5">
          <span id="admin-registration" class="px-1 text-label">{{ t('webui.admin.overview.signups_label') }}</span>
          <ChoiceChips
            v-model="registrationMode"
            :options="registrationOptions"
            :label="t('webui.admin.overview.signups_label')"
            :disabled="registration.isPending.value"
          />
          <span class="px-1 text-small" :class="registrationError ? 'text-like' : 'text-mute'" aria-live="polite">
            {{ registrationError || registrationHints[registrationMode] }}
          </span>
        </div>
      </section>
    </div>
  </div>
</template>
