<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { RouterLink, useRoute, type RouteLocationRaw } from 'vue-router'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import DropdownItem from '@/components/DropdownItem.vue'
import DropdownMenu from '@/components/DropdownMenu.vue'
import EmojiText from '@/components/EmojiText.vue'
import FormField from '@/components/FormField.vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import SwitchRow from '@/components/SwitchRow.vue'
import SensitiveProfileModal from '@/components/admin/SensitiveProfileModal.vue'
import UserEditModal from '@/components/admin/UserEditModal.vue'
import { useAdminSession } from '@/composables/useAdmin'
import { useAdminUser, useMessageUser, useUserAction, useUserNotes, useUserRoles } from '@/composables/useAdminPeople'
import { getErrorMessage } from '@/lib/http'
import type { SuspendInput, UserAction } from '@/types/admin'
import { compactNumber, reasonLabel, USER_STATUS, userActionCopy } from '@/utils/admin'
import { inputClass, primaryButton, secondaryButton, textareaClass, textButton } from '@/utils/form'
import { formatCount, formatDate, timeAgo } from '@/utils/format'
import { stripEmoji } from '@/utils/richText'
const { t } = useI18n()

type SuspendLength = 'none' | '7' | '30' | 'date'

const SUSPEND_LENGTHS = computed<{ key: SuspendLength; label: string }[]>(() => [
  { key: 'none', label: t('webui.admin.user.suspend_until_lifted') },
  { key: '7', label: t('webui.admin.user.suspend_days', { count: 7 }) },
  { key: '30', label: t('webui.admin.user.suspend_days', { count: 30 }) },
  { key: 'date', label: t('webui.admin.user.suspend_pick_date') },
])

const route = useRoute()
const id = computed(() => String(route.params.id ?? ''))
const { session, can } = useAdminSession()
const user = useAdminUser(id)
const act = useUserAction()
const message = useMessageUser()
const notes = useUserNotes()
const roles = useUserRoles()

const data = computed(() => user.data.value ?? null)
const notice = ref('')
const confirming = ref<UserAction | null>(null)
const confirmError = ref('')
const reason = ref('')
const suspendNote = ref('')
const suspendLength = ref<SuspendLength>('none')
const suspendDate = ref('')
const suspendAppealable = ref(true)
const messageOpen = ref(false)
const messageText = ref('')
const messageError = ref('')
const noteText = ref('')
const noteError = ref('')
const rolesError = ref('')
let noticeTimer: ReturnType<typeof setTimeout> | undefined

watch([suspendLength, suspendDate], () => {
  confirmError.value = ''
})

watch(id, () => {
  notice.value = ''
  noteText.value = ''
  rolesError.value = ''
})

watch(data, (value) => {
  if (value) {
    document.title = `${stripEmoji(value.display_name ?? '', value.emojis) || value.username} · Users`
  }
})

const memberLabel = computed(() => {
  const d = data.value
  if (!d) {
    return ''
  }
  if (d.is_admin) {
    return t('webui.common.admin')
  }
  if (d.staff_roles.length) {
    return d.staff_roles.join(', ')
  }
  return {
    member: t('webui.common.member'),
    new: t('webui.admin.user.role_new'),
    limited: t('webui.admin.user.role_limited'),
    parental: t('webui.admin.user.role_parental'),
  }[d.member_role]
})

const chips = computed(() => {
  const d = data.value
  if (!d) {
    return []
  }
  const out: { label: string; tone: 'accent' | 'tile'; dot?: boolean }[] = []
  if (d.member_role === 'new') {
    out.push({ label: t('webui.admin.user.chip_new'), tone: 'accent' })
  }
  if (['suspended', 'deactivated', 'deleting', 'limited'].includes(d.status)) {
    out.push({ label: USER_STATUS[d.status].label, tone: d.status === 'suspended' ? 'accent' : 'tile' })
  }
  if (d.held) {
    out.push({
      label: t('webui.admin.user.chip_held', { count: formatCount(d.held) }, d.held),
      tone: 'tile',
      dot: true,
    })
  }
  if (d.open_reports) {
    out.push({
      label: t('webui.admin.user.chip_reports', { count: formatCount(d.open_reports) }, d.open_reports),
      tone: 'tile',
    })
  }
  if (!d.email_verified) {
    out.push({ label: t('webui.admin.user.chip_email'), tone: 'tile' })
  }
  if (d.flags.sensitive_profile) {
    out.push({ label: t('webui.admin.user.chip_sensitive'), tone: 'tile' })
  }
  return out
})

const signupFacts = computed(() => {
  const d = data.value
  if (!d) {
    return []
  }
  const facts: { k: string; v: string; to?: RouteLocationRaw }[] = [
    { k: t('webui.common.email'), v: d.email ?? t('webui.common.none') },
    { k: t('webui.admin.user.fact_ip'), v: d.signup.ip ?? t('webui.admin.user.fact_not_recorded') },
    {
      k: t('webui.common.country'),
      v: d.signup.country ?? t('webui.admin.user.unknown'),
      to: d.signup.country_code ? { name: 'adminUsers', query: { country: d.signup.country_code } } : undefined,
    },
    {
      k: t('webui.admin.user.fact_network'),
      v: d.signup.network ?? t('webui.admin.user.unknown'),
      to: d.signup.asn ? { name: 'adminNetwork', params: { asn: String(d.signup.asn) } } : undefined,
    },
    { k: t('webui.admin.user.fact_joined_via'), v: d.signup.source },
    { k: t('webui.common.joined'), v: d.created_at ? formatDate(d.created_at) : t('webui.admin.user.unknown') },
  ]
  return facts
})

