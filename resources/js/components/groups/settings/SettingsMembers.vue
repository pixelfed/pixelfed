<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import type { MemberFilter } from '@/api/groups'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import DropdownItem from '@/components/DropdownItem.vue'
import DropdownMenu from '@/components/DropdownMenu.vue'
import GroupLimitsModal from '@/components/groups/settings/GroupLimitsModal.vue'
import IconButton from '@/components/IconButton.vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import {
  useBlockAccount,
  useGroupLimits,
  useMemberRole,
  useMemberSearch,
  useRemoveMember,
} from '@/composables/useGroupAdmin'
import { useGroupRequestAction, useGroupRequests } from '@/composables/useGroups'
import { useInfiniteScroll } from '@/composables/useInfiniteScroll'
import { useSession } from '@/composables/useSession'
import { appConfig } from '@/lib/config'
import { getErrorMessage } from '@/lib/http'
import type { Group, GroupMember, GroupRole } from '@/types/groups'
import { formatCount, formatDate, timeAgo } from '@/utils/format'
import { roleLabel } from '@/utils/groups'
const { t } = useI18n()

const props = defineProps<{
  group: Group
}>()

const { user } = useSession()

const term = ref('')
const query = ref('')
const filter = ref<MemberFilter>('all')
let timer: ReturnType<typeof setTimeout> | undefined

watch(term, (value) => {
  clearTimeout(timer)
  timer = setTimeout(() => {
    query.value = value.trim().replace(/^@/, '')
  }, 250)
})

onBeforeUnmount(() => clearTimeout(timer))

const members = useMemberSearch(() => props.group.id, filter, query)
const requests = useGroupRequests(() => props.group.id)
const requestAction = useGroupRequestAction(() => props.group.id)
const limits = useGroupLimits(() => props.group.id)
const setRole = useMemberRole(() => props.group.id)
const remove = useRemoveMember(() => props.group.id)
const block = useBlockAccount(() => props.group.id)

const sentinel = ref<HTMLElement | null>(null)
const acting = ref<string | null>(null)
const failure = ref('')
const confirming = ref<{ member: GroupMember; kind: 'remove' | 'block' } | null>(null)
const removeContent = ref(false)
const restricting = ref<GroupMember | null>(null)

const isFounder = computed(() => props.group.self?.role === 'founder')
const memberList = computed(() => members.data.value?.pages.flatMap((page) => page.data) ?? [])
const requestList = computed(() => requests.data.value?.pages.flatMap((page) => page.data) ?? [])
const restrictingLimits = computed(
  () => limits.data.value?.find((entry) => entry.account.id === restricting.value?.account.id)?.limits ?? null,
)

const filters = computed<{ key: MemberFilter; label: string }[]>(() => [
  { key: 'all', label: t('webui.common.all') },
  { key: 'admin', label: t('webui.groups.settings_members.filter_admins') },
  { key: 'moderator', label: t('webui.groups.settings_members.filter_moderators') },
])

function editable(member: GroupMember): boolean {
  if (member.account.id === user.value?.id || member.role === 'founder') {
    return false
  }
  return isFounder.value || member.role !== 'admin'
}

function isRemote(member: GroupMember): boolean {
  return member.account.acct.includes('@')
}

function roleChoices(member: GroupMember): { role: Exclude<GroupRole, 'founder'>; label: string }[] {
  const choices: { role: Exclude<GroupRole, 'founder'>; label: string }[] = [
    { role: 'moderator', label: t('webui.groups.settings_members.role_moderator') },
    { role: 'member', label: t('webui.common.member') },
  ]
  return isFounder.value && !isRemote(member)
    ? [{ role: 'admin', label: t('webui.common.admin') }, ...choices]
    : choices
}

function ask(member: GroupMember, kind: 'remove' | 'block') {
  removeContent.value = false
  confirming.value = { member, kind }
}

