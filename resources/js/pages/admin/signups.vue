<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import AppIcon from '@/components/AppIcon.vue'
import DropdownItem from '@/components/DropdownItem.vue'
import DropdownMenu from '@/components/DropdownMenu.vue'
import FormField from '@/components/FormField.vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import AdminSwitch from '@/components/admin/AdminSwitch.vue'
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
import { formatCount, timeAgo } from '@/utils/format'
const { t } = useI18n()

const TYPES: SignupRuleType[] = ['ip', 'email', 'email_domain', 'username', 'asn', 'country']
const STATUSES = computed<{ key: SignupRuleStatus | 'all'; label: string }[]>(() => [
  { key: 'all', label: t('webui.admin.signups.status_any') },
  { key: 'active', label: t('webui.common.on') },
  { key: 'disabled', label: t('webui.common.off') },
  { key: 'expired', label: t('webui.admin.signups.status_ended') },
])
const WEEKDAY = new Intl.DateTimeFormat(undefined, { weekday: 'short' })

const route = useRoute()
const router = useRouter()
const { session, can } = useAdminSession()

const filters = computed<SignupRuleFilters>(() => {
  const type = route.query.type
  const status = route.query.status
  return {
    type: typeof type === 'string' && TYPES.includes(type as SignupRuleType) ? (type as SignupRuleType) : 'all',
    status:
      typeof status === 'string' && STATUSES.value.some((s) => s.key === status) ? (status as SignupRuleStatus) : 'all',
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
      value: t('webui.admin.signups.ip_not_loaded'),
      body: t('webui.admin.signups.ip_not_loaded_body'),
      action: t('webui.admin.signups.ip_load'),
    }
  }
  const days = Math.floor((Date.now() - new Date(data.updated_at).getTime()) / 86_400_000)
  return {
    value:
      days < 1 ? t('webui.admin.signups.today') : t('webui.admin.signups.ip_days', { count: formatCount(days) }, days),
    body: data.running
      ? t('webui.admin.signups.ip_updating')
      : days < 1
        ? t('webui.admin.signups.ip_updated_today')
        : t('webui.admin.signups.ip_updated_since'),
    action: t('webui.admin.signups.ip_update'),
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
    parts.push(t('webui.admin.signups.rule_ended', { time: timeAgo(rule.expires_at) }))
  } else if (rule.expires_at) {
    parts.push(
      t('webui.admin.signups.rule_ends', {
        date: new Date(rule.expires_at).toLocaleDateString(undefined, { month: 'short', day: 'numeric' }),
      }),
    )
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
      onError: (error) => showNotice(getErrorMessage(error, t('webui.admin.signups.patch_failed'))),
      onSettled: () => {
        busy.value = busy.value.filter((id) => id !== rule.id)
      },
    },
  )
}

function toggleRule(rule: SignupRule) {
  const match = signupRuleMatch(rule)
  patchRule(
    rule,
    { is_active: !rule.is_active },
    rule.is_active ? t('webui.admin.signups.notice_off', { match }) : t('webui.admin.signups.notice_on', { match }),
  )
}

function toggleLogins(rule: SignupRule) {
  const match = signupRuleMatch(rule)
  patchRule(
    rule,
    { block_logins: !rule.block_logins },
    rule.block_logins
      ? t('webui.admin.signups.notice_logins_allowed', { match })
      : t('webui.admin.signups.notice_logins_stopped', { match }),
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
        noteError.value = getErrorMessage(error, t('webui.admin.signups.note_failed'))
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
      showNotice(t('webui.admin.signups.notice_deleted', { match: signupRuleMatch(rule) }))
    },
    onError: (error) => {
      deleteError.value = getErrorMessage(error, t('webui.admin.signups.delete_failed'))
    },
  })
}

function onAdded(count: number) {
  adding.value = null
  showNotice(t('webui.admin.signups.notice_added', { count: formatCount(count) }, count))
}

