<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import AppIcon from '@/components/AppIcon.vue'
import DropdownItem from '@/components/DropdownItem.vue'
import DropdownMenu from '@/components/DropdownMenu.vue'
import FormField from '@/components/FormField.vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import SignupImportModal from '@/components/admin/SignupImportModal.vue'
import SignupRuleModal from '@/components/admin/SignupRuleModal.vue'
import SignupTestModal from '@/components/admin/SignupTestModal.vue'
import { signupExportUrl } from '@/api/admin'
import { useAdminSession } from '@/composables/useAdmin'
import { useDeleteSignupRule, useSignupRules, useUpdateSignupRule } from '@/composables/useAdminSignups'
import { getErrorMessage } from '@/lib/http'
import type { SignupRule, SignupRuleFilters, SignupRuleStatus, SignupRuleType } from '@/types/admin'
import { compactNumber, RULE_TYPE_LABELS, signupRuleMatch } from '@/utils/admin'
import { inputClass, primaryButton, secondaryButton, textButton } from '@/utils/form'
import { formatCount, pluralize, timeAgo } from '@/utils/format'

const TYPES: SignupRuleType[] = ['ip', 'email', 'email_domain', 'username', 'asn', 'country']
const STATUSES: { key: SignupRuleStatus | 'all'; label: string }[] = [
  { key: 'all', label: 'Any status' },
  { key: 'active', label: 'On' },
  { key: 'disabled', label: 'Off' },
  { key: 'expired', label: 'Ended' },
]
const WEEKDAY = new Intl.DateTimeFormat(undefined, { weekday: 'short' })

const route = useRoute()
const router = useRouter()
const { session, can } = useAdminSession()

const filters = computed<SignupRuleFilters>(() => {
  const type = route.query.type
  const status = route.query.status
  return {
    type: typeof type === 'string' && TYPES.includes(type as SignupRuleType) ? (type as SignupRuleType) : 'all',
    status: typeof status === 'string' && STATUSES.some((s) => s.key === status) ? (status as SignupRuleStatus) : 'all',
    q: typeof route.query.q === 'string' ? route.query.q : '',
  }
})

const list = useSignupRules(filters)
const update = useUpdateSignupRule()
const remove = useDeleteSignupRule()

const search = ref(filters.value.q)
const notice = ref('')
const adding = ref<{ type?: SignupRuleType; patterns?: string } | null>(null)
const testing = ref(false)
const importing = ref(false)
const deleting = ref<SignupRule | null>(null)
const deleteError = ref('')
const editingNote = ref<SignupRule | null>(null)
const noteDraft = ref('')
const noteError = ref('')
const busy = ref<string[]>([])
let searchTimer: ReturnType<typeof setTimeout> | undefined
let noticeTimer: ReturnType<typeof setTimeout> | undefined

const rules = computed<SignupRule[]>(() => list.data.value?.pages.flatMap((page) => page.data) ?? [])
const first = computed(() => list.data.value?.pages[0] ?? null)
const summary = computed(() => first.value?.summary ?? null)
const total = computed(() => first.value?.meta.total ?? 0)
const filtered = computed(() => filters.value.type !== 'all' || filters.value.status !== 'all' || !!filters.value.q)

const bars = computed(() => {
  const series = summary.value?.series ?? []
  const max = Math.max(1, ...series.map((day) => day.count))
  return series.map((day, i) => ({
    ...day,
    height: day.count ? Math.max(6, Math.round((day.count / max) * 116)) : 3,
    today: i === series.length - 1,
  }))
})

const firstDay = computed(() => {
  const day = summary.value?.series[0]?.date
  return day ? WEEKDAY.format(new Date(`${day}T12:00:00`)) : ''
})

const ipData = computed(() => {
  const data = summary.value?.ip_data
  if (!data) {
    return null
  }
  if (!data.available || !data.updated_at) {
    return {
      value: 'Not loaded',
      body: 'Load country and network data to block by network or country and see where signups come from.',
      action: 'Load IP data',
    }
  }
  const days = Math.floor((Date.now() - new Date(data.updated_at).getTime()) / 86_400_000)
  return {
    value: days < 1 ? 'Today' : pluralize(days, 'day', 'days'),
    body: data.running
      ? 'An update is running now.'
      : days < 1
        ? 'The country and network databases were updated today.'
        : 'since the country and network databases were updated',
    action: 'Update now',
  }
})