const heldCount = computed(() => data.value?.posts_preview.filter((post) => post.held).length ?? 0)

const confirmCopy = computed(() => {
  const d = data.value
  return d && confirming.value ? userActionCopy(confirming.value, d.username) : null
})

const moreActions = computed<UserAction[]>(() => {
  const d = data.value
  if (!d || !d.can.act) {
    return []
  }
  const out: UserAction[] = []
  if (!d.email_verified) {
    out.push('verify_email')
  }
  out.push('password_reset')
  if (!d.flags.sensitive_profile) {
    out.push(d.flags.cw ? 'uncw' : 'cw')
  }
  out.push(d.flags.no_autolink ? 'autolink_on' : 'autolink_off')
  out.push(d.flags.unlisted ? 'relist' : 'unlist')
  out.push(d.flags.feed_hidden ? 'feed_show' : 'feed_hide')
  return out
})

const canBeStaff = computed(() => !!data.value && !['suspended', 'deactivated', 'deleting'].includes(data.value.status))

const activity = computed(() => {
  const stats = data.value?.stats
  return stats
    ? [
        { label: t('webui.common.posts'), value: stats.posts },
        { label: t('webui.common.followers'), value: stats.followers },
        { label: t('webui.common.following'), value: stats.following },
        { label: t('webui.admin.user.activity_reports'), value: stats.reports },
      ]
    : []
})

const staffRoleIds = computed(() => data.value?.roles.staff.map((role) => role.id) ?? [])

const editing = ref(false)
const labeling = ref(false)

function labelSaved(message: string) {
  labeling.value = false
  showNotice(message)
}

function editSaved(message: string) {
  editing.value = false
  showNotice(message)
}

watch(
  () => [data.value?.id, data.value?.can.edit, route.query.edit] as const,
  ([id, canEdit, flag]) => {
    if (id && canEdit && flag) {
      editing.value = true
      const url = new URL(window.location.href)
      url.searchParams.delete('edit')
      window.history.replaceState(window.history.state, '', url.pathname + url.search + url.hash)
    }
  },
  { immediate: true },
)

function showNotice(text: string) {
  notice.value = text
  clearTimeout(noticeTimer)
  noticeTimer = setTimeout(() => (notice.value = ''), 6000)
}

function prefillSuspension(action: UserAction) {
  const current = action === 'update_suspension' ? (data.value?.suspension ?? null) : null
  reason.value = current?.reason ?? ''
  suspendNote.value = current?.note ?? ''
  suspendLength.value = current?.ends_at ? 'date' : 'none'
  suspendDate.value = current?.ends_at ? localDay(new Date(current.ends_at)) : ''
  suspendAppealable.value = current ? current.appealable : true
}

