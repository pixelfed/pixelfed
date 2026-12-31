<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue'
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
import { formatCount, formatDate, pluralize, timeAgo } from '@/utils/format'
import { stripEmoji } from '@/utils/richText'

type SuspendLength = 'none' | '7' | '30' | 'date'

const SUSPEND_LENGTHS: { key: SuspendLength; label: string }[] = [
  { key: 'none', label: 'Until lifted' },
  { key: '7', label: '7 days' },
  { key: '30', label: '30 days' },
  { key: 'date', label: 'Pick a date' },
]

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
    return 'Admin'
  }
  if (d.staff_roles.length) {
    return d.staff_roles.join(', ')
  }
  return {
    member: 'Member',
    new: 'New member',
    limited: 'Limited',
    parental: 'Parental controls',
  }[d.member_role]
})

const chips = computed(() => {
  const d = data.value
  if (!d) {
    return []
  }
  const out: { label: string; tone: 'accent' | 'tile'; dot?: boolean }[] = []
  if (d.member_role === 'new') {
    out.push({ label: 'New account', tone: 'accent' })
  }
  if (['suspended', 'deactivated', 'deleting', 'limited'].includes(d.status)) {
    out.push({ label: USER_STATUS[d.status].label, tone: d.status === 'suspended' ? 'accent' : 'tile' })
  }
  if (d.held) {
    out.push({ label: `Autospam is holding ${pluralize(d.held, 'post', 'posts')}`, tone: 'tile', dot: true })
  }
  if (d.open_reports) {
    out.push({ label: pluralize(d.open_reports, 'open report', 'open reports'), tone: 'tile' })
  }
  if (!d.email_verified) {
    out.push({ label: 'Email not verified', tone: 'tile' })
  }
  if (d.flags.sensitive_profile) {
    out.push({ label: 'Sensitive profile', tone: 'tile' })
  }
  return out
})