function meta(member: GroupMember): string {
  if (member.role === 'founder') {
    return `${member.account.acct} · ${t('webui.groups.settings_members.created_group')}`
  }
  return member.date
    ? `${member.account.acct} · ${t('webui.groups.settings_members.joined_on', { date: formatDate(member.date) })}`
    : member.account.acct
}

function changeRole(member: GroupMember, role: Exclude<GroupRole, 'founder'>) {
  failure.value = ''
  setRole.mutate(
    { member, role },
    {
      onError: (error) => {
        failure.value = getErrorMessage(error, t('webui.groups.settings_members.role_failed'))
      },
    },
  )
}

function respond(member: GroupMember, verdict: 'approve' | 'reject') {
  acting.value = member.account.id
  failure.value = ''
  requestAction.mutate(
    { member, action: verdict },
    {
      onSuccess: () => {
        if (verdict === 'approve') {
          members.refetch()
        }
      },
      onError: (error) => {
        failure.value = getErrorMessage(error, t('webui.groups.settings_members.request_failed'))
      },
      onSettled: () => {
        acting.value = null
      },
    },
  )
}

function confirmAction() {
  const target = confirming.value
  if (!target) {
    return
  }
  const done = { onSuccess: () => (confirming.value = null) }
  if (target.kind === 'remove') {
    remove.mutate(target.member, done)
  } else {
    block.mutate({ profile_id: target.member.account.id, remove_content: removeContent.value }, done)
  }
}

const confirmError = computed(() => {
  const mutation = confirming.value?.kind === 'block' ? block : remove
  return mutation.isError.value ? getErrorMessage(mutation.error.value) : ''
})

useInfiniteScroll(sentinel, () => {
  if (members.hasNextPage.value && !members.isFetchingNextPage.value) {
    members.fetchNextPage()
  }
})

const pillButton =
  'inline-flex h-10 shrink-0 items-center rounded-full px-4 text-[14px] font-semibold disabled:opacity-40'
</script>