function localDay(date: Date): string {
  const pad = (n: number) => String(n).padStart(2, '0')
  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`
}

const tomorrow = computed(() => localDay(new Date(Date.now() + 86_400_000)))

function suspendInput(): SuspendInput | null {
  let endsAt: string | null = null
  if (suspendLength.value === '7' || suspendLength.value === '30') {
    endsAt = new Date(Date.now() + Number(suspendLength.value) * 86_400_000).toISOString()
  } else if (suspendLength.value === 'date') {
    if (!suspendDate.value) {
      return null
    }
    endsAt = new Date(`${suspendDate.value}T23:59:00`).toISOString()
  }
  return {
    reason: reason.value.trim(),
    note: suspendNote.value.trim(),
    ends_at: endsAt,
    appealable: suspendAppealable.value,
  }
}

function run(action: UserAction) {
  const d = data.value
  if (!d) {
    return
  }
  if (userActionCopy(action, d.username).confirm) {
    confirmError.value = ''
    reason.value = ''
    if (action === 'suspend' || action === 'update_suspension') {
      prefillSuspension(action)
    }
    act.reset()
    confirming.value = action
    return
  }
  perform(action)
}

function perform(action: UserAction) {
  const d = data.value
  if (!d || act.isPending.value) {
    return
  }
  const suspending = action === 'suspend' || action === 'update_suspension'
  const suspend = suspending ? suspendInput() : undefined
  if (suspend === null) {
    confirmError.value = t('webui.admin.user.end_date_missing')
    return
  }
  act.mutate(
    {
      id: d.id,
      action,
      reason: action === 'feed_hide' ? reason.value.trim() || undefined : undefined,
      suspend,
    },
    {
      onSuccess: () => {
        confirming.value = null
        showNotice(`${userActionCopy(action, d.username).done}.`)
      },
      onError: (error) => {
        const text = getErrorMessage(error, t('webui.admin.user.action_failed'))
        if (confirming.value) {
          confirmError.value = text
        } else {
          showNotice(text)
        }
      },
    },
  )
}

function confirmRun() {
  if (confirming.value) {
    perform(confirming.value)
  }
}

function openMessage() {
  messageText.value = ''
  messageError.value = ''
  message.reset()
  messageOpen.value = true
}

function sendMessage() {
  const d = data.value
  const text = messageText.value.trim()
  if (!d || text.length < 5 || text.length > 500 || message.isPending.value) {
    return
  }
  messageError.value = ''
  message.mutate(
    { id: d.id, message: text },
    {
      onSuccess: () => {
        messageOpen.value = false
        showNotice(t('webui.admin.user.notice_emailed', { name: d.username }))
      },
      onError: (error) => {
        messageError.value = getErrorMessage(error, t('webui.admin.user.email_failed'))
      },
    },
  )
}

function saveNote() {
  const d = data.value
  const text = noteText.value.trim()
  if (!d || !text || notes.add.isPending.value) {
    return
  }
  noteError.value = ''
  notes.add.mutate(
    { id: d.id, note: text },
    {
      onSuccess: () => {
        noteText.value = ''
      },
      onError: (error) => {
        noteError.value = getErrorMessage(error, t('webui.admin.user.note_failed'))
      },
    },
  )
}

function removeNote(noteId: string) {
  const d = data.value
  if (!d) {
    return
  }
  notes.remove.mutate({ id: d.id, noteId })
}

function toggleStaffRole(roleId: string, value: boolean) {
  const d = data.value
  if (!d) {
    return
  }
  const next = value ? [...staffRoleIds.value, roleId] : staffRoleIds.value.filter((entry) => entry !== roleId)
  rolesError.value = ''
  roles.mutate(
    { id: d.id, input: { staff_roles: next } },
    { onError: (error) => (rolesError.value = getErrorMessage(error, t('webui.admin.user.roles_failed'))) },
  )
}

function toggleAdmin(value: boolean) {
  const d = data.value
  if (!d) {
    return
  }
  rolesError.value = ''
  roles.mutate(
    { id: d.id, input: { is_admin: value } },
    { onError: (error) => (rolesError.value = getErrorMessage(error, t('webui.admin.user.roles_failed'))) },
  )
}

const suspension = computed(() => data.value?.suspension ?? null)

const suspensionTitle = computed(() => {
  const s = suspension.value
  if (!s) {
    return ''
  }
  if (s.deletion_requested_at) {
    return t('webui.admin.user.suspension_deletion')
  }
  return s.ends_at
    ? t('webui.admin.user.suspension_until', { date: formatDate(s.ends_at) })
    : t('webui.admin.user.suspension_open')
})

const suspensionMeta = computed(() => {
  const s = suspension.value
  if (!s) {
    return ''
  }
  const parts = [
    s.by
      ? t('webui.admin.user.meta_since_by', { date: formatDate(s.since), name: s.by })
      : t('webui.admin.user.meta_since', { date: formatDate(s.since) }),
  ]
  if (s.deletion_requested_at) {
    parts.push(
      t('webui.admin.user.meta_deleted', {
        date: formatDate(new Date(Date.parse(s.deletion_requested_at) + 30 * 86_400_000)),
      }),
    )
  } else if (s.appeal?.status === 'open') {
    parts.push(t('webui.admin.user.meta_appeal_open'))
  } else if (s.next_appeal_at) {
    parts.push(t('webui.admin.user.meta_appeal_again', { date: formatDate(s.next_appeal_at) }))
  } else if (!s.appealable) {
    parts.push(t('webui.admin.user.meta_appeals_off'))
  } else {
    parts.push(t('webui.admin.user.meta_can_appeal'))
  }
  return parts.join(' · ')
})

function eventText(event: { type: string; text: string; reason?: string }): string {
  return event.type === 'report'
    ? t('webui.admin.user.event_reported', { reason: reasonLabel(event.reason).toLowerCase() })
    : event.text
}

onBeforeUnmount(() => clearTimeout(noticeTimer))
</script>

<template>
  <div class="mx-auto flex w-full max-w-[1320px] flex-col gap-6">
    <RouterLink
      :to="{ name: 'adminUsers' }"
      class="inline-flex items-center gap-1.5 self-start text-body font-semibold text-accent"
    >
      <AppIcon name="chevron-back" :size="16" />
      {{ t('webui.admin.user.back') }}
    </RouterLink>

    <div v-if="user.isError.value" class="rounded-[32px] bg-tile p-8">
      <p class="text-body-lg font-semibold">{{ t('webui.admin.user.load_failed') }}</p>
      <p class="mt-1 text-body text-mute">{{ getErrorMessage(user.error.value) }}</p>
      <button type="button" :class="textButton" @click="user.refetch()">{{ t('webui.common.try_again') }}</button>
    </div>

    <template v-else-if="data">
      <div class="flex flex-wrap items-center gap-x-7 gap-y-5">
        <Avatar :src="data.avatar" :name="data.username" :size="104" />
        <div class="flex min-w-[min(100%,360px)] flex-1 flex-col gap-2">
          <h1
            class="font-display text-[40px] leading-none font-extrabold tracking-[-0.05em] break-words sm:text-[56px]"
          >
            <EmojiText v-if="data.display_name" :text="data.display_name" :emojis="data.emojis" />
            <template v-else>{{ data.username }}</template>
          </h1>
          <p class="text-body-lg text-ink-soft">
            {{
              t('webui.admin.user.header_line', {
                name: data.username,
                role: memberLabel,
                time: timeAgo(data.created_at),
              })
            }}
          </p>
          <div v-if="chips.length" class="flex flex-wrap gap-1.5">
            <span
              v-for="chip in chips"
              :key="chip.label"
              class="inline-flex h-7 items-center gap-2 rounded-full px-3 text-small font-semibold"
              :class="chip.tone === 'accent' ? 'bg-accent text-on-accent' : 'bg-tile'"
            >
              <span v-if="chip.dot" class="size-2 rounded-full bg-accent" aria-hidden="true" />
              {{ chip.label }}
            </span>
          </div>
        </div>
        <div class="flex flex-wrap items-center gap-2">
          <a
            v-if="data.url && data.status !== 'suspended'"
            :href="data.url"
            target="_blank"
            rel="noopener"
            :class="secondaryButton"
          >
            {{ t('webui.common.view_profile') }}
          </a>
          <button v-if="data.can.message" type="button" :class="secondaryButton" @click="openMessage">
            {{ t('webui.common.message') }}
          </button>
          <button
            v-if="data.can.limit"
            type="button"
            :class="secondaryButton"
            :disabled="act.isPending.value"
            @click="run(data.member_role === 'limited' ? 'unlimit' : 'limit')"
          >
            {{ data.member_role === 'limited' ? t('webui.admin.user.remove_limit') : t('webui.admin.user.limit') }}
          </button>
          <button
            v-if="data.can.suspend && data.status !== 'deleting'"
            type="button"
            :class="primaryButton"
            :disabled="act.isPending.value"
            @click="run(data.status === 'suspended' ? 'unsuspend' : 'suspend')"
          >
            {{ data.status === 'suspended' ? t('webui.admin.user.lift_suspension') : t('webui.admin.user.suspend') }}
          </button>
          <DropdownMenu
            v-if="moreActions.length || data.can.edit"
            :label="t('webui.admin.user.more_actions')"
            :width="300"
          >
            <template #trigger="{ toggle, expanded }">
              <button
                type="button"
                :aria-label="t('webui.admin.user.more_actions')"
                aria-haspopup="menu"
                :aria-expanded="expanded"
                class="flex size-touch items-center justify-center rounded-full bg-tile hover:bg-screen"
                @click="toggle"
              >
                <AppIcon name="ellipsis-horizontal" :size="22" />
              </button>
            </template>
            <DropdownItem v-for="action in moreActions" :key="action" @select="run(action)">
              {{ userActionCopy(action, data.username).label }}
            </DropdownItem>
            <DropdownItem v-if="data.can.act" divided data-sensitive-profile-action @select="labeling = true">
              {{
                data.flags.sensitive_profile
                  ? t('webui.admin.user.sensitive_edit')
                  : t('webui.admin.user.sensitive_mark')
              }}
            </DropdownItem>
            <DropdownItem v-if="data.can.edit" :divided="data.can.act" @select="editing = true">
              {{ t('webui.admin.user.edit_profile') }}
            </DropdownItem>
          </DropdownMenu>
        </div>
      </div>

      <p
        v-if="notice"
        role="status"
        class="inline-flex h-10 items-center self-start rounded-full bg-tile px-4 text-body font-semibold"
      >
        {{ notice }}
      </p>
      <p v-if="data.protected" class="rounded-[18px] bg-tile px-[18px] py-3.5 text-body text-ink-soft">
        {{ data.protected }}
      </p>

      <section
        v-if="suspension"
        aria-labelledby="user-suspension"
        class="flex flex-wrap items-start gap-x-6 gap-y-4 rounded-[32px] bg-tile p-6"
        data-user-suspension
      >
        <div class="flex min-w-[min(100%,420px)] flex-1 flex-col gap-3">
          <div class="flex flex-col gap-1">
            <h2 id="user-suspension" class="text-title">{{ suspensionTitle }}</h2>
            <p class="m-0 text-body text-ink-soft">{{ suspensionMeta }}</p>
          </div>
          <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
            <div class="flex flex-col gap-1 rounded-[18px] bg-surface px-4 py-3">
              <span class="text-small font-semibold text-mute">
                {{ t('webui.admin.user.suspension_reason_label') }}
              </span>
              <p class="m-0 text-body break-words whitespace-pre-line">
                {{ suspension.reason || t('webui.admin.user.suspension_no_reason') }}
              </p>
            </div>
            <div class="flex flex-col gap-1 rounded-[18px] bg-surface px-4 py-3">
              <span class="text-small font-semibold text-mute">{{ t('webui.admin.user.suspension_note_label') }}</span>
              <p class="m-0 text-body break-words whitespace-pre-line">
                {{ suspension.note || t('webui.admin.user.suspension_no_note') }}
              </p>
            </div>
          </div>
          <figure
            v-if="suspension.appeal?.status === 'open'"
            class="m-0 flex flex-col gap-1.5 rounded-[18px] bg-surface px-4 py-3"
          >
            <blockquote class="m-0 text-body break-words whitespace-pre-line">
              {{ suspension.appeal.message }}
            </blockquote>
            <figcaption class="text-small text-mute">
              {{
                t('webui.admin.user.appeal_caption', {
                  name: data.username,
                  time: timeAgo(suspension.appeal.created_at),
                })
              }}
            </figcaption>
          </figure>
        </div>
        <div class="flex flex-wrap gap-2">
          <RouterLink
            v-if="suspension.appeal?.status === 'open' && can('appeals')"
            :to="{ name: 'adminAppeals', query: { id: `a${suspension.appeal.id}` } }"
            :class="secondaryButton"
          >
            {{ t('webui.admin.user.open_appeal') }}
          </RouterLink>
          <button
            v-if="data.can.suspend && data.status === 'suspended'"
            type="button"
            :class="secondaryButton"
            @click="run('update_suspension')"
          >
            {{ t('webui.common.edit') }}
          </button>
        </div>
      </section>

      <div class="grid grid-flow-dense grid-cols-1 gap-3.5 md:grid-cols-2 xl:grid-cols-4">
        <section
          :aria-label="t('webui.admin.user.activity_label')"
          class="grid grid-cols-2 gap-3 rounded-[32px] bg-tile p-6 sm:grid-cols-4 md:col-span-2"
        >
          <div v-for="stat in activity" :key="stat.label" class="flex flex-col gap-1.5">
            <span class="text-label text-mute">{{ stat.label }}</span>
            <span class="font-display text-[32px] leading-none font-extrabold tracking-[-0.045em] tabular-nums">
              {{ compactNumber(stat.value) }}
            </span>
          </div>
        </section>

        <section
          aria-labelledby="user-signup"
          class="flex flex-col gap-1.5 rounded-[32px] bg-tile p-6 md:col-span-2 xl:row-span-2"
        >
          <h2 id="user-signup" class="mb-2 text-title">{{ t('webui.admin.user.signup_title') }}</h2>
          <dl class="m-0">
            <div
              v-for="fact in signupFacts"
              :key="fact.k"
              class="flex justify-between gap-4 border-t border-line py-3 text-body"
            >
              <dt class="text-mute">{{ fact.k }}</dt>
              <dd class="m-0 text-right font-semibold break-all">
                <RouterLink v-if="fact.to" :to="fact.to" class="text-accent">{{ fact.v }}</RouterLink>
                <template v-else>{{ fact.v }}</template>
              </dd>
            </div>
          </dl>
          <div
            v-if="data.similar && data.similar.week > 0"
            class="mt-auto flex flex-col gap-1 rounded-[20px] bg-surface px-[18px] py-4"
          >
            <span class="font-semibold">
              {{
                t(
                  'webui.admin.user.similar_title',
                  { count: formatCount(data.similar.week), asn: `AS${data.similar.asn}` },
                  data.similar.week,
                )
              }}
            </span>
            <span class="text-body text-mute">
              {{
                data.similar.held
                  ? t('webui.admin.user.similar_held', { count: formatCount(data.similar.held) })
                  : t('webui.admin.user.similar_held_none')
              }}
            </span>
            <div class="-mb-2 -ml-0.5 flex flex-wrap gap-x-4">
              <RouterLink :to="{ name: 'adminNetwork', params: { asn: String(data.similar.asn) } }" :class="textButton">
                {{ t('webui.admin.user.open_network') }}
              </RouterLink>
              <RouterLink
                :to="{ name: 'adminUsers', query: { network: String(data.similar.asn) } }"
                :class="textButton"
              >
                {{ t('webui.admin.user.see_accounts') }}
              </RouterLink>
              <RouterLink
                v-if="can('signups')"
                :to="{ name: 'adminSignups', query: { add: 'asn', pattern: String(data.similar.asn) } }"
                :class="textButton"
              >
                {{ t('webui.admin.user.add_rule') }}
              </RouterLink>
            </div>
          </div>
        </section>

        <section
          aria-labelledby="user-posts"
          class="flex flex-col gap-3.5 rounded-[32px] bg-tile p-6 md:col-span-2 xl:row-span-2"
        >
          <div class="flex items-baseline gap-3">
            <h2 id="user-posts" class="flex-1 text-title">{{ t('webui.common.posts') }}</h2>
            <span class="text-small text-mute">
              {{
                heldCount
                  ? t(
                      'webui.admin.user.posts_count_held',
                      { count: formatCount(data.stats.posts), held: formatCount(heldCount) },
                      data.stats.posts,
                    )
                  : t('webui.admin.user.posts_count', { count: formatCount(data.stats.posts) }, data.stats.posts)
              }}
            </span>
            <RouterLink :to="{ name: 'adminUserContent', params: { id } }" :class="textButton">
              {{ t('webui.common.see_all') }}
            </RouterLink>
          </div>
          <div v-if="data.posts_preview.length" class="grid grid-cols-3 gap-1.5">
            <a
              v-for="post in data.posts_preview"
              :key="post.id"
              :href="post.url ?? undefined"
              target="_blank"
              rel="noopener"
              :aria-label="
                post.held
                  ? t('webui.admin.user.post_held_label', { text: post.text || t('webui.admin.user.post_fallback') })
                  : post.text || t('webui.admin.user.post_fallback')
              "
              class="relative flex aspect-square items-end overflow-hidden rounded-[12px] bg-surface p-2"
            >
              <img
                v-if="post.image"
                :src="post.image"
                alt=""
                loading="lazy"
                class="absolute inset-0 size-full object-cover"
                :class="post.sensitive ? 'blur-md' : ''"
              />
              <span v-else class="line-clamp-4 text-caption text-ink-soft">
                <EmojiText :text="post.text" :emojis="post.emojis" />
              </span>
              <span
                v-if="post.held"
                class="relative inline-flex h-6 items-center rounded-full bg-surface px-2.5 text-caption font-semibold text-ink"
              >
                {{ t('webui.admin.user.post_held') }}
              </span>
            </a>
          </div>
          <p v-else class="text-body text-mute">{{ t('webui.common.no_posts_yet') }}</p>
        </section>

        <section aria-labelledby="user-reports" class="flex flex-col gap-1.5 rounded-[32px] bg-tile p-6 md:col-span-2">
          <div class="mb-2 flex items-baseline justify-between gap-3">
            <h2 id="user-reports" class="text-title">{{ t('webui.admin.user.reports_title') }}</h2>
            <RouterLink
              v-if="can('reports') && data.reports_list.length"
              :to="{ name: 'adminReports' }"
              :class="textButton"
            >
              {{ t('webui.admin.user.open_reports') }}
            </RouterLink>
          </div>
          <div
            v-for="report in data.reports_list"
            :key="report.id"
            class="grid grid-cols-[1fr_auto] gap-x-3 gap-y-0.5 border-t border-line py-3 text-body"
          >
            <span class="font-semibold">
              {{
                report.open
                  ? reasonLabel(report.reason)
                  : t('webui.admin.user.report_closed', { reason: reasonLabel(report.reason) })
              }}
            </span>
            <span class="text-mute">{{ timeAgo(report.created_at) }}</span>
            <span class="col-span-2 text-ink-soft">
              {{
                t(
                  report.object === 'account'
                    ? 'webui.admin.user.report_on_account'
                    : report.object === 'post'
                      ? 'webui.admin.user.report_on_post'
                      : report.object === 'story'
                        ? 'webui.admin.user.report_on_story'
                        : 'webui.admin.user.report_on_other',
                  { who: report.reporter ? `@${report.reporter}` : t('webui.admin.user.reporter_fallback') },
                )
              }}
            </span>
          </div>
          <p v-if="!data.reports_list.length" class="border-t border-line pt-3 text-body text-mute">
            {{ t('webui.admin.user.reports_empty') }}
          </p>
        </section>

        <section aria-labelledby="user-account" class="flex flex-col gap-3 rounded-[32px] bg-tile p-6">
          <h2 id="user-account" class="text-title">{{ t('webui.common.account') }}</h2>
          <div class="flex justify-between gap-3 text-body">
            <span class="text-mute">{{ t('webui.admin.user.role_label') }}</span>
            <span class="text-right font-semibold">
              {{
                data.is_admin || data.staff_roles.length
                  ? t('webui.admin.user.role_staff')
                  : data.roles.member === 'limited'
                    ? t('webui.admin.user.role_limited')
                    : data.roles.member === 'parental'
                      ? t('webui.admin.user.role_parental')
                      : data.roles.new_until
                        ? t('webui.admin.user.role_new_until', { date: formatDate(data.roles.new_until) })
                        : t('webui.common.member')
              }}
            </span>
          </div>
          <div class="flex justify-between gap-3 text-body">
            <span class="text-mute">{{ t('webui.common.email') }}</span>
            <span class="font-semibold">
              {{ data.email_verified ? t('webui.common.verified') : t('webui.admin.user.email_not_verified') }}
            </span>
          </div>
          <div class="flex justify-between gap-3 text-body">
            <span class="text-mute">{{ t('webui.admin.user.two_factor') }}</span>
            <span class="font-semibold">{{ data.two_factor ? t('webui.common.on') : t('webui.common.off') }}</span>
          </div>
          <div class="flex justify-between gap-3 text-body">
            <span class="text-mute">{{ t('webui.admin.user.last_active') }}</span>
            <span class="font-semibold">
              {{ data.last_active_at ? timeAgo(data.last_active_at) : t('webui.common.never') }}
            </span>
          </div>
          <template v-if="data.roles.available && data.can.roles">
            <div class="mt-1 flex flex-col rounded-[20px] bg-surface px-4 pt-2 pb-1">
              <span class="text-micro font-bold tracking-[0.06em] text-mute uppercase">
                {{ t('webui.admin.user.staff_label') }}
              </span>
              <SwitchRow
                :label="t('webui.common.admin')"
                :hint="t('webui.admin.user.admin_hint')"
                :model-value="data.is_admin"
                :disabled="roles.isPending.value || (!data.is_admin && !canBeStaff)"
                @update:model-value="toggleAdmin"
              />
              <div v-for="role in data.roles.available" :key="role.id" class="border-t border-line">
                <SwitchRow
                  :label="role.name"
                  :model-value="staffRoleIds.includes(role.id)"
                  :disabled="roles.isPending.value || data.is_admin || !canBeStaff"
                  @update:model-value="toggleStaffRole(role.id, $event)"
                />
              </div>
            </div>
            <p v-if="rolesError" class="text-small text-like" role="alert">{{ rolesError }}</p>
          </template>
          <div v-else-if="data.roles.staff.length" class="flex justify-between gap-3 text-body">
            <span class="text-mute">{{ t('webui.admin.user.staff_roles') }}</span>
            <span class="text-right font-semibold">{{ data.roles.staff.map((r) => r.name).join(', ') }}</span>
          </div>
        </section>

        <section aria-labelledby="user-history" class="flex flex-col gap-1 rounded-[32px] bg-tile p-6">
          <h2 id="user-history" class="mb-2 text-title">{{ t('webui.admin.user.history_title') }}</h2>
          <ol class="m-0 list-none p-0">
            <li
              v-for="(event, index) in data.history"
              :key="index"
              class="grid grid-cols-[8px_1fr] gap-3 border-t border-line py-2.5 text-body"
            >
              <span
                class="mt-[7px] size-2 rounded-full"
                :class="
                  event.type === 'staff' ||
                  event.type === 'warning' ||
                  event.type === 'report' ||
                  event.type === 'appeal'
                    ? 'bg-accent'
                    : 'bg-faint'
                "
              />
              <span class="flex flex-col">
                <span class="font-semibold">{{ eventText(event) }}</span>
                <span v-if="event.detail" class="line-clamp-2 text-small break-words text-ink-soft">
                  {{ event.detail }}
                </span>
                <span class="text-small text-mute">
                  {{
                    event.actor
                      ? t('webui.admin.user.history_by', { time: timeAgo(event.at), actor: event.actor })
                      : timeAgo(event.at)
                  }}
                </span>
              </span>
            </li>
          </ol>
        </section>

        <section aria-labelledby="user-notes" class="flex flex-col gap-3 rounded-[32px] bg-tile p-6 md:col-span-2">
          <h2 id="user-notes" class="text-title">{{ t('webui.admin.user.notes_title') }}</h2>
          <div
            v-for="note in data.notes"
            :key="note.id"
            class="flex flex-col gap-1 rounded-[18px] bg-surface px-4 py-3"
          >
            <p class="m-0 text-body break-words whitespace-pre-line">{{ note.message }}</p>
            <span class="flex items-center gap-3 text-small text-mute">
              {{ note.author ? `@${note.author}` : t('webui.admin.user.staff_label') }} · {{ timeAgo(note.created_at) }}
              <button
                v-if="note.mine || session?.is_admin"
                type="button"
                class="font-semibold text-accent disabled:opacity-40"
                :disabled="notes.remove.isPending.value"
                @click="removeNote(note.id)"
              >
                {{ t('webui.common.remove') }}
              </button>
            </span>
          </div>
          <form v-if="can('users.act')" class="flex flex-col gap-2.5" @submit.prevent="saveNote">
            <label for="user-note" class="sr-only">{{ t('webui.admin.user.note_label') }}</label>
            <textarea
              id="user-note"
              v-model="noteText"
              rows="3"
              maxlength="500"
              :placeholder="t('webui.admin.user.note_label')"
              :class="textareaClass"
              class="resize-y bg-surface"
            />
            <div class="flex items-center gap-3">
              <button
                type="submit"
                class="inline-flex h-11 items-center rounded-full bg-ink px-5 font-semibold text-bg disabled:opacity-40"
                :disabled="!noteText.trim() || notes.add.isPending.value"
              >
                {{ notes.add.isPending.value ? t('webui.common.saving') : t('webui.admin.user.save_note') }}
              </button>
              <span v-if="noteError" class="text-small text-like" role="alert">{{ noteError }}</span>
            </div>
          </form>
        </section>

        <section
          v-if="data.can.delete"
          aria-labelledby="user-delete"
          class="flex flex-wrap items-center gap-x-6 gap-y-3 rounded-[32px] bg-tile p-6 md:col-span-2 xl:col-span-4"
        >
          <div class="flex min-w-[min(100%,420px)] flex-1 flex-col gap-1">
            <h2 id="user-delete" class="text-title">{{ t('webui.admin.user.delete_title') }}</h2>
            <p class="m-0 text-body text-ink-soft">
              {{ t('webui.admin.user.delete_body', { count: formatCount(data.stats.posts) }, data.stats.posts) }}
            </p>
          </div>
          <div class="flex flex-wrap gap-2">
            <button v-if="data.can.block_delete" type="button" :class="secondaryButton" @click="run('block_delete')">
              {{ t('webui.admin.user.delete_block') }}
            </button>
            <button type="button" :class="secondaryButton" @click="run('delete')">
              {{ t('webui.admin.user.delete_and_posts') }}
            </button>
          </div>
        </section>
      </div>
    </template>

    <div v-else class="flex flex-col gap-6" aria-busy="true">
      <div class="flex items-center gap-7">
        <div class="size-[104px] rounded-full bg-tile" />
        <div class="h-16 w-[360px] rounded-[20px] bg-tile" />
      </div>
      <div class="grid grid-cols-1 gap-3.5 md:grid-cols-2 xl:grid-cols-4">
        <div v-for="n in 6" :key="n" class="h-[220px] rounded-[32px] bg-tile" />
      </div>
    </div>

    <ConfirmModal
      v-if="confirming && confirmCopy && data"
      :title="confirmCopy.confirm ?? confirmCopy.label"
      :body="confirmCopy.body"
      :confirm-label="confirmCopy.confirm ?? confirmCopy.label"
      :pending-label="t('webui.admin.user.working')"
      :tone="confirmCopy.danger ? 'danger' : 'default'"
      :pending="act.isPending.value"
      :error="confirmError"
      :acknowledge="confirmCopy.danger ? t('webui.admin.user.acknowledge') : ''"
      @confirm="confirmRun"
      @close="confirming = null"
    >
      <template v-if="confirming === 'suspend' || confirming === 'update_suspension'">
        <FormField :label="t('webui.admin.user.suspend_reason')" for="suspend-reason">
          <textarea id="suspend-reason" v-model="reason" rows="3" maxlength="1000" :class="textareaClass" />
        </FormField>
        <p class="-mt-2 text-small text-mute">{{ t('webui.admin.user.suspend_reason_hint') }}</p>
        <FormField :label="t('webui.admin.user.suspend_note')" for="suspend-note">
          <textarea
            id="suspend-note"
            v-model="suspendNote"
            rows="2"
            maxlength="1000"
            :placeholder="t('webui.admin.user.suspend_note_placeholder')"
            :class="textareaClass"
          />
        </FormField>
        <div class="flex flex-col gap-2">
          <span class="text-small font-semibold text-mute">{{ t('webui.admin.user.suspend_length') }}</span>
          <div role="radiogroup" :aria-label="t('webui.admin.user.suspend_length')" class="flex flex-wrap gap-2">
            <button
              v-for="option in SUSPEND_LENGTHS"
              :key="option.key"
              type="button"
              role="radio"
              :aria-checked="suspendLength === option.key"
              class="h-9 rounded-full px-4 text-small font-semibold"
              :class="suspendLength === option.key ? 'bg-ink text-bg' : 'bg-tile hover:bg-screen'"
              @click="suspendLength = option.key"
            >
              {{ option.label }}
            </button>
          </div>
          <input
            v-if="suspendLength === 'date'"
            v-model="suspendDate"
            type="date"
            :min="tomorrow"
            :aria-label="t('webui.admin.user.suspend_until_label')"
            :class="inputClass"
          />
        </div>
        <SwitchRow
          v-model="suspendAppealable"
          :label="t('webui.admin.user.suspend_appealable')"
          :hint="t('webui.admin.user.suspend_appealable_hint')"
        />
      </template>
      <FormField v-else-if="confirming === 'feed_hide'" :label="t('webui.admin.user.feed_note_label')" for="feed-note">
        <textarea id="feed-note" v-model="reason" rows="3" maxlength="500" :class="textareaClass" />
      </FormField>
    </ConfirmModal>

    <UserEditModal v-if="editing && data" :user="data" @close="editing = false" @saved="editSaved" />
    <SensitiveProfileModal
      v-if="labeling && data"
      :target="{ kind: 'local', id: data.id, acct: data.username, labels: data.flags.sensitive_profile ?? null }"
      @close="labeling = false"
      @saved="labelSaved"
    />

    <ModalShell
      v-if="messageOpen && data"
      :label="t('webui.admin.user.email_title', { name: data.username })"
      @close="messageOpen = false"
    >
      <form
        class="flex max-h-full w-full flex-col overflow-hidden rounded-tile bg-surface"
        @submit.prevent="sendMessage"
      >
        <header class="flex h-16 shrink-0 items-center justify-between gap-3 border-b border-line pr-3 pl-7">
          <h2 class="truncate font-display text-title-sm">
            {{ t('webui.admin.user.email_title', { name: data.username }) }}
          </h2>
          <IconButton icon="close" :label="t('webui.common.close')" @click="messageOpen = false" />
        </header>
        <div class="flex flex-col gap-3 px-7 py-5">
          <p class="m-0 text-body text-ink-soft">{{ t('webui.admin.user.email_hint') }}</p>
          <FormField :label="t('webui.common.message')" for="user-message">
            <textarea id="user-message" v-model="messageText" rows="6" maxlength="500" :class="textareaClass" />
          </FormField>
          <span class="text-small text-mute">
            {{
              t(
                'webui.admin.user.characters_left',
                { count: formatCount(500 - messageText.length) },
                500 - messageText.length,
              )
            }}
          </span>
        </div>
        <footer class="flex shrink-0 flex-wrap items-center justify-end gap-3 border-t border-line px-7 py-3.5">
          <span v-if="messageError" class="mr-auto text-caption text-like" role="alert">{{ messageError }}</span>
          <button type="button" :class="secondaryButton" @click="messageOpen = false">
            {{ t('webui.common.cancel') }}
          </button>
          <button
            type="submit"
            :class="primaryButton"
            :disabled="messageText.trim().length < 5 || message.isPending.value"
          >
            {{ message.isPending.value ? t('webui.common.sending') : t('webui.admin.user.send_email') }}
          </button>
        </footer>
      </form>
    </ModalShell>
  </div>
</template>
