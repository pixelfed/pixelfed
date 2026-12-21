<script setup lang="ts">
import { useQueryClient } from '@tanstack/vue-query'
import { computed, ref, watch } from 'vue'
import { I18nT, useI18n } from 'vue-i18n'
import { RouterLink, useRoute } from 'vue-router'
import { keys } from '@/api/keys'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import EmojiText from '@/components/EmojiText.vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import SelectInput from '@/components/Settings/SelectInput.vue'
import AdminSwitch from '@/components/admin/AdminSwitch.vue'
import { useAdminSession } from '@/composables/useAdmin'
import { useAdminNetwork, useAdminUsers } from '@/composables/useAdminPeople'
import { useCreateSignupRules, useDeleteSignupRule, useUpdateSignupRule } from '@/composables/useAdminSignups'
import { getErrorMessage, getErrorStatus } from '@/lib/http'
import type { SignupExpiry, SignupRule } from '@/types/admin'
import { compactNumber, SIGNUP_EXPIRY_OPTIONS, toneFor, USER_STATUS } from '@/utils/admin'
import { primaryButton, secondaryButton, textareaClass, textButton } from '@/utils/form'
import { formatCount, formatDate, timeAgo } from '@/utils/format'
const { t } = useI18n()

const WEEKDAY = new Intl.DateTimeFormat(undefined, { month: 'short', day: 'numeric' })

const route = useRoute()
const queryClient = useQueryClient()
const { can } = useAdminSession()

const asn = computed(() => (typeof route.params.asn === 'string' ? route.params.asn : ''))
const network = useAdminNetwork(asn)
const accountsPage = ref(1)
const accounts = useAdminUsers(() => ({ filter: 'all', q: '', page: accountsPage.value, network: asn.value }))

const createRule = useCreateSignupRules()
const updateRule = useUpdateSignupRule()
const deleteRule = useDeleteSignupRule()

const blocking = ref(false)
const removing = ref(false)
const blockNote = ref('')
const blockExpiry = ref('never')
const blockLogins = ref(false)
const blockError = ref('')
const ruleError = ref('')

const data = computed(() => network.data.value ?? null)
const missing = computed(() => network.isError.value && getErrorStatus(network.error.value) === 404)
const rule = computed<SignupRule | null>(() => {
  const value = data.value?.rule
  return value && 'pattern' in value ? value : null
})
const ruleState = computed(() => data.value?.rule ?? null)
const canBlock = computed(() => !!data.value?.can.block && can('signups'))
const title = computed(() => `AS${asn.value}`)

const subtitle = computed(() => {
  const d = data.value
  if (!d) {
    return ''
  }
  const parts = [d.label ?? (d.known ? '' : t('webui.admin.network.unknown_org')), d.domain, d.country?.name].filter(
    Boolean,
  )
  return parts.join(' · ')
})

const removedShare = computed(() => {
  const s = data.value?.signups
  return s && s.total ? Math.round((s.removed / s.total) * 100) : 0
})

const bars = computed(() => {
  const series = data.value?.series ?? []
  const max = Math.max(1, ...series.map((day) => day.count))
  return series.map((day, i) => ({
    ...day,
    height: day.count ? Math.max(6, Math.round((day.count / max) * 116)) : 3,
    today: i === series.length - 1,
  }))
})

const firstDay = computed(() => {
  const day = data.value?.series[0]?.date
  return day ? WEEKDAY.format(new Date(`${day}T12:00:00`)) : ''
})