const networks = computed(() => {
  const items = summary.value?.networks ?? []
  const max = Math.max(1, ...items.map((n) => n.allowed + n.stopped))
  return items.map((n) => ({
    ...n,
    name: n.label ? `AS${n.asn} ${n.label}` : `AS${n.asn}`,
    allowedWidth: (n.allowed / max) * 100,
    stoppedWidth: (n.stopped / max) * 100,
  }))
})

function setQuery(patch: Record<string, string | null>) {
  const query: Record<string, string> = {}
  for (const [key, value] of Object.entries({ ...route.query, ...patch })) {
    if (typeof value === 'string' && value !== '') {
      query[key] = value
    }
  }
  router.replace({ query })
}

function showNotice(message: string) {
  notice.value = message
  clearTimeout(noticeTimer)
  noticeTimer = setTimeout(() => (notice.value = ''), 6000)
}

function ruleDetail(rule: SignupRule): string {
  const parts: string[] = []
  if (rule.status === 'expired') {
    parts.push(`Ended ${timeAgo(rule.expires_at)}`)
  } else if (rule.expires_at) {
    parts.push(`Ends ${new Date(rule.expires_at).toLocaleDateString(undefined, { month: 'short', day: 'numeric' })}`)
  }
  if (rule.note) {
    parts.push(rule.note)
  }
  return parts.join(' · ')
}

function accountQuery(rule: SignupRule): string | null {
  switch (rule.type) {
    case 'asn':
      return `asn:${rule.pattern}`
    case 'country':
      return `country:${rule.pattern}`
    case 'ip':
      return rule.pattern.includes('/') ? null : `ip:${rule.pattern}`
    case 'email':
      return rule.match_type === 'exact' ? rule.pattern : null
    default:
      return null
  }
}

function patchRule(rule: SignupRule, input: { is_active?: boolean; block_logins?: boolean }, done: string) {
  if (busy.value.includes(rule.id)) {
    return
  }
  busy.value = [...busy.value, rule.id]
  update.mutate(
    { id: rule.id, input },
    {
      onSuccess: () => showNotice(done),
      onError: (error) => showNotice(getErrorMessage(error, 'That change could not be saved.')),
      onSettled: () => {
        busy.value = busy.value.filter((id) => id !== rule.id)
      },
    },
  )
}

function toggleRule(rule: SignupRule) {
  const match = signupRuleMatch(rule)
  patchRule(rule, { is_active: !rule.is_active }, rule.is_active ? `Turned off ${match}.` : `Turned on ${match}.`)
}

function toggleLogins(rule: SignupRule) {
  const match = signupRuleMatch(rule)
  patchRule(
    rule,
    { block_logins: !rule.block_logins },
    rule.block_logins ? `Sign ins from ${match} are allowed again.` : `Sign ins from ${match} are stopped too.`,
  )
}

function openNote(rule: SignupRule) {
  noteDraft.value = rule.note ?? ''
  noteError.value = ''
  editingNote.value = rule
}

function saveNote() {
  const rule = editingNote.value
  if (!rule || update.isPending.value) {
    return
  }
  noteError.value = ''
  update.mutate(
    { id: rule.id, input: { note: noteDraft.value.trim() || null } },
    {
      onSuccess: () => {
        editingNote.value = null
      },
      onError: (error) => {
        noteError.value = getErrorMessage(error, 'The note could not be saved.')
      },
    },
  )
}

function confirmDelete() {
  const rule = deleting.value
  if (!rule) {
    return
  }
  deleteError.value = ''
  remove.mutate(rule.id, {
    onSuccess: () => {
      deleting.value = null
      showNotice(`Deleted ${signupRuleMatch(rule)}.`)
    },
    onError: (error) => {
      deleteError.value = getErrorMessage(error, 'The rule could not be deleted.')
    },
  })
}

function onAdded(count: number) {
  adding.value = null
  showNotice(`Added ${pluralize(count, 'rule', 'rules')}.`)
}

function onImported(count: number) {
  importing.value = false
  showNotice(count ? `Imported ${pluralize(count, 'rule', 'rules')}.` : 'Nothing new to import.')
}

watch(search, (value) => {
  clearTimeout(searchTimer)
  searchTimer = setTimeout(() => setQuery({ q: value.trim() || null }), 300)
})

watch(
  () => filters.value.q,
  (value) => {
    if (value !== search.value.trim()) {
      search.value = value
    }
  },
)