const signupFacts = computed(() => {
  const d = data.value
  if (!d) {
    return []
  }
  const facts: { k: string; v: string; to?: RouteLocationRaw }[] = [
    { k: 'Email', v: d.email ?? 'None' },
    { k: 'IP address', v: d.signup.ip ?? 'Not recorded' },
    {
      k: 'Country',
      v: d.signup.country ?? 'Unknown',
      to: d.signup.country_code ? { name: 'adminUsers', query: { country: d.signup.country_code } } : undefined,
    },
    {
      k: 'Network',
      v: d.signup.network ?? 'Unknown',
      to: d.signup.asn ? { name: 'adminNetwork', params: { asn: String(d.signup.asn) } } : undefined,
    },
    { k: 'Joined via', v: d.signup.source },
    { k: 'Joined', v: d.created_at ? formatDate(d.created_at) : 'Unknown' },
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
  if (d.member_role === 'new' && !d.staff_roles.length) {
    out.push('make_member')
  }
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
        { label: 'Posts', value: stats.posts },
        { label: 'Followers', value: stats.followers },
        { label: 'Following', value: stats.following },
        { label: 'Open reports', value: stats.reports },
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
    confirmError.value = 'Pick an end date.'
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
        const text = getErrorMessage(error, 'That did not work. Try again.')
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
        showNotice(`Email sent to @${d.username}.`)
      },
      onError: (error) => {
        messageError.value = getErrorMessage(error, 'The email could not be sent.')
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
        noteError.value = getErrorMessage(error, 'The note could not be saved.')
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
    { onError: (error) => (rolesError.value = getErrorMessage(error, 'That change could not be saved.')) },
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
    { onError: (error) => (rolesError.value = getErrorMessage(error, 'That change could not be saved.')) },
  )
}

const suspension = computed(() => data.value?.suspension ?? null)

const suspensionTitle = computed(() => {
  const s = suspension.value
  if (!s) {
    return ''
  }
  if (s.deletion_requested_at) {
    return 'Suspended, asked to be deleted'
  }
  return s.ends_at ? `Suspended until ${formatDate(s.ends_at)}` : 'Suspended until lifted'
})

const suspensionMeta = computed(() => {
  const s = suspension.value
  if (!s) {
    return ''
  }
  const parts = [`Since ${formatDate(s.since)}${s.by ? ` by @${s.by}` : ''}`]
  if (s.deletion_requested_at) {
    parts.push(`Account deleted ${formatDate(new Date(Date.parse(s.deletion_requested_at) + 30 * 86_400_000))}`)
  } else if (s.appeal?.status === 'open') {
    parts.push('Appeal open')
  } else if (s.next_appeal_at) {
    parts.push(`Can appeal again ${formatDate(s.next_appeal_at)}`)
  } else if (!s.appealable) {
    parts.push('Appeals off')
  } else {
    parts.push('Can appeal')
  }
  return parts.join(' · ')
})

function eventText(event: { type: string; text: string; reason?: string }): string {
  return event.type === 'report' ? `Reported for ${reasonLabel(event.reason).toLowerCase()}` : event.text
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
      Users
    </RouterLink>

    <div v-if="user.isError.value" class="rounded-[32px] bg-tile p-8">
      <p class="text-body-lg font-semibold">This account could not be loaded.</p>
      <p class="mt-1 text-body text-mute">{{ getErrorMessage(user.error.value) }}</p>
      <button type="button" :class="textButton" @click="user.refetch()">Try again</button>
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
            @{{ data.username }} · {{ memberLabel }} · joined {{ timeAgo(data.created_at) }}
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
            View profile
          </a>
          <button v-if="data.can.message" type="button" :class="secondaryButton" @click="openMessage">Message</button>
          <button
            v-if="data.can.limit"
            type="button"
            :class="secondaryButton"
            :disabled="act.isPending.value"
            @click="run(data.member_role === 'limited' ? 'unlimit' : 'limit')"
          >
            {{ data.member_role === 'limited' ? 'Remove limit' : 'Limit' }}
          </button>
          <button
            v-if="data.can.suspend && data.status !== 'deleting'"
            type="button"
            :class="primaryButton"
            :disabled="act.isPending.value"
            @click="run(data.status === 'suspended' ? 'unsuspend' : 'suspend')"
          >
            {{ data.status === 'suspended' ? 'Lift suspension' : 'Suspend' }}
          </button>
          <DropdownMenu v-if="moreActions.length || data.can.edit" label="More actions" :width="300">
            <template #trigger="{ toggle, expanded }">
              <button
                type="button"
                aria-label="More actions"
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
              {{ data.flags.sensitive_profile ? 'Edit sensitive profile' : 'Mark profile sensitive' }}
            </DropdownItem>
            <DropdownItem v-if="data.can.edit" :divided="data.can.act" @select="editing = true">
              Edit name, email and bio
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
              <span class="text-small font-semibold text-mute">Reason they see</span>
              <p class="m-0 text-body break-words whitespace-pre-line">
                {{ suspension.reason || 'No reason shared with them.' }}
              </p>
            </div>
            <div class="flex flex-col gap-1 rounded-[18px] bg-surface px-4 py-3">
              <span class="text-small font-semibold text-mute">Staff note</span>
              <p class="m-0 text-body break-words whitespace-pre-line">{{ suspension.note || 'No note.' }}</p>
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
              Appeal from @{{ data.username }}, {{ timeAgo(suspension.appeal.created_at) }}
            </figcaption>
          </figure>
        </div>
        <div class="flex flex-wrap gap-2">
          <RouterLink
            v-if="suspension.appeal?.status === 'open' && can('appeals')"
            :to="{ name: 'adminAppeals', query: { id: `a${suspension.appeal.id}` } }"
            :class="secondaryButton"
          >
            Open appeal
          </RouterLink>
          <button
            v-if="data.can.suspend && data.status === 'suspended'"
            type="button"
            :class="secondaryButton"
            @click="run('update_suspension')"
          >
            Edit
          </button>
        </div>
      </section>

      <div class="grid grid-flow-dense grid-cols-1 gap-3.5 md:grid-cols-2 xl:grid-cols-4">
        <section
          aria-label="Activity"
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
          <h2 id="user-signup" class="mb-2 text-title">Signup</h2>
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
              {{ pluralize(data.similar.week, 'other account', 'other accounts') }} signed up from AS{{
                data.similar.asn
              }}
              this week
            </span>
            <span class="text-body text-mute">
              {{
                data.similar.held
                  ? `${formatCount(data.similar.held)} of them had posts held by autospam.`
                  : 'None of them had posts held by autospam.'
              }}
            </span>
            <div class="-mb-2 -ml-0.5 flex flex-wrap gap-x-4">
              <RouterLink :to="{ name: 'adminNetwork', params: { asn: String(data.similar.asn) } }" :class="textButton">
                Open network
              </RouterLink>
              <RouterLink
                :to="{ name: 'adminUsers', query: { network: String(data.similar.asn) } }"
                :class="textButton"
              >
                See accounts
              </RouterLink>
              <RouterLink
                v-if="can('signups')"
                :to="{ name: 'adminSignups', query: { add: 'asn', pattern: String(data.similar.asn) } }"
                :class="textButton"
              >
                Add a signup rule
              </RouterLink>
            </div>
          </div>
        </section>

        <section
          aria-labelledby="user-posts"
          class="flex flex-col gap-3.5 rounded-[32px] bg-tile p-6 md:col-span-2 xl:row-span-2"
        >
          <div class="flex items-baseline gap-3">
            <h2 id="user-posts" class="flex-1 text-title">Posts</h2>
            <span class="text-small text-mute">
              {{ pluralize(data.stats.posts, 'post', 'posts')
              }}{{ heldCount ? ` · ${formatCount(heldCount)} held` : '' }}
            </span>
            <RouterLink :to="{ name: 'adminUserContent', params: { id } }" :class="textButton">See all</RouterLink>
          </div>
          <div v-if="data.posts_preview.length" class="grid grid-cols-3 gap-1.5">
            <a
              v-for="post in data.posts_preview"
              :key="post.id"
              :href="post.url ?? undefined"
              target="_blank"
              rel="noopener"
              :aria-label="`${post.text || 'Post'}${post.held ? ', held by autospam' : ''}`"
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
                Held
              </span>
            </a>
          </div>
          <p v-else class="text-body text-mute">No posts yet.</p>
        </section>

        <section aria-labelledby="user-reports" class="flex flex-col gap-1.5 rounded-[32px] bg-tile p-6 md:col-span-2">
          <div class="mb-2 flex items-baseline justify-between gap-3">
            <h2 id="user-reports" class="text-title">Reports</h2>
            <RouterLink
              v-if="can('reports') && data.reports_list.length"
              :to="{ name: 'adminReports' }"
              :class="textButton"
            >
              Open in reports
            </RouterLink>
          </div>
          <div
            v-for="report in data.reports_list"
            :key="report.id"
            class="grid grid-cols-[1fr_auto] gap-x-3 gap-y-0.5 border-t border-line py-3 text-body"
          >
            <span class="font-semibold">{{ reasonLabel(report.reason) }}{{ report.open ? '' : ' · Closed' }}</span>
            <span class="text-mute">{{ timeAgo(report.created_at) }}</span>
            <span class="col-span-2 text-ink-soft">
              {{ report.reporter ? `@${report.reporter}` : 'Someone' }} on
              {{ report.object === 'account' ? 'the account' : `a ${report.object}` }}
            </span>
          </div>
          <p v-if="!data.reports_list.length" class="border-t border-line pt-3 text-body text-mute">
            Nobody has reported this account.
          </p>
        </section>

        <section aria-labelledby="user-account" class="flex flex-col gap-3 rounded-[32px] bg-tile p-6">
          <h2 id="user-account" class="text-title">Account</h2>
          <div class="flex justify-between gap-3 text-body">
            <span class="text-mute">Role</span>
            <span class="text-right font-semibold">
              {{
                data.is_admin || data.staff_roles.length
                  ? 'Staff, never limited'
                  : data.roles.member === 'limited'
                    ? 'Limited'
                    : data.roles.member === 'parental'
                      ? 'Parental controls'
                      : data.roles.new_until
                        ? `New member until ${formatDate(data.roles.new_until)}`
                        : 'Member'
              }}
            </span>
          </div>
          <div class="flex justify-between gap-3 text-body">
            <span class="text-mute">Email</span>
            <span class="font-semibold">{{ data.email_verified ? 'Verified' : 'Not verified' }}</span>
          </div>
          <div class="flex justify-between gap-3 text-body">
            <span class="text-mute">Two-factor</span>
            <span class="font-semibold">{{ data.two_factor ? 'On' : 'Off' }}</span>
          </div>
          <div class="flex justify-between gap-3 text-body">
            <span class="text-mute">Last active</span>
            <span class="font-semibold">{{ data.last_active_at ? timeAgo(data.last_active_at) : 'Never' }}</span>
          </div>
          <template v-if="data.roles.available && data.can.roles">
            <div class="mt-1 flex flex-col rounded-[20px] bg-surface px-4 pt-2 pb-1">
              <span class="text-micro font-bold tracking-[0.06em] text-mute uppercase">Staff</span>
              <SwitchRow
                label="Admin"
                hint="Everything, including settings and roles"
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
            <span class="text-mute">Staff roles</span>
            <span class="text-right font-semibold">{{ data.roles.staff.map((r) => r.name).join(', ') }}</span>
          </div>
        </section>

        <section aria-labelledby="user-history" class="flex flex-col gap-1 rounded-[32px] bg-tile p-6">
          <h2 id="user-history" class="mb-2 text-title">History</h2>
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
                  {{ timeAgo(event.at) }}{{ event.actor ? ` · by @${event.actor}` : '' }}
                </span>
              </span>
            </li>
          </ol>
        </section>

        <section aria-labelledby="user-notes" class="flex flex-col gap-3 rounded-[32px] bg-tile p-6 md:col-span-2">
          <h2 id="user-notes" class="text-title">Staff notes</h2>
          <div
            v-for="note in data.notes"
            :key="note.id"
            class="flex flex-col gap-1 rounded-[18px] bg-surface px-4 py-3"
          >
            <p class="m-0 text-body break-words whitespace-pre-line">{{ note.message }}</p>
            <span class="flex items-center gap-3 text-small text-mute">
              {{ note.author ? `@${note.author}` : 'Staff' }} · {{ timeAgo(note.created_at) }}
              <button
                v-if="note.mine || session?.is_admin"
                type="button"
                class="font-semibold text-accent disabled:opacity-40"
                :disabled="notes.remove.isPending.value"
                @click="removeNote(note.id)"
              >
                Remove
              </button>
            </span>
          </div>
          <form v-if="can('users.act')" class="flex flex-col gap-2.5" @submit.prevent="saveNote">
            <label for="user-note" class="sr-only">Add a note only staff can see</label>
            <textarea
              id="user-note"
              v-model="noteText"
              rows="3"
              maxlength="500"
              placeholder="Add a note only staff can see"
              :class="textareaClass"
              class="resize-y bg-surface"
            />
            <div class="flex items-center gap-3">
              <button
                type="submit"
                class="inline-flex h-11 items-center rounded-full bg-primary px-5 font-semibold text-on-primary disabled:opacity-40"
                :disabled="!noteText.trim() || notes.add.isPending.value"
              >
                {{ notes.add.isPending.value ? 'Saving' : 'Save note' }}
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
            <h2 id="user-delete" class="text-title">Delete account</h2>
            <p class="m-0 text-body text-ink-soft">
              Removes the account, its {{ pluralize(data.stats.posts, 'post', 'posts') }} and all media. Other servers
              are told to delete their copies. This cannot be undone.
            </p>
          </div>
          <div class="flex flex-wrap gap-2">
            <button v-if="data.can.block_delete" type="button" :class="secondaryButton" @click="run('block_delete')">
              Delete and block signups
            </button>
            <button type="button" :class="secondaryButton" @click="run('delete')">Delete account and posts</button>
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
      pending-label="Working"
      :tone="confirmCopy.danger ? 'danger' : 'default'"
      :pending="act.isPending.value"
      :error="confirmError"
      :acknowledge="confirmCopy.danger ? 'I understand this cannot be undone' : ''"
      @confirm="confirmRun"
      @close="confirming = null"
    >
      <template v-if="confirming === 'suspend' || confirming === 'update_suspension'">
        <FormField label="Reason they will see" for="suspend-reason">
          <textarea id="suspend-reason" v-model="reason" rows="3" maxlength="1000" :class="textareaClass" />
        </FormField>
        <p class="-mt-2 text-small text-mute">Shown on their suspension page and in the email.</p>
        <FormField label="Note for staff" for="suspend-note">
          <textarea
            id="suspend-note"
            v-model="suspendNote"
            rows="2"
            maxlength="1000"
            placeholder="Only staff see this"
            :class="textareaClass"
          />
        </FormField>
        <div class="flex flex-col gap-2">
          <span class="text-small font-semibold text-mute">How long</span>
          <div role="radiogroup" aria-label="How long" class="flex flex-wrap gap-2">
            <button
              v-for="option in SUSPEND_LENGTHS"
              :key="option.key"
              type="button"
              role="radio"
              :aria-checked="suspendLength === option.key"
              class="h-9 rounded-full px-4 text-small font-semibold"
              :class="suspendLength === option.key ? 'bg-primary text-on-primary' : 'bg-tile hover:bg-screen'"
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
            aria-label="Suspended until"
            :class="[inputClass, 'appearance-none']"
          />
        </div>
        <SwitchRow
          v-model="suspendAppealable"
          label="Let them appeal"
          hint="They can sign in to read the reason and send an appeal"
        />
      </template>
      <FormField v-else-if="confirming === 'feed_hide'" label="Note (only staff see this)" for="feed-note">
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

    <ModalShell v-if="messageOpen && data" :label="`Email @${data.username}`" @close="messageOpen = false">
      <form
        class="flex max-h-full w-full flex-col overflow-hidden rounded-tile bg-surface"
        @submit.prevent="sendMessage"
      >
        <header class="flex h-16 shrink-0 items-center justify-between gap-3 border-b border-line pr-3 pl-7">
          <h2 class="truncate font-display text-title-sm">Email @{{ data.username }}</h2>
          <IconButton icon="close" label="Close" @click="messageOpen = false" />
        </header>
        <div class="flex flex-col gap-3 px-7 py-5">
          <p class="m-0 text-body text-ink-soft">This goes to the email address on the account, from the server.</p>
          <FormField label="Message" for="user-message">
            <textarea id="user-message" v-model="messageText" rows="6" maxlength="500" :class="textareaClass" />
          </FormField>
          <span class="text-small text-mute">
            {{ pluralize(500 - messageText.length, 'character left', 'characters left') }}
          </span>
        </div>
        <footer class="flex shrink-0 flex-wrap items-center justify-end gap-3 border-t border-line px-7 py-3.5">
          <span v-if="messageError" class="mr-auto text-caption text-like" role="alert">{{ messageError }}</span>
          <button type="button" :class="secondaryButton" @click="messageOpen = false">Cancel</button>
          <button
            type="submit"
            :class="primaryButton"
            :disabled="messageText.trim().length < 5 || message.isPending.value"
          >
            {{ message.isPending.value ? 'Sending' : 'Send email' }}
          </button>
        </footer>
      </form>
    </ModalShell>
  </div>
</template>