function onImported(count: number) {
  importing.value = false
  showNotice(
    count
      ? t('webui.admin.signups.notice_imported', { count: formatCount(count) }, count)
      : t('webui.admin.signups.notice_none_imported'),
  )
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
          {{ t('webui.admin.signups.title') }}
        </h1>
        <p class="text-body-lg text-ink-soft">{{ t('webui.admin.signups.subtitle') }}</p>
      </div>
      <div class="flex flex-wrap items-center gap-2">
        <button type="button" :class="secondaryButton" @click="testing = true">
          {{ t('webui.admin.signups.test_signup') }}
        </button>
        <DropdownMenu :label="t('webui.admin.signups.import_export')" :width="240">
          <template #trigger="{ toggle, expanded }">
            <IconButton
              icon="ellipsis-horizontal"
              :label="t('webui.admin.signups.import_export')"
              :size="20"
              aria-haspopup="menu"
              :aria-expanded="expanded"
              @click="toggle"
            />
          </template>
          <DropdownItem icon="cloud-upload-outline" @select="importing = true">
            {{ t('webui.admin.signups.import_rules') }}
          </DropdownItem>
          <DropdownItem icon="download-outline" :href="signupExportUrl('json')">
            {{ t('webui.admin.signups.export_json') }}
          </DropdownItem>
          <DropdownItem icon="download-outline" :href="signupExportUrl('csv')">
            {{ t('webui.admin.signups.export_csv') }}
          </DropdownItem>
        </DropdownMenu>
        <button type="button" :class="primaryButton" :disabled="!summary" @click="adding = {}">
          {{ t('webui.admin.signups.add_rule') }}
        </button>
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
      <p class="text-body-lg font-semibold">{{ t('webui.admin.signups.load_failed') }}</p>
      <p class="mt-1 text-body text-mute">{{ getErrorMessage(list.error.value) }}</p>
      <button type="button" :class="textButton" @click="list.refetch()">{{ t('webui.common.try_again') }}</button>
    </div>

    <template v-else>
      <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-2 xl:grid-cols-4" :aria-busy="!summary">
        <template v-if="summary">
          <section
            aria-labelledby="signups-stopped"
            class="flex flex-wrap items-end gap-5 rounded-[32px] bg-ink p-7 text-bg sm:col-span-2"
          >
            <div class="flex min-w-[200px] flex-1 flex-col gap-1.5">
              <h2 id="signups-stopped" class="text-small font-semibold opacity-75">
                {{ t('webui.admin.signups.stopped_title') }}
              </h2>
              <span
                class="font-display text-[64px] leading-[0.95] font-extrabold tracking-[-0.055em] tabular-nums sm:text-[80px]"
              >
                {{ compactNumber(summary.stopped_week) }}
              </span>
              <span class="text-small opacity-75">
                {{
                  summary.active_rules
                    ? t(
                        'webui.admin.signups.stopped_rules',
                        { count: formatCount(summary.active_rules) },
                        summary.active_rules,
                      )
                    : t('webui.admin.signups.stopped_none')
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
                  :title="t('webui.admin.signups.bar_title', { count: formatCount(bar.count), date: bar.date })"
                />
              </div>
              <div class="flex justify-between text-caption opacity-60">
                <span>{{ firstDay }}</span>
                <span>{{ t('webui.admin.signups.today') }}</span>
              </div>
            </div>
          </section>

          <section
            v-if="summary.waiting !== undefined"
            aria-labelledby="signups-waiting"
            class="flex flex-col gap-1.5 rounded-[28px] bg-tile p-[22px]"
          >
            <h2 id="signups-waiting" class="text-label text-mute">{{ t('webui.common.waiting_for_approval') }}</h2>
            <span class="font-display text-[40px] leading-none font-extrabold tracking-[-0.045em] tabular-nums">
              {{ compactNumber(summary.waiting) }}
            </span>
            <span class="text-body text-ink-soft">{{ t('webui.admin.signups.waiting_hint') }}</span>
            <RouterLink :to="{ name: 'adminOnboarding' }" :class="textButton" class="mt-auto">
              {{ t('webui.admin.signups.open_onboarding') }}
            </RouterLink>
          </section>

          <section
            v-if="ipData"
            aria-labelledby="signups-ip"
            class="flex flex-col gap-1.5 rounded-[28px] bg-tile p-[22px]"
            :class="summary.waiting === undefined ? 'xl:col-span-2' : ''"
          >
            <h2 id="signups-ip" class="text-label text-mute">{{ t('webui.admin.signups.ip_title') }}</h2>
            <span class="font-display text-[40px] leading-none font-extrabold tracking-[-0.045em]">
              {{ ipData.value }}
            </span>
            <span class="text-body text-ink-soft">{{ ipData.body }}</span>
            <RouterLink v-if="session?.is_admin" :to="{ name: 'adminIpData' }" :class="textButton" class="mt-auto">
              {{ ipData.action }}
            </RouterLink>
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
            <h2 id="signups-rules" class="mr-auto text-title">{{ t('webui.admin.signups.rules_title') }}</h2>
            <label
              class="flex h-10 w-full items-center gap-2 rounded-full border border-edge bg-surface px-3.5 text-mute focus-within:border-ink sm:w-[220px]"
            >
              <AppIcon name="search-outline" :size="16" />
              <span class="sr-only">{{ t('webui.admin.signups.search_label') }}</span>
              <input
                v-model="search"
                type="text"
                autocomplete="off"
                spellcheck="false"
                :placeholder="t('webui.admin.signups.search_placeholder')"
                class="min-w-0 flex-1 bg-transparent text-[14px] text-ink outline-none placeholder:text-mute"
              />
            </label>
            <label class="sr-only" for="signups-type">{{ t('webui.admin.signups.type_label') }}</label>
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
              <option value="all">{{ t('webui.admin.signups.all_types') }}</option>
              <option v-for="type in TYPES" :key="type" :value="type">{{ RULE_TYPE_LABELS[type] }}</option>
            </select>
            <label class="sr-only" for="signups-status">{{ t('webui.admin.signups.status_label') }}</label>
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
                  <th class="border-b border-line px-2 py-2.5">{{ t('webui.admin.signups.column_type') }}</th>
                  <th class="border-b border-line px-2 py-2.5">{{ t('webui.admin.signups.column_match') }}</th>
                  <th class="border-b border-line px-2 py-2.5">{{ t('webui.admin.signups.column_stops') }}</th>
                  <th class="border-b border-line px-2 py-2.5 text-right">
                    {{ t('webui.admin.signups.column_week') }}
                  </th>
                  <th class="border-b border-line px-2 py-2.5 text-right">{{ t('webui.common.on') }}</th>
                  <th class="w-10 border-b border-line px-1 py-2.5">
                    <span class="sr-only">{{ t('webui.admin.signups.column_actions') }}</span>
                  </th>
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
                    <span v-if="ruleDetail(rule)" class="block truncate text-caption text-mute">
                      {{ ruleDetail(rule) }}
                    </span>
                  </td>
                  <td class="border-b border-line px-2 py-3 whitespace-nowrap">
                    {{
                      rule.block_logins ? t('webui.admin.signups.stops_all') : t('webui.admin.signups.stops_signups')
                    }}
                  </td>
                  <td
                    class="border-b border-line px-2 py-3 text-right tabular-nums"
                    :title="t('webui.admin.signups.hits_total', { count: formatCount(rule.hits) })"
                  >
                    {{ compactNumber(rule.hits_week) }}
                  </td>
                  <td class="border-b border-line px-2 py-3 text-right">
                    <AdminSwitch
                      :checked="rule.is_active"
                      :label="t('webui.admin.signups.switch_label', { match: signupRuleMatch(rule) })"
                      :disabled="busy.includes(rule.id)"
                      @toggle="toggleRule(rule)"
                    />
                  </td>
                  <td class="border-b border-line px-1 py-1 text-right">
                    <DropdownMenu
                      :label="t('webui.admin.signups.rule_actions')"
                      :width="260"
                      :title="signupRuleMatch(rule)"
                    >
                      <template #trigger="{ toggle, expanded }">
                        <IconButton
                          icon="ellipsis-horizontal"
                          :label="t('webui.admin.signups.more_actions', { match: signupRuleMatch(rule) })"
                          :size="20"
                          aria-haspopup="menu"
                          :aria-expanded="expanded"
                          @click="toggle"
                        />
                      </template>
                      <DropdownItem v-if="rule.can_block_logins" @select="toggleLogins(rule)">
                        {{
                          rule.block_logins
                            ? t('webui.admin.signups.allow_logins')
                            : t('webui.admin.signups.stop_logins')
                        }}
                      </DropdownItem>
                      <DropdownItem @select="openNote(rule)">
                        {{ rule.note ? t('webui.admin.signups.edit_note') : t('webui.admin.signups.add_note') }}
                      </DropdownItem>
                      <DropdownItem
                        v-if="can('users.view') && accountQuery(rule)"
                        :to="{ name: 'adminUsers', query: { q: accountQuery(rule) } }"
                      >
                        {{ t('webui.admin.signups.find_accounts') }}
                      </DropdownItem>
                      <DropdownItem tone="danger" divided @select="((deleteError = ''), (deleting = rule))">
                        {{ t('webui.common.delete') }}
                      </DropdownItem>
                    </DropdownMenu>
                  </td>
                </tr>
              </tbody>
            </table>
            <div v-if="list.isPending.value" class="flex flex-col gap-1 pt-2" aria-busy="true">
              <div v-for="n in 6" :key="n" class="h-[52px] rounded-[14px] bg-screen" />
            </div>
            <div v-else-if="!rules.length" class="flex flex-col items-center gap-1.5 px-6 py-12 text-center">
              <span class="font-display text-title">
                {{ filtered ? t('webui.admin.signups.empty_filtered_title') : t('webui.admin.signups.empty_title') }}
              </span>
              <span class="text-body text-mute">
                {{ filtered ? t('webui.admin.signups.empty_filtered_body') : t('webui.admin.signups.empty_body') }}
              </span>
            </div>
          </div>

          <div v-if="rules.length" class="flex flex-wrap items-center gap-2.5">
            <span class="flex-1 text-small text-mute">
              {{ t('webui.admin.signups.rule_count', { count: formatCount(total) }, total) }}
            </span>
            <button
              v-if="list.hasNextPage.value"
              type="button"
              :class="textButton"
              :disabled="list.isFetchingNextPage.value"
              @click="list.fetchNextPage()"
            >
              {{ list.isFetchingNextPage.value ? t('webui.common.loading') : t('webui.common.show_more') }}
            </button>
          </div>
        </section>

        <section
          aria-labelledby="signups-networks"
          class="flex min-w-0 flex-[1_1_340px] flex-col gap-3.5 rounded-[28px] bg-tile p-[22px]"
        >
          <h2 id="signups-networks" class="text-title">{{ t('webui.admin.signups.networks_title') }}</h2>
          <div class="flex gap-4 text-small text-ink-soft" aria-hidden="true">
            <span class="flex items-center gap-1.5">
              <span class="size-2.5 rounded-[3px] bg-ink" />
              {{ t('webui.admin.signups.legend_allowed') }}
            </span>
            <span class="flex items-center gap-1.5">
              <span class="size-2.5 rounded-[3px] bg-faint" />
              {{ t('webui.admin.signups.legend_stopped') }}
            </span>
          </div>
          <template v-if="summary">
            <div
              v-for="network in networks"
              :key="network.asn"
              class="flex flex-col gap-1.5 border-t border-line pt-2.5"
            >
              <div class="flex justify-between gap-3 text-[14px]">
                <RouterLink
                  :to="{ name: 'adminNetwork', params: { asn: String(network.asn) } }"
                  class="min-w-0 truncate font-semibold hover:underline"
                >
                  {{ network.name }}
                </RouterLink>
                <span class="shrink-0 text-mute">
                  {{
                    t('webui.admin.signups.network_counts', {
                      allowed: formatCount(network.allowed),
                      stopped: formatCount(network.stopped),
                    })
                  }}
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
                  ? t('webui.admin.signups.networks_empty')
                  : t('webui.admin.signups.networks_no_ip')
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
      :title="t('webui.admin.signups.delete_title', { match: signupRuleMatch(deleting) })"
      :body="t('webui.admin.signups.delete_body')"
      :confirm-label="t('webui.common.delete')"
      :pending-label="t('webui.common.deleting')"
      tone="danger"
      :pending="remove.isPending.value"
      :error="deleteError"
      @confirm="confirmDelete"
      @close="deleting = null"
    />

    <ModalShell v-if="editingNote" :label="t('webui.admin.signups.note_dialog')" @close="editingNote = null">
      <form class="flex max-h-full w-full flex-col overflow-hidden rounded-tile bg-surface" @submit.prevent="saveNote">
        <header class="flex h-16 shrink-0 items-center justify-between gap-3 border-b border-line pr-3 pl-7">
          <h2 class="truncate font-display text-title-sm">
            {{ t('webui.admin.signups.note_title', { match: signupRuleMatch(editingNote) }) }}
          </h2>
          <IconButton icon="close" :label="t('webui.common.close')" @click="editingNote = null" />
        </header>
        <div class="flex flex-col gap-3 px-7 py-5">
          <FormField :label="t('webui.admin.signups.note_label')" for="rule-note-edit">
            <input
              id="rule-note-edit"
              v-model="noteDraft"
              type="text"
              maxlength="490"
              :placeholder="t('webui.admin.signups.note_placeholder')"
              :class="inputClass"
            />
          </FormField>
        </div>
        <footer class="flex shrink-0 flex-wrap items-center justify-end gap-3 border-t border-line px-7 py-3.5">
          <span v-if="noteError" class="mr-auto text-caption text-like" role="alert">{{ noteError }}</span>
          <button type="button" :class="secondaryButton" @click="editingNote = null">
            {{ t('webui.common.cancel') }}
          </button>
          <button type="submit" :class="primaryButton" :disabled="update.isPending.value">
            {{ update.isPending.value ? t('webui.common.saving') : t('webui.admin.signups.save_note') }}
          </button>
        </footer>
      </form>
    </ModalShell>
  </div>
</template>