<template>
  <div class="flex flex-col gap-5">
    <p v-if="failure" class="text-small text-like" role="alert">{{ failure }}</p>

    <section
      v-if="requestList.length"
      class="flex flex-col rounded-tile bg-tile px-5 py-1.5"
      aria-labelledby="settings-requests"
    >
      <div class="flex min-h-12 items-center justify-between gap-3">
        <h2 id="settings-requests" class="font-semibold">{{ t('webui.groups.settings_members.requests_title') }}</h2>
        <span class="text-small text-mute">
          {{
            t(
              'webui.groups.settings_members.request_count',
              { count: formatCount(requestList.length) },
              requestList.length,
            )
          }}
        </span>
      </div>
      <div
        v-for="member in requestList"
        :key="member.account.id"
        class="flex min-h-16 flex-wrap items-center gap-3 border-t border-line py-2.5"
      >
        <RouterLink
          :to="{ name: 'profile', params: { username: member.account.acct } }"
          class="flex min-w-[200px] flex-1 items-center gap-3"
        >
          <Avatar :src="member.account.avatar" :name="member.account.username" :size="40" />
          <span class="flex min-w-0 flex-col leading-[1.3]">
            <span class="truncate font-semibold">{{ member.account.username }}</span>
            <span class="truncate text-small text-mute">
              {{ member.account.acct }}
              <template v-if="member.date">
                · {{ t('webui.groups.settings_members.asked_ago', { time: timeAgo(member.date) }) }}
              </template>
            </span>
          </span>
        </RouterLink>
        <div class="flex gap-2">
          <button
            type="button"
            :class="[pillButton, 'bg-ink text-bg']"
            :disabled="acting === member.account.id"
            @click="respond(member, 'approve')"
          >
            {{ t('webui.common.approve') }}
          </button>
          <button
            type="button"
            :class="[pillButton, 'bg-surface text-ink dark:bg-screen']"
            :disabled="acting === member.account.id"
            @click="respond(member, 'reject')"
          >
            {{ t('webui.groups.settings_members.decline') }}
          </button>
        </div>
      </div>
      <button
        v-if="requests.hasNextPage.value"
        type="button"
        class="min-h-12 border-t border-line text-small font-semibold text-accent"
        @click="requests.fetchNextPage()"
      >
        {{ t('webui.groups.settings_members.more_requests') }}
      </button>
    </section>

    <div class="flex flex-wrap items-center gap-2.5">
      <label
        class="flex h-11 min-w-[200px] flex-1 items-center gap-2 rounded-full bg-tile px-4 text-mute focus-within:text-ink"
      >
        <AppIcon name="search-outline" :size="18" />
        <span class="sr-only">{{ t('webui.groups.settings_members.search_label') }}</span>
        <input
          v-model="term"
          type="search"
          autocomplete="off"
          :placeholder="t('webui.groups.settings_members.search_label')"
          class="min-w-0 flex-1 bg-transparent text-[15px] text-ink outline-none placeholder:text-mute"
        />
      </label>
      <div
        role="radiogroup"
        :aria-label="t('webui.groups.settings_members.filter_label')"
        class="flex gap-1 rounded-full bg-tile p-1"
      >
        <button
          v-for="item in filters"
          :key="item.key"
          type="button"
          role="radio"
          :aria-checked="filter === item.key"
          class="h-9 rounded-full px-3.5 text-small font-semibold"
          :class="
            filter === item.key ? 'bg-surface text-ink shadow-[0_1px_3px_rgb(0_0_0/0.08)] dark:bg-screen' : 'text-mute'
          "
          @click="filter = item.key"
        >
          {{ item.label }}
        </button>
      </div>
    </div>

    <div v-if="members.isPending.value" class="flex flex-col gap-4" aria-busy="true">
      <div v-for="index in 5" :key="index" class="flex items-center gap-3">
        <span class="size-10 rounded-full bg-tile" />
        <span class="h-3.5 w-40 rounded-full bg-tile" />
      </div>
    </div>

    <p v-else-if="members.isError.value" class="py-6 text-mute">{{ t('webui.groups.settings_members.load_failed') }}</p>

    <p v-else-if="memberList.length === 0" class="py-6 text-center text-mute">
      {{ query ? t('webui.groups.settings_members.no_match') : t('webui.groups.settings_members.empty') }}
    </p>

    <ul v-else class="flex flex-col">
      <li
        v-for="member in memberList"
        :key="member.account.id"
        class="flex min-h-16 items-center gap-3 border-b border-line py-2"
      >
        <RouterLink
          :to="{ name: 'profile', params: { username: member.account.acct } }"
          class="flex min-w-0 flex-1 items-center gap-3"
        >
          <Avatar :src="member.account.avatar" :name="member.account.username" :size="40" />
          <span class="flex min-w-0 flex-col leading-[1.3]">
            <span class="truncate font-semibold">{{ member.account.username }}</span>
            <span class="flex min-w-0 items-center gap-1 text-small text-mute">
              <AppIcon v-if="isRemote(member)" name="globe-outline" :size="12" class="shrink-0" />
              <span class="truncate">{{ meta(member) }}</span>
            </span>
          </span>
        </RouterLink>

        <DropdownMenu
          v-if="editable(member)"
          :label="t('webui.groups.settings_members.change_role')"
          :title="member.account.acct"
        >
          <template #trigger="{ toggle, expanded }">
            <button
              type="button"
              class="inline-flex h-9 shrink-0 items-center gap-1.5 rounded-full border border-edge pr-3 pl-3.5 text-small font-semibold"
              aria-haspopup="menu"
              :aria-expanded="expanded"
              :disabled="setRole.isPending.value"
              @click="toggle"
            >
              {{ roleLabel(member.role) }}
              <AppIcon name="chevron-down" :size="14" />
            </button>
          </template>
          <DropdownItem
            v-for="choice in roleChoices(member)"
            :key="choice.role"
            :icon="member.role === choice.role ? 'checkmark' : undefined"
            @select="changeRole(member, choice.role)"
          >
            {{ choice.label }}
          </DropdownItem>
          <p v-if="isRemote(member)" class="max-w-[260px] px-3 pt-1.5 pb-2 text-caption text-pretty text-mute">
            {{ t('webui.groups.settings_members.remote_role_hint', { domain: appConfig.domain }) }}
          </p>
        </DropdownMenu>
        <span
          v-else
          class="inline-flex h-9 shrink-0 items-center rounded-full bg-tile px-3.5 text-small font-semibold text-ink-soft"
        >
          {{ roleLabel(member.role) }}
        </span>

        <DropdownMenu
          v-if="editable(member)"
          :label="t('webui.groups.settings_members.member_options')"
          :title="member.account.acct"
        >
          <template #trigger="{ toggle, expanded }">
            <IconButton
              icon="ellipsis-horizontal"
              :label="t('webui.groups.settings_members.member_options')"
              :size="20"
              aria-haspopup="menu"
              :aria-expanded="expanded"
              @click="toggle"
            />
          </template>
          <DropdownItem icon="hand-left-outline" @select="restricting = member">
            {{ t('webui.groups.settings_members.interaction_limits') }}
          </DropdownItem>
          <DropdownItem icon="person-remove-outline" divided @select="ask(member, 'remove')">
            {{ t('webui.groups.settings_members.remove_from_group') }}
          </DropdownItem>
          <DropdownItem icon="ban-outline" tone="danger" @select="ask(member, 'block')">
            {{ t('webui.groups.settings_members.block_from_group') }}
          </DropdownItem>
        </DropdownMenu>
        <span v-else class="size-touch shrink-0" aria-hidden="true" />
      </li>
    </ul>

    <p v-if="members.isFetchingNextPage.value" class="py-4 text-center text-small text-mute">
      {{ t('webui.common.loading_more') }}
    </p>
    <div ref="sentinel" class="h-px" />

    <GroupLimitsModal
      v-if="restricting"
      :group-id="group.id"
      :account="restricting.account"
      :limits="restrictingLimits"
      @close="restricting = null"
    />

    <ConfirmModal
      v-if="confirming"
      :title="
        confirming.kind === 'remove'
          ? t('webui.groups.settings_members.remove_title')
          : t('webui.groups.settings_members.block_from_group')
      "
      :body="
        confirming.kind === 'remove'
          ? t('webui.groups.settings_members.remove_body', {
              account: confirming.member.account.acct,
              group: group.name,
            })
          : t('webui.groups.settings_members.block_body', {
              account: confirming.member.account.acct,
              group: group.name,
            })
      "
      :confirm-label="confirming.kind === 'remove' ? t('webui.common.remove') : t('webui.common.block')"
      :pending-label="confirming.kind === 'remove' ? t('webui.common.removing') : t('webui.common.blocking')"
      tone="danger"
      :pending="remove.isPending.value || block.isPending.value"
      :error="confirmError"
      @confirm="confirmAction"
      @close="confirming = null"
    >
      <label
        v-if="confirming.kind === 'block'"
        class="flex cursor-pointer items-start gap-3 rounded-2xl bg-tile px-4 py-3"
        data-group-block-remove
      >
        <input v-model="removeContent" type="checkbox" class="mt-0.5 size-5 shrink-0 accent-[var(--color-ink)]" />
        <span class="flex flex-col gap-0.5">
          <span class="text-[15px] font-semibold">{{ t('webui.groups.settings_members.remove_content') }}</span>
          <span class="text-small text-mute">{{ t('webui.groups.settings_members.remove_content_hint') }}</span>
        </span>
      </label>
    </ConfirmModal>
  </div>
</template>