const ruleStatus = computed(() => {
  const state = ruleState.value
  if (!state) {
    return {
      label: t('webui.admin.network.rule_allowed'),
      body: t('webui.admin.network.rule_allowed_body', { asn: title.value }),
    }
  }
  if (state.status === 'active') {
    return {
      label: state.block_logins ? t('webui.admin.network.rule_blocked_all') : t('webui.admin.network.rule_blocked'),
      body: state.block_logins
        ? t('webui.admin.network.rule_blocked_all_body', { asn: title.value })
        : t('webui.admin.network.rule_blocked_body', { asn: title.value }),
    }
  }
  if (state.status === 'expired') {
    return {
      label: t('webui.admin.network.rule_expired'),
      body: t('webui.admin.network.rule_expired_body', { asn: title.value }),
    }
  }
  return {
    label: t('webui.admin.network.rule_paused'),
    body: t('webui.admin.network.rule_paused_body', { asn: title.value }),
  }
})

const accountRows = computed(() => accounts.data.value?.data ?? [])
const accountsMeta = computed(() => accounts.data.value?.meta ?? null)

function refresh() {
  void queryClient.invalidateQueries({ queryKey: keys.adminNetworks() })
}

function openBlock() {
  blockNote.value = data.value?.label ? `${title.value} ${data.value.label}` : title.value
  blockExpiry.value = 'never'
  blockLogins.value = false
  blockError.value = ''
  createRule.reset()
  blocking.value = true
}

function expiry(): SignupExpiry {
  return SIGNUP_EXPIRY_OPTIONS.find((option) => option.key === blockExpiry.value)?.key ?? 'never'
}

function confirmBlock() {
  blockError.value = ''
  createRule.mutate(
    {
      type: 'asn',
      match_type: 'exact',
      patterns: title.value,
      note: blockNote.value.trim(),
      expires: expiry(),
      block_logins: blockLogins.value,
    },
    {
      onSuccess: () => {
        blocking.value = false
        refresh()
      },
      onError: (error) => {
        blockError.value = getErrorMessage(error, t('webui.admin.network.block_failed'))
      },
    },
  )
}

function toggleRule(field: 'is_active' | 'block_logins') {
  const current = rule.value
  if (!current) {
    return
  }
  ruleError.value = ''
  updateRule.mutate(
    { id: current.id, input: { [field]: !current[field] } },
    {
      onSuccess: () => refresh(),
      onError: (error) => {
        ruleError.value = getErrorMessage(error, t('webui.admin.network.rule_save_failed'))
      },
    },
  )
}

function confirmRemove() {
  const current = rule.value
  if (!current) {
    return
  }
  ruleError.value = ''
  deleteRule.mutate(current.id, {
    onSuccess: () => {
      removing.value = false
      refresh()
    },
    onError: (error) => {
      ruleError.value = getErrorMessage(error, t('webui.admin.network.remove_failed'))
      removing.value = false
    },
  })
}

watch(asn, () => {
  accountsPage.value = 1
})
</script>