onMounted(() => {
  const add = route.query.add
  if (typeof add === 'string' && TYPES.includes(add as SignupRuleType)) {
    const pattern = typeof route.query.pattern === 'string' ? route.query.pattern : ''
    adding.value = { type: add as SignupRuleType, patterns: add === 'asn' && pattern ? `AS${pattern}` : pattern }
    setQuery({ add: null, pattern: null })
  }
})

onBeforeUnmount(() => {
  clearTimeout(searchTimer)
  clearTimeout(noticeTimer)
})
</script>

<template>
  <div class="mx-auto flex w-full max-w-[1320px] flex-col gap-6">
    <div class="flex flex-wrap items-end gap-x-6 gap-y-3">
      <div class="flex min-w-[min(100%,420px)] flex-1 flex-col gap-2">
        <h1 class="font-display text-[44px] leading-none font-extrabold tracking-[-0.05em] sm:text-[56px]">
          Signup protection
        </h1>
        <p class="text-body-lg text-ink-soft">Rules that stop unwanted signups, and the IP data behind them</p>
      </div>
      <div class="flex flex-wrap items-center gap-2">
        <button type="button" :class="secondaryButton" @click="testing = true">Test a signup</button>
        <DropdownMenu label="Import and export" :width="240">
          <template #trigger="{ toggle, expanded }">
            <IconButton
              icon="ellipsis-horizontal"
              label="Import and export"
              :size="20"
              aria-haspopup="menu"
              :aria-expanded="expanded"
              @click="toggle"
            />
          </template>
          <DropdownItem icon="cloud-upload-outline" @select="importing = true">Import rules</DropdownItem>
          <DropdownItem icon="download-outline" :href="signupExportUrl('json')">Export as JSON</DropdownItem>
          <DropdownItem icon="download-outline" :href="signupExportUrl('csv')">Export as CSV</DropdownItem>
        </DropdownMenu>
        <button type="button" :class="primaryButton" :disabled="!summary" @click="adding = {}">Add rule</button>
      </div>
    </div>

    <p
      v-if="notice"
      role="status"
      class="inline-flex min-h-10 items-center self-start rounded-full bg-tile px-4 py-2 text-body font-semibold"
    >
      {{ notice }}
    </p>

    <div v-if="list.isError.value && !summary" class="rounded-[32px] bg-tile p-8">
      <p class="text-body-lg font-semibold">Signup rules could not be loaded.</p>
      <p class="mt-1 text-body text-mute">{{ getErrorMessage(list.error.value) }}</p>
      <button type="button" :class="textButton" @click="list.refetch()">Try again</button>
    </div>

    <template v-else>
      <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-2 xl:grid-cols-4" :aria-busy="!summary">
        <template v-if="summary">
          <section
            aria-labelledby="signups-stopped"
            class="flex flex-wrap items-end gap-5 rounded-[32px] bg-ink p-7 text-bg sm:col-span-2"
          >
            <div class="flex min-w-[200px] flex-1 flex-col gap-1.5">
              <h2 id="signups-stopped" class="text-small font-semibold opacity-75">Signups stopped this week</h2>
              <span
                class="font-display text-[64px] leading-[0.95] font-extrabold tracking-[-0.055em] tabular-nums sm:text-[80px]"
              >
                {{ compactNumber(summary.stopped_week) }}
              </span>
              <span class="text-small opacity-75">
                {{
                  summary.active_rules
                    ? `from ${pluralize(summary.active_rules, 'active rule', 'active rules')}`
                    : 'No rules are on'
                }}
              </span>
            </div>
            <div class="flex min-w-[200px] flex-1 flex-col gap-1.5" aria-hidden="true">
              <div class="flex h-[120px] items-end gap-1.5">
                <span
                  v-for="bar in bars"
                  :key="bar.date"
                  class="flex-1 rounded-t-[5px]"
                  :class="bar.today ? 'bg-bg' : 'bg-bg/30'"
                  :style="{ height: `${bar.height}px` }"
                  :title="`${formatCount(bar.count)} on ${bar.date}`"
                />
              </div>
              <div class="flex justify-between text-caption opacity-60">
                <span>{{ firstDay }}</span>
                <span>Today</span>
              </div>
            </div>
          </section>

          <section
            v-if="summary.waiting !== undefined"
            aria-labelledby="signups-waiting"
            class="flex flex-col gap-1.5 rounded-[28px] bg-tile p-[22px]"
          >
            <h2 id="signups-waiting" class="text-label text-mute">Waiting for approval</h2>
            <span class="font-display text-[40px] leading-none font-extrabold tracking-[-0.045em] tabular-nums">
              {{ compactNumber(summary.waiting) }}
            </span>
            <span class="text-body text-ink-soft">Applications in onboarding</span>
            <RouterLink :to="{ name: 'adminOnboarding' }" :class="textButton" class="mt-auto"
              >Open onboarding</RouterLink
            >
          </section>

          <section
            v-if="ipData"
            aria-labelledby="signups-ip"
            class="flex flex-col gap-1.5 rounded-[28px] bg-tile p-[22px]"
            :class="summary.waiting === undefined ? 'xl:col-span-2' : ''"
          >
            <h2 id="signups-ip" class="text-label text-mute">IP data</h2>
            <span class="font-display text-[40px] leading-none font-extrabold tracking-[-0.045em]">{{
              ipData.value
            }}</span>
            <span class="text-body text-ink-soft">{{ ipData.body }}</span>
            <a v-if="session?.is_admin" href="/i/admin/ip-data" :class="textButton" class="mt-auto">{{
              ipData.action
            }}</a>
          </section>
        </template>
        <template v-else>
          <div class="h-[212px] rounded-[32px] bg-tile sm:col-span-2" />
          <div class="h-[212px] rounded-[28px] bg-tile" />
          <div class="h-[212px] rounded-[28px] bg-tile" />
        </template>
      </div>

      <div class="flex flex-wrap items-start gap-3.5">
        <section
          aria-labelledby="signups-rules"
          class="flex min-w-0 flex-[2_1_560px] flex-col gap-3 rounded-[28px] bg-tile p-[22px]"
        >
          <div class="flex flex-wrap items-center gap-2.5">
            <h2 id="signups-rules" class="mr-auto text-title">Rules</h2>
            <label
              class="flex h-10 w-full items-center gap-2 rounded-full border border-edge bg-surface px-3.5 text-mute focus-within:border-ink sm:w-[220px]"
            >
              <AppIcon name="search-outline" :size="16" />
              <span class="sr-only">Search rules</span>
              <input
                v-model="search"
                type="text"
                autocomplete="off"
                spellcheck="false"
                placeholder="Pattern or note"
                class="min-w-0 flex-1 bg-transparent text-[14px] text-ink outline-none placeholder:text-mute"
              />
            </label>
            <label class="sr-only" for="signups-type">Rule type</label>
            <select
              id="signups-type"
              :value="filters.type"
              class="h-10 rounded-full border border-edge bg-surface pr-8 pl-3.5 text-small font-semibold"
              @change="
                setQuery({
                  type:
                    ($event.target as HTMLSelectElement).value === 'all'
                      ? null
                      : ($event.target as HTMLSelectElement).value,
                })
              "
            >
              <option value="all">All types</option>
              <option v-for="type in TYPES" :key="type" :value="type">{{ RULE_TYPE_LABELS[type] }}</option>
            </select>
            <label class="sr-only" for="signups-status">Rule status</label>
            <select
              id="signups-status"
              :value="filters.status"
              class="h-10 rounded-full border border-edge bg-surface pr-8 pl-3.5 text-small font-semibold"
              @change="
                setQuery({
                  status:
                    ($event.target as HTMLSelectElement).value === 'all'
                      ? null
                      : ($event.target as HTMLSelectElement).value,
                })
              "
            >
              <option v-for="status in STATUSES" :key="status.key" :value="status.key">{{ status.label }}</option>
            </select>
          </div>

          <div class="relative overflow-x-auto" :aria-busy="list.isFetching.value">
            <table class="w-full min-w-[620px] border-collapse text-[14px]">
              <thead>
                <tr class="text-left text-caption font-semibold text-mute">
                  <th class="border-b border-line px-2 py-2.5">Type</th>
                  <th class="border-b border-line px-2 py-2.5">Match</th>
                  <th class="border-b border-line px-2 py-2.5">Stops</th>
                  <th class="border-b border-line px-2 py-2.5 text-right">This week</th>
                  <th class="border-b border-line px-2 py-2.5 text-right">On</th>
                  <th class="w-10 border-b border-line px-1 py-2.5"><span class="sr-only">Actions</span></th>
                </tr>
              </thead>
              <tbody v-if="!list.isPending.value">
                <tr v-for="rule in rules" :key="rule.id" :class="rule.status === 'active' ? '' : 'text-mute'">
                  <td class="border-b border-line px-2 py-3 whitespace-nowrap text-ink-soft">
                    {{ RULE_TYPE_LABELS[rule.type] ?? rule.type }}
                  </td>
                  <td class="max-w-[320px] border-b border-line px-2 py-3">
                    <span class="block truncate font-semibold" :class="rule.status === 'active' ? 'text-ink' : ''">
                      {{ signupRuleMatch(rule) }}
                    </span>
                    <span v-if="ruleDetail(rule)" class="block truncate text-caption text-mute">{{
                      ruleDetail(rule)
                    }}</span>
                  </td>
                  <td class="border-b border-line px-2 py-3 whitespace-nowrap">
                    {{ rule.block_logins ? 'Signups and sign ins' : 'Signups' }}
                  </td>
                  <td
                    class="border-b border-line px-2 py-3 text-right tabular-nums"
                    :title="`${formatCount(rule.hits)} in total`"
                  >
                    {{ compactNumber(rule.hits_week) }}
                  </td>
                  <td class="border-b border-line px-2 py-3 text-right">
                    <button
                      type="button"
                      role="switch"
                      :aria-checked="rule.is_active"
                      :aria-label="`${signupRuleMatch(rule)} rule`"
                      :disabled="busy.includes(rule.id)"
                      class="relative inline-block h-[26px] w-11 shrink-0 rounded-full align-middle transition-colors disabled:opacity-50"
                      :class="rule.is_active ? 'bg-ink' : 'bg-faint'"
                      @click="toggleRule(rule)"
                    >
                      <span
                        class="absolute top-[3px] size-5 rounded-full bg-bg transition-[left]"
                        :class="rule.is_active ? 'left-[21px]' : 'left-[3px]'"
                      />
                    </button>
                  </td>
                  <td class="border-b border-line px-1 py-1 text-right">
                    <DropdownMenu label="Rule actions" :width="260" :title="signupRuleMatch(rule)">
                      <template #trigger="{ toggle, expanded }">
                        <IconButton
                          icon="ellipsis-horizontal"
                          :label="`More actions for ${signupRuleMatch(rule)}`"
                          :size="20"
                          aria-haspopup="menu"
                          :aria-expanded="expanded"
                          @click="toggle"
                        />
                      </template>
                      <DropdownItem v-if="rule.can_block_logins" @select="toggleLogins(rule)">
                        {{ rule.block_logins ? 'Allow sign ins again' : 'Stop sign ins too' }}
                      </DropdownItem>
                      <DropdownItem @select="openNote(rule)">{{ rule.note ? 'Edit note' : 'Add a note' }}</DropdownItem>
                      <DropdownItem
                        v-if="can('users.view') && accountQuery(rule)"
                        :to="{ name: 'adminUsers', query: { q: accountQuery(rule) } }"
                      >
                        Find matching accounts
                      </DropdownItem>
                      <DropdownItem tone="danger" divided @select="((deleteError = ''), (deleting = rule))"
                        >Delete</DropdownItem
                      >
                    </DropdownMenu>
                  </td>
                </tr>
              </tbody>
            </table>
            <div v-if="list.isPending.value" class="flex flex-col gap-1 pt-2" aria-busy="true">
              <div v-for="n in 6" :key="n" class="h-[52px] rounded-[14px] bg-screen" />
            </div>
            <div v-else-if="!rules.length" class="flex flex-col items-center gap-1.5 px-6 py-12 text-center">
              <span class="font-display text-title">{{ filtered ? 'No rules match' : 'No rules yet' }}</span>
              <span class="text-body text-mute">
                {{
                  filtered
                    ? 'Try another search or filter.'
                    : 'Add a rule to stop signups from an email domain, network, country, IP range or username.'
                }}
              </span>
            </div>
          </div>

          <div v-if="rules.length" class="flex flex-wrap items-center gap-2.5">
            <span class="flex-1 text-small text-mute">{{ pluralize(total, 'rule', 'rules') }}</span>
            <button
              v-if="list.hasNextPage.value"
              type="button"
              :class="textButton"
              :disabled="list.isFetchingNextPage.value"
              @click="list.fetchNextPage()"
            >
              {{ list.isFetchingNextPage.value ? 'Loading' : 'Show more' }}
            </button>
          </div>
        </section>

        <section
          aria-labelledby="signups-networks"
          class="flex min-w-0 flex-[1_1_340px] flex-col gap-3.5 rounded-[28px] bg-tile p-[22px]"
        >
          <h2 id="signups-networks" class="text-title">Signups by network</h2>
          <div class="flex gap-4 text-small text-ink-soft" aria-hidden="true">
            <span class="flex items-center gap-1.5"><span class="size-2.5 rounded-[3px] bg-ink" />Allowed</span>
            <span class="flex items-center gap-1.5"><span class="size-2.5 rounded-[3px] bg-faint" />Stopped</span>
          </div>
          <template v-if="summary">
            <div
              v-for="network in networks"
              :key="network.asn"
              class="flex flex-col gap-1.5 border-t border-line pt-2.5"
            >
              <div class="flex justify-between gap-3 text-[14px]">
                <span class="min-w-0 truncate font-semibold">{{ network.name }}</span>
                <span class="shrink-0 text-mute">
                  {{ formatCount(network.allowed) }} allowed, {{ formatCount(network.stopped) }} stopped
                </span>
              </div>
              <span class="flex h-2.5 gap-0.5" aria-hidden="true">
                <span
                  v-if="network.allowed"
                  class="rounded-full bg-ink"
                  :style="{ width: `${network.allowedWidth}%` }"
                />
                <span
                  v-if="network.stopped"
                  class="rounded-full bg-faint"
                  :style="{ width: `${network.stoppedWidth}%` }"
                />
              </span>
            </div>
            <p v-if="!networks.length" class="border-t border-line pt-2.5 text-body text-mute">
              {{
                summary.ip_data.available
                  ? 'No signups with network data this week.'
                  : 'Load IP data to see which networks signups come from.'
              }}
            </p>
          </template>
          <div v-else class="flex flex-col gap-2" aria-busy="true">
            <div v-for="n in 4" :key="n" class="h-10 rounded-[12px] bg-screen" />
          </div>
        </section>
      </div>
    </template>

    <SignupRuleModal
      v-if="adding && summary"
      :types="summary.types"
      :exact-types="summary.exact_types"
      :login-types="summary.login_types"
      :initial-type="adding.type"
      :initial-patterns="adding.patterns"
      @close="adding = null"
      @added="onAdded"
    />

    <SignupTestModal v-if="testing" @close="testing = false" />

    <SignupImportModal
      v-if="importing"
      :types="summary?.types ?? TYPES"
      @close="importing = false"
      @imported="onImported"
    />

    <ConfirmModal
      v-if="deleting"
      :title="`Delete ${signupRuleMatch(deleting)}`"
      body="Signups that match it are allowed again. To pause it instead, turn it off."
      confirm-label="Delete"
      pending-label="Deleting"
      tone="danger"
      :pending="remove.isPending.value"
      :error="deleteError"
      @confirm="confirmDelete"
      @close="deleting = null"
    />

    <ModalShell v-if="editingNote" label="Rule note" @close="editingNote = null">
      <form class="flex max-h-full w-full flex-col overflow-hidden rounded-tile bg-surface" @submit.prevent="saveNote">
        <header class="flex h-16 shrink-0 items-center justify-between gap-3 border-b border-line pr-3 pl-7">
          <h2 class="truncate font-display text-title-sm">Note for {{ signupRuleMatch(editingNote) }}</h2>
          <IconButton icon="close" label="Close" @click="editingNote = null" />
        </header>
        <div class="flex flex-col gap-3 px-7 py-5">
          <FormField label="Note" for="rule-note-edit">
            <input
              id="rule-note-edit"
              v-model="noteDraft"
              type="text"
              maxlength="490"
              placeholder="Why this rule exists, for other staff"
              :class="inputClass"
            />
          </FormField>
        </div>
        <footer class="flex shrink-0 flex-wrap items-center justify-end gap-3 border-t border-line px-7 py-3.5">
          <span v-if="noteError" class="mr-auto text-caption text-like" role="alert">{{ noteError }}</span>
          <button type="button" :class="secondaryButton" @click="editingNote = null">Cancel</button>
          <button type="submit" :class="primaryButton" :disabled="update.isPending.value">
            {{ update.isPending.value ? 'Saving' : 'Save note' }}
          </button>
        </footer>
      </form>
    </ModalShell>
  </div>
</template>
