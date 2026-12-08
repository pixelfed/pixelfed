<script setup lang="ts">
import { useQueryClient } from '@tanstack/vue-query'
import { computed, ref, watch } from 'vue'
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
import { formatCount, formatDate, pluralize, timeAgo } from '@/utils/format'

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
  const parts = [d.label ?? (d.known ? '' : 'Unknown organization'), d.domain, d.country?.name].filter(Boolean)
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
    return { label: 'Allowed', body: `New accounts from ${title.value} can sign up.` }
  }
  if (state.status === 'active') {
    return {
      label: state.block_logins ? 'Signups and sign ins blocked' : 'Signups blocked',
      body: state.block_logins
        ? `Nobody can sign up or sign in from ${title.value}.`
        : `Nobody can sign up from ${title.value}. People who already have an account can still sign in.`,
    }
  }
  if (state.status === 'expired') {
    return { label: 'Block expired', body: `The block on ${title.value} ran out. New accounts can sign up again.` }
  }
  return { label: 'Block paused', body: `The block on ${title.value} is turned off. New accounts can sign up.` }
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
        blockError.value = getErrorMessage(error, 'The block was not added. Try again.')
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
        ruleError.value = getErrorMessage(error, 'That did not save. Try again.')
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
      ruleError.value = getErrorMessage(error, 'The block was not removed. Try again.')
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
      Networks
    </RouterLink>

    <div v-if="missing" class="flex flex-col items-start gap-2 rounded-[32px] bg-tile p-10">
      <span class="font-display text-title">Nothing is known about {{ title }}</span>
      <span class="text-body text-mute">
        No accounts signed up from it, it is not in the IP data, and there is no block for it.
      </span>
    </div>

    <div v-else-if="network.isError.value && !data" class="rounded-[32px] bg-tile p-8">
      <p class="text-body-lg font-semibold">This network could not be loaded.</p>
      <p class="mt-1 text-body text-mute">{{ getErrorMessage(network.error.value) }}</p>
      <button type="button" :class="textButton" @click="network.refetch()">Try again</button>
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
            See accounts
          </RouterLink>
          <button v-if="canBlock && !ruleState" type="button" :class="primaryButton" @click="openBlock">
            Block signups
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
        <span class="min-w-[min(100%,280px)] flex-1">Load IP data to see who runs this network.</span>
        <RouterLink v-if="can('settings')" :to="{ name: 'adminIpData' }" :class="textButton">Load IP data</RouterLink>
      </p>

      <div class="grid grid-cols-2 gap-3.5 lg:grid-cols-4">
        <section aria-label="Accounts" class="flex flex-col gap-1.5 rounded-[28px] bg-tile p-[22px] sm:p-[26px]">
          <span class="text-small font-semibold text-mute">Accounts</span>
          <span
            class="font-display text-[34px] leading-none font-extrabold tracking-[-0.045em] tabular-nums sm:text-[40px]"
          >
            {{ compactNumber(data.signups.total) }}
          </span>
          <span class="text-small text-ink-soft">{{ formatCount(data.signups.active) }} still active</span>
        </section>
        <section aria-label="Removed" class="flex flex-col gap-1.5 rounded-[28px] bg-tile p-[22px] sm:p-[26px]">
          <span class="text-small font-semibold text-mute">Removed</span>
          <span
            class="font-display text-[34px] leading-none font-extrabold tracking-[-0.045em] tabular-nums sm:text-[40px]"
            :class="removedShare > 50 ? 'text-like' : ''"
          >
            {{ compactNumber(data.signups.removed) }}
          </span>
          <span class="text-small text-ink-soft">
            {{ data.signups.total ? `${removedShare}% deleted, disabled or suspended` : 'No accounts yet' }}
          </span>
        </section>
        <section aria-label="Last 30 days" class="flex flex-col gap-1.5 rounded-[28px] bg-tile p-[22px] sm:p-[26px]">
          <span class="text-small font-semibold text-mute">Last 30 days</span>
          <span
            class="font-display text-[34px] leading-none font-extrabold tracking-[-0.045em] tabular-nums sm:text-[40px]"
          >
            {{ compactNumber(data.signups.month) }}
          </span>
          <span class="text-small text-ink-soft">{{ formatCount(data.signups.week) }} in the last 7 days</span>
        </section>
        <section aria-label="Stopped" class="flex flex-col gap-1.5 rounded-[28px] bg-tile p-[22px] sm:p-[26px]">
          <span class="text-small font-semibold text-mute">Stopped, last 30 days</span>
          <span
            class="font-display text-[34px] leading-none font-extrabold tracking-[-0.045em] tabular-nums sm:text-[40px]"
          >
            {{ compactNumber(data.stopped.signups) }}
          </span>
          <span class="text-small text-ink-soft">
            {{
              data.stopped.logins
                ? `signups, and ${pluralize(data.stopped.logins, 'sign in', 'sign ins')}`
                : 'signups by your rules'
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
              <h2 id="network-trend" class="text-title">Signups, last 30 days</h2>
              <span class="text-small text-mute">
                {{ data.signups.last_at ? `Last one ${timeAgo(data.signups.last_at)}` : 'None yet' }}
              </span>
            </div>
            <div class="flex h-[120px] items-end gap-[3px]" aria-hidden="true">
              <span
                v-for="bar in bars"
                :key="bar.date"
                class="flex-1 rounded-t-[4px]"
                :class="bar.today ? 'bg-ink' : 'bg-ink/35'"
                :style="{ height: `${bar.height}px` }"
                :title="`${formatCount(bar.count)} on ${bar.date}`"
              />
            </div>
            <div class="flex justify-between text-caption text-mute" aria-hidden="true">
              <span>{{ firstDay }}</span>
              <span>Today</span>
            </div>
            <p class="sr-only">
              {{ pluralize(data.signups.month, 'signup', 'signups') }} from {{ title }} in the last 30 days.
            </p>
          </section>

          <section
            aria-labelledby="network-accounts"
            class="flex flex-col gap-2 rounded-[28px] bg-tile p-[22px] sm:p-[26px]"
          >
            <div class="flex flex-wrap items-baseline justify-between gap-2">
              <h2 id="network-accounts" class="text-title">Accounts from this network</h2>
              <RouterLink
                v-if="accountsMeta?.total"
                :to="{ name: 'adminUsers', query: { network: asn } }"
                :class="textButton"
              >
                Open in Users
              </RouterLink>
            </div>
            <div v-if="accounts.isPending.value" class="flex flex-col gap-1" aria-busy="true">
              <div v-for="n in 5" :key="n" class="h-[52px] rounded-[14px] bg-screen" />
            </div>
            <p v-else-if="accounts.isError.value" class="text-body text-mute">
              {{ getErrorMessage(accounts.error.value) }}
            </p>
            <p v-else-if="!accountRows.length" class="text-body text-mute">No current accounts from this network.</p>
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
                      <template v-if="row.created_at">· joined {{ timeAgo(row.created_at) }}</template>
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
                Page {{ accountsPage }} of {{ Math.max(1, Math.ceil(accountsMeta.total / accountsMeta.per_page)) }}
              </span>
              <button type="button" :class="secondaryButton" :disabled="accountsPage <= 1" @click="accountsPage--">
                Previous
              </button>
              <button type="button" :class="secondaryButton" :disabled="!accountsMeta.has_more" @click="accountsPage++">
                Next
              </button>
            </div>
          </section>
        </div>

        <aside class="flex min-w-0 flex-[1_1_300px] flex-col gap-5">
          <section
            aria-labelledby="network-block"
            class="flex flex-col gap-3 rounded-[28px] bg-tile p-[22px] sm:p-[26px]"
          >
            <h2 id="network-block" class="text-title">Signup protection</h2>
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
                  <span class="font-semibold">Block signups</span>
                  <span class="text-small text-mute">Turn off to pause the block without losing it.</span>
                </span>
                <AdminSwitch
                  :checked="rule.is_active"
                  label="Block signups"
                  :disabled="updateRule.isPending.value"
                  @toggle="toggleRule('is_active')"
                />
              </div>
              <div class="flex items-center gap-3.5 border-t border-line pt-3">
                <span class="flex flex-1 flex-col">
                  <span class="font-semibold">Block sign ins too</span>
                  <span class="text-small text-mute">People with accounts cannot sign in from this network.</span>
                </span>
                <AdminSwitch
                  :checked="rule.block_logins"
                  label="Block sign ins too"
                  :disabled="updateRule.isPending.value || !rule.is_active"
                  @toggle="toggleRule('block_logins')"
                />
              </div>
              <dl class="m-0 flex flex-col">
                <div class="flex justify-between gap-3 border-t border-line py-2 text-small">
                  <dt class="text-mute">Stopped</dt>
                  <dd class="m-0 font-semibold tabular-nums">
                    {{ formatCount(rule.hits) }}, {{ formatCount(rule.hits_week) }} this week
                  </dd>
                </div>
                <div v-if="rule.expires_at" class="flex justify-between gap-3 border-t border-line py-2 text-small">
                  <dt class="text-mute">Ends</dt>
                  <dd class="m-0 font-semibold">{{ formatDate(rule.expires_at) }}</dd>
                </div>
                <div v-if="rule.created_at" class="flex justify-between gap-3 border-t border-line py-2 text-small">
                  <dt class="text-mute">Added</dt>
                  <dd class="m-0 font-semibold">
                    {{ timeAgo(rule.created_at) }}
                    <template v-if="rule.created_by">by @{{ rule.created_by }}</template>
                  </dd>
                </div>
              </dl>
              <p v-if="rule.note" class="rounded-[16px] bg-screen px-3.5 py-2.5 text-small text-pretty">
                {{ rule.note }}
              </p>
              <span v-if="ruleError" class="text-small text-like" role="alert">{{ ruleError }}</span>
              <div class="flex flex-wrap gap-x-4 gap-y-1">
                <button type="button" :class="textButton" class="text-like" @click="removing = true">
                  Remove block
                </button>
                <RouterLink :to="{ name: 'adminSignups', query: { type: 'asn' } }" :class="textButton">
                  All network rules
                </RouterLink>
              </div>
            </template>

            <button v-else-if="canBlock && !ruleState" type="button" :class="secondaryButton" @click="openBlock">
              Block signups from {{ title }}
            </button>
          </section>

          <section
            v-if="data.countries.length"
            aria-labelledby="network-countries"
            class="flex flex-col gap-1 rounded-[28px] bg-tile p-[22px] sm:p-[26px]"
          >
            <h2 id="network-countries" class="mb-1 text-title">Signup countries</h2>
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
            <h2 id="network-details" class="mb-1 text-title">Details</h2>
            <dl class="m-0 flex flex-col">
              <div v-if="data.org" class="flex justify-between gap-3 border-t border-line py-2 text-small">
                <dt class="shrink-0 text-mute">Organization</dt>
                <dd class="m-0 min-w-0 text-right font-semibold break-words">{{ data.org }}</dd>
              </div>
              <div v-if="data.name" class="flex justify-between gap-3 border-t border-line py-2 text-small">
                <dt class="shrink-0 text-mute">Name</dt>
                <dd class="m-0 min-w-0 text-right font-semibold break-words">{{ data.name }}</dd>
              </div>
              <div v-if="data.domain" class="flex justify-between gap-3 border-t border-line py-2 text-small">
                <dt class="shrink-0 text-mute">Domain</dt>
                <dd class="m-0 min-w-0 text-right font-semibold break-all">{{ data.domain }}</dd>
              </div>
              <div v-if="data.country" class="flex justify-between gap-3 border-t border-line py-2 text-small">
                <dt class="shrink-0 text-mute">Registered in</dt>
                <dd class="m-0 text-right font-semibold">{{ data.country.name }}</dd>
              </div>
              <div v-if="data.signups.first_at" class="flex justify-between gap-3 border-t border-line py-2 text-small">
                <dt class="shrink-0 text-mute">First signup</dt>
                <dd class="m-0 text-right font-semibold">{{ formatDate(data.signups.first_at) }}</dd>
              </div>
            </dl>
            <p class="pt-1 text-caption text-mute">
              Network data from
              <a href="https://iplocate.io" target="_blank" rel="noopener noreferrer" class="underline">IPLocate.io</a>
            </p>
          </section>
        </aside>
      </div>
    </template>

    <ConfirmModal
      v-if="blocking"
      :title="`Block ${title}`"
      :body="`New accounts from ${title}${data?.label ? ` (${data.label})` : ''} will be stopped at signup.`"
      confirm-label="Block signups"
      pending-label="Blocking"
      :pending="createRule.isPending.value"
      :error="blockError"
      @confirm="confirmBlock"
      @close="blocking = false"
    >
      <label class="flex flex-col gap-1.5 text-small font-semibold">
        Note for staff
        <textarea v-model="blockNote" rows="2" maxlength="490" :class="textareaClass" class="font-normal" />
      </label>
      <div class="flex flex-col gap-1.5">
        <label for="network-block-expiry" class="text-small font-semibold">Ends</label>
        <SelectInput
          id="network-block-expiry"
          v-model="blockExpiry"
          :options="SIGNUP_EXPIRY_OPTIONS.map((o) => ({ value: o.key, label: o.label }))"
        />
      </div>
      <label class="flex cursor-pointer items-start gap-3 text-[15px]">
        <input v-model="blockLogins" type="checkbox" class="mt-0.5 size-5 shrink-0 accent-[var(--color-ink)]" />
        <span class="text-pretty">Also stop people with accounts from signing in from this network</span>
      </label>
    </ConfirmModal>

    <ConfirmModal
      v-if="removing && rule"
      :title="`Remove the block on ${title}`"
      body="New accounts from this network will be able to sign up again."
      confirm-label="Remove block"
      pending-label="Removing"
      tone="danger"
      :pending="deleteRule.isPending.value"
      @confirm="confirmRemove"
      @close="removing = false"
    />
  </div>
</template>