<template>
  <div class="mx-auto flex w-full max-w-[1320px] flex-col gap-6">
    <RouterLink :to="{ name: 'adminNetworks' }" :class="textButton" class="-mb-2 gap-1.5 self-start text-ink-soft">
      <AppIcon name="chevron-back" :size="16" />
      {{ t('webui.admin.network.back') }}
    </RouterLink>

    <div v-if="missing" class="flex flex-col items-start gap-2 rounded-[32px] bg-tile p-10">
      <span class="font-display text-title">{{ t('webui.admin.network.missing_title', { asn: title }) }}</span>
      <span class="text-body text-mute">
        {{ t('webui.admin.network.missing_body') }}
      </span>
    </div>

    <div v-else-if="network.isError.value && !data" class="rounded-[32px] bg-tile p-8">
      <p class="text-body-lg font-semibold">{{ t('webui.admin.network.load_failed') }}</p>
      <p class="mt-1 text-body text-mute">{{ getErrorMessage(network.error.value) }}</p>
      <button type="button" :class="textButton" @click="network.refetch()">{{ t('webui.common.try_again') }}</button>
    </div>

    <div v-else-if="!data" class="flex flex-col gap-4" aria-busy="true">
      <div class="h-[72px] w-2/3 rounded-[20px] bg-tile" />
      <div class="grid grid-cols-2 gap-3.5 lg:grid-cols-4">
        <div v-for="n in 4" :key="n" class="h-[120px] rounded-[28px] bg-tile" />
      </div>
      <div class="h-[240px] rounded-[28px] bg-tile" />
    </div>

    <template v-else>
      <div class="flex flex-wrap items-end gap-x-6 gap-y-4">
        <div class="flex min-w-0 flex-[1_1_420px] items-center gap-4">
          <span
            class="flex size-14 shrink-0 items-center justify-center rounded-[16px]"
            :class="toneFor(title)"
            aria-hidden="true"
          >
            <AppIcon name="git-network-outline" :size="26" />
          </span>
          <div class="flex min-w-0 flex-col gap-1.5">
            <h1 class="font-display text-[32px] leading-none font-extrabold tracking-[-0.045em] sm:text-[44px]">
              {{ title }}
            </h1>
            <p class="text-body text-ink-soft">{{ subtitle }}</p>
          </div>
        </div>
        <div class="flex flex-wrap items-center gap-2.5">
          <RouterLink
            v-if="data.signups.total"
            :to="{ name: 'adminUsers', query: { network: asn } }"
            :class="secondaryButton"
          >
            {{ t('webui.admin.network.see_accounts') }}
          </RouterLink>
          <button v-if="canBlock && !ruleState" type="button" :class="primaryButton" @click="openBlock">
            {{ t('webui.admin.network.block_signups') }}
          </button>
        </div>
      </div>

      <p
        v-if="ruleState?.status === 'active'"
        class="flex flex-col gap-0.5 rounded-[28px] bg-ink px-[22px] py-5 text-bg"
        role="status"
      >
        <span class="font-semibold">{{ ruleStatus.label }}</span>
        <span class="text-body opacity-75">{{ ruleStatus.body }}</span>
      </p>

      <p
        v-if="!data.ip_data && !data.known"
        class="flex flex-wrap items-center gap-x-4 gap-y-2 rounded-[28px] bg-tile px-[22px] py-4 text-body text-ink-soft"
      >
        <span class="min-w-[min(100%,280px)] flex-1">{{ t('webui.admin.network.load_ip_hint') }}</span>
        <RouterLink v-if="can('settings')" :to="{ name: 'adminIpData' }" :class="textButton">
          {{ t('webui.admin.network.load_ip') }}
        </RouterLink>
      </p>

      <div class="grid grid-cols-2 gap-3.5 lg:grid-cols-4">
        <section
          :aria-label="t('webui.common.accounts')"
          class="flex flex-col gap-1.5 rounded-[28px] bg-tile p-[22px] sm:p-[26px]"
        >
          <span class="text-small font-semibold text-mute">{{ t('webui.common.accounts') }}</span>
          <span
            class="font-display text-[34px] leading-none font-extrabold tracking-[-0.045em] tabular-nums sm:text-[40px]"
          >
            {{ compactNumber(data.signups.total) }}
          </span>
          <span class="text-small text-ink-soft">
            {{ t('webui.admin.network.tile_active', { count: formatCount(data.signups.active) }) }}
          </span>
        </section>
        <section
          :aria-label="t('webui.admin.network.tile_removed')"
          class="flex flex-col gap-1.5 rounded-[28px] bg-tile p-[22px] sm:p-[26px]"
        >
          <span class="text-small font-semibold text-mute">{{ t('webui.admin.network.tile_removed') }}</span>
          <span
            class="font-display text-[34px] leading-none font-extrabold tracking-[-0.045em] tabular-nums sm:text-[40px]"
            :class="removedShare > 50 ? 'text-like' : ''"
          >
            {{ compactNumber(data.signups.removed) }}
          </span>
          <span class="text-small text-ink-soft">
            {{
              data.signups.total
                ? t('webui.admin.network.tile_removed_hint', { percent: removedShare })
                : t('webui.admin.network.tile_removed_none')
            }}
          </span>
        </section>
        <section
          :aria-label="t('webui.admin.network.tile_month')"
          class="flex flex-col gap-1.5 rounded-[28px] bg-tile p-[22px] sm:p-[26px]"
        >
          <span class="text-small font-semibold text-mute">{{ t('webui.admin.network.tile_month') }}</span>
          <span
            class="font-display text-[34px] leading-none font-extrabold tracking-[-0.045em] tabular-nums sm:text-[40px]"
          >
            {{ compactNumber(data.signups.month) }}
          </span>
          <span class="text-small text-ink-soft">
            {{ t('webui.admin.network.tile_week', { count: formatCount(data.signups.week) }) }}
          </span>
        </section>
        <section
          :aria-label="t('webui.admin.network.stopped')"
          class="flex flex-col gap-1.5 rounded-[28px] bg-tile p-[22px] sm:p-[26px]"
        >
          <span class="text-small font-semibold text-mute">{{ t('webui.admin.network.tile_stopped') }}</span>
          <span
            class="font-display text-[34px] leading-none font-extrabold tracking-[-0.045em] tabular-nums sm:text-[40px]"
          >
            {{ compactNumber(data.stopped.signups) }}
          </span>
          <span class="text-small text-ink-soft">
            {{
              data.stopped.logins
                ? t(
                    'webui.admin.network.tile_stopped_logins',
                    { count: formatCount(data.stopped.logins) },
                    data.stopped.logins,
                  )
                : t('webui.admin.network.tile_stopped_rules')
            }}
          </span>
        </section>
      </div>

      <div class="flex flex-wrap items-start gap-5">
        <div class="flex min-w-0 flex-[3_1_560px] flex-col gap-5">
          <section
            aria-labelledby="network-trend"
            class="flex flex-col gap-3 rounded-[28px] bg-tile p-[22px] sm:p-[26px]"
          >
            <div class="flex flex-wrap items-baseline justify-between gap-2">
              <h2 id="network-trend" class="text-title">{{ t('webui.admin.network.trend_title') }}</h2>
              <span class="text-small text-mute">
                {{
                  data.signups.last_at
                    ? t('webui.admin.network.trend_last', { time: timeAgo(data.signups.last_at) })
                    : t('webui.admin.network.trend_none')
                }}
              </span>
            </div>
            <div class="flex h-[120px] items-end gap-[3px]" aria-hidden="true">
              <span
                v-for="bar in bars"
                :key="bar.date"
                class="flex-1 rounded-t-[4px]"
                :class="bar.today ? 'bg-ink' : 'bg-ink/35'"
                :style="{ height: `${bar.height}px` }"
                :title="t('webui.admin.network.bar_title', { count: formatCount(bar.count), date: bar.date })"
              />
            </div>
            <div class="flex justify-between text-caption text-mute" aria-hidden="true">
              <span>{{ firstDay }}</span>
              <span>{{ t('webui.admin.network.today') }}</span>
            </div>
            <p class="sr-only">
              {{
                t(
                  'webui.admin.network.trend_summary',
                  { count: formatCount(data.signups.month), asn: title },
                  data.signups.month,
                )
              }}
            </p>
          </section>

          <section
            aria-labelledby="network-accounts"
            class="flex flex-col gap-2 rounded-[28px] bg-tile p-[22px] sm:p-[26px]"
          >
            <div class="flex flex-wrap items-baseline justify-between gap-2">
              <h2 id="network-accounts" class="text-title">{{ t('webui.admin.network.accounts_title') }}</h2>
              <RouterLink
                v-if="accountsMeta?.total"
                :to="{ name: 'adminUsers', query: { network: asn } }"
                :class="textButton"
              >
                {{ t('webui.admin.network.open_users') }}
              </RouterLink>
            </div>
            <div v-if="accounts.isPending.value" class="flex flex-col gap-1" aria-busy="true">
              <div v-for="n in 5" :key="n" class="h-[52px] rounded-[14px] bg-screen" />
            </div>
            <p v-else-if="accounts.isError.value" class="text-body text-mute">
              {{ getErrorMessage(accounts.error.value) }}
            </p>
            <p v-else-if="!accountRows.length" class="text-body text-mute">
              {{ t('webui.admin.network.accounts_empty') }}
            </p>
            <ul v-else class="m-0 flex list-none flex-col p-0" :aria-busy="accounts.isFetching.value">
              <li v-for="row in accountRows" :key="row.id" class="border-t border-line first:border-t-0">
                <RouterLink
                  :to="{ name: 'adminUser', params: { id: row.id } }"
                  class="flex items-center gap-3 rounded-[14px] py-2.5"
                >
                  <Avatar :src="row.avatar" :name="row.username" :size="36" />
                  <span class="flex min-w-0 flex-1 flex-col leading-tight">
                    <span class="truncate font-semibold">
                      <EmojiText v-if="row.display_name" :text="row.display_name" :emojis="row.emojis" />
                      <template v-else>{{ row.username }}</template>
                    </span>
                    <span class="truncate text-small text-mute">
                      @{{ row.username }}
                      <template v-if="row.created_at">
                        {{ t('webui.admin.network.joined_ago', { time: timeAgo(row.created_at) }) }}
                      </template>
                    </span>
                  </span>
                  <span class="inline-flex shrink-0 items-center gap-2 text-small font-semibold whitespace-nowrap">
                    <span class="size-2 rounded-full" :class="USER_STATUS[row.status].dot" aria-hidden="true" />
                    {{ USER_STATUS[row.status].label }}
                  </span>
                </RouterLink>
              </li>
            </ul>
            <div
              v-if="accountsMeta && (accountsPage > 1 || accountsMeta.has_more)"
              class="flex items-center gap-2.5 border-t border-line pt-3"
            >
              <span class="flex-1 text-small text-mute">
                {{
                  t('webui.admin.network.page_of', {
                    page: accountsPage,
                    pages: Math.max(1, Math.ceil(accountsMeta.total / accountsMeta.per_page)),
                  })
                }}
              </span>
              <button type="button" :class="secondaryButton" :disabled="accountsPage <= 1" @click="accountsPage--">
                {{ t('webui.common.previous') }}
              </button>
              <button type="button" :class="secondaryButton" :disabled="!accountsMeta.has_more" @click="accountsPage++">
                {{ t('webui.common.next') }}
              </button>
            </div>
          </section>
        </div>

        <aside class="flex min-w-0 flex-[1_1_300px] flex-col gap-5">
          <section
            aria-labelledby="network-block"
            class="flex flex-col gap-3 rounded-[28px] bg-tile p-[22px] sm:p-[26px]"
          >
            <h2 id="network-block" class="text-title">{{ t('webui.admin.network.protection_title') }}</h2>
            <span class="inline-flex items-center gap-2 text-body-lg font-semibold">
              <span
                class="size-2.5 rounded-full"
                :class="ruleState?.status === 'active' ? 'bg-like' : 'bg-faint'"
                aria-hidden="true"
              />
              {{ ruleStatus.label }}
            </span>
            <p class="text-small text-ink-soft">{{ ruleStatus.body }}</p>

            <template v-if="rule && canBlock">
              <div class="flex items-center gap-3.5 border-t border-line pt-3">
                <span class="flex flex-1 flex-col">
                  <span class="font-semibold">{{ t('webui.admin.network.block_signups') }}</span>
                  <span class="text-small text-mute">{{ t('webui.admin.network.block_switch_hint') }}</span>
                </span>
                <AdminSwitch
                  :checked="rule.is_active"
                  :label="t('webui.admin.network.block_signups')"
                  :disabled="updateRule.isPending.value"
                  @toggle="toggleRule('is_active')"
                />
              </div>
              <div class="flex items-center gap-3.5 border-t border-line pt-3">
                <span class="flex flex-1 flex-col">
                  <span class="font-semibold">{{ t('webui.admin.network.block_logins') }}</span>
                  <span class="text-small text-mute">{{ t('webui.admin.network.block_logins_hint') }}</span>
                </span>
                <AdminSwitch
                  :checked="rule.block_logins"
                  :label="t('webui.admin.network.block_logins')"
                  :disabled="updateRule.isPending.value || !rule.is_active"
                  @toggle="toggleRule('block_logins')"
                />
              </div>
              <dl class="m-0 flex flex-col">
                <div class="flex justify-between gap-3 border-t border-line py-2 text-small">
                  <dt class="text-mute">{{ t('webui.admin.network.stopped') }}</dt>
                  <dd class="m-0 font-semibold tabular-nums">
                    {{
                      t('webui.admin.network.rule_hits', {
                        hits: formatCount(rule.hits),
                        week: formatCount(rule.hits_week),
                      })
                    }}
                  </dd>
                </div>
                <div v-if="rule.expires_at" class="flex justify-between gap-3 border-t border-line py-2 text-small">
                  <dt class="text-mute">{{ t('webui.admin.network.ends') }}</dt>
                  <dd class="m-0 font-semibold">{{ formatDate(rule.expires_at) }}</dd>
                </div>
                <div v-if="rule.created_at" class="flex justify-between gap-3 border-t border-line py-2 text-small">
                  <dt class="text-mute">{{ t('webui.common.added') }}</dt>
                  <dd class="m-0 font-semibold">
                    {{ timeAgo(rule.created_at) }}
                    <template v-if="rule.created_by">
                      {{ t('webui.admin.network.added_by', { name: rule.created_by }) }}
                    </template>
                  </dd>
                </div>
              </dl>
              <p v-if="rule.note" class="rounded-[16px] bg-screen px-3.5 py-2.5 text-small text-pretty">
                {{ rule.note }}
              </p>
              <span v-if="ruleError" class="text-small text-like" role="alert">{{ ruleError }}</span>
              <div class="flex flex-wrap gap-x-4 gap-y-1">
                <button type="button" :class="textButton" class="text-like" @click="removing = true">
                  {{ t('webui.admin.network.remove_block') }}
                </button>
                <RouterLink :to="{ name: 'adminSignups', query: { type: 'asn' } }" :class="textButton">
                  {{ t('webui.admin.network.all_rules') }}
                </RouterLink>
              </div>
            </template>

            <button v-else-if="canBlock && !ruleState" type="button" :class="secondaryButton" @click="openBlock">
              {{ t('webui.admin.network.block_from', { asn: title }) }}
            </button>
          </section>

          <section
            v-if="data.countries.length"
            aria-labelledby="network-countries"
            class="flex flex-col gap-1 rounded-[28px] bg-tile p-[22px] sm:p-[26px]"
          >
            <h2 id="network-countries" class="mb-1 text-title">{{ t('webui.admin.network.countries_title') }}</h2>
            <RouterLink
              v-for="country in data.countries"
              :key="country.code"
              :to="{ name: 'adminUsers', query: { network: asn, country: country.code } }"
              class="flex items-center gap-3 border-t border-line py-2 text-[14px] first-of-type:border-t-0"
            >
              <span class="w-8 shrink-0 font-semibold text-mute">{{ country.code }}</span>
              <span class="min-w-0 flex-1 truncate font-semibold">{{ country.name ?? country.code }}</span>
              <span class="tabular-nums">{{ formatCount(country.total) }}</span>
            </RouterLink>
          </section>

          <section
            v-if="data.known"
            aria-labelledby="network-details"
            class="flex flex-col gap-1 rounded-[28px] bg-tile p-[22px] sm:p-[26px]"
          >
            <h2 id="network-details" class="mb-1 text-title">{{ t('webui.admin.network.details_title') }}</h2>
            <dl class="m-0 flex flex-col">
              <div v-if="data.org" class="flex justify-between gap-3 border-t border-line py-2 text-small">
                <dt class="shrink-0 text-mute">{{ t('webui.admin.network.detail_org') }}</dt>
                <dd class="m-0 min-w-0 text-right font-semibold break-words">{{ data.org }}</dd>
              </div>
              <div v-if="data.name" class="flex justify-between gap-3 border-t border-line py-2 text-small">
                <dt class="shrink-0 text-mute">{{ t('webui.common.name') }}</dt>
                <dd class="m-0 min-w-0 text-right font-semibold break-words">{{ data.name }}</dd>
              </div>
              <div v-if="data.domain" class="flex justify-between gap-3 border-t border-line py-2 text-small">
                <dt class="shrink-0 text-mute">{{ t('webui.admin.network.detail_domain') }}</dt>
                <dd class="m-0 min-w-0 text-right font-semibold break-all">{{ data.domain }}</dd>
              </div>
              <div v-if="data.country" class="flex justify-between gap-3 border-t border-line py-2 text-small">
                <dt class="shrink-0 text-mute">{{ t('webui.admin.network.detail_registered') }}</dt>
                <dd class="m-0 text-right font-semibold">{{ data.country.name }}</dd>
              </div>
              <div v-if="data.signups.first_at" class="flex justify-between gap-3 border-t border-line py-2 text-small">
                <dt class="shrink-0 text-mute">{{ t('webui.admin.network.detail_first') }}</dt>
                <dd class="m-0 text-right font-semibold">{{ formatDate(data.signups.first_at) }}</dd>
              </div>
            </dl>
            <I18nT keypath="webui.admin.network.data_from" tag="p" scope="global" class="pt-1 text-caption text-mute">
              <template #link>
                <a href="https://iplocate.io" target="_blank" rel="noopener noreferrer" class="underline">
                  IPLocate.io
                </a>
              </template>
            </I18nT>
          </section>
        </aside>
      </div>
    </template>

    <ConfirmModal
      v-if="blocking"
      :title="t('webui.admin.network.block_title', { asn: title })"
      :body="
        data?.label
          ? t('webui.admin.network.block_body_label', { asn: title, label: data.label })
          : t('webui.admin.network.block_body', { asn: title })
      "
      :confirm-label="t('webui.admin.network.block_signups')"
      :pending-label="t('webui.common.blocking')"
      :pending="createRule.isPending.value"
      :error="blockError"
      @confirm="confirmBlock"
      @close="blocking = false"
    >
      <label class="flex flex-col gap-1.5 text-small font-semibold">
        {{ t('webui.admin.network.note_label') }}
        <textarea v-model="blockNote" rows="2" maxlength="490" :class="textareaClass" class="font-normal" />
      </label>
      <div class="flex flex-col gap-1.5">
        <label for="network-block-expiry" class="text-small font-semibold">{{ t('webui.admin.network.ends') }}</label>
        <SelectInput
          id="network-block-expiry"
          v-model="blockExpiry"
          :options="SIGNUP_EXPIRY_OPTIONS.map((o) => ({ value: o.key, label: o.label }))"
        />
      </div>
      <label class="flex cursor-pointer items-start gap-3 text-[15px]">
        <input v-model="blockLogins" type="checkbox" class="mt-0.5 size-5 shrink-0 accent-[var(--color-ink)]" />
        <span class="text-pretty">{{ t('webui.admin.network.also_logins') }}</span>
      </label>
    </ConfirmModal>

    <ConfirmModal
      v-if="removing && rule"
      :title="t('webui.admin.network.remove_title', { asn: title })"
      :body="t('webui.admin.network.remove_body')"
      :confirm-label="t('webui.admin.network.remove_block')"
      :pending-label="t('webui.common.removing')"
      tone="danger"
      :pending="deleteRule.isPending.value"
      @confirm="confirmRemove"
      @close="removing = false"
    />
  </div>
</template>
