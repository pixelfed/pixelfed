<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'
import AccountRow from '@/components/AccountRow.vue'
import AppIcon from '@/components/AppIcon.vue'
import { useGroupMembers, useGroupRequestAction, useGroupRequests } from '@/composables/useGroups'
import { useInfiniteScroll } from '@/composables/useInfiniteScroll'
import { useSession } from '@/composables/useSession'
import { loginUrl } from '@/lib/auth'
import { getErrorMessage } from '@/lib/http'
import type { Group, GroupMember } from '@/types/groups'
import { primaryButton } from '@/utils/form'
import { formatCount, timeAgo } from '@/utils/format'
import { roleLabel } from '@/utils/groups'

const props = defineProps<{
  group: Group
}>()

const { t } = useI18n()
const route = useRoute()
const { user } = useSession()

const canManage = computed(() => props.group.self?.role === 'founder' || props.group.self?.role === 'admin')
const listVisible = computed(
  () => !!user.value && (!props.group.members_hidden || !!props.group.self?.can_moderate || !!user.value.is_admin),
)

const memberCount = computed(() =>
  t(
    'webui.groups.group_members.member_count',
    { count: formatCount(props.group.member_count) },
    props.group.member_count,
  ),
)

const staff = useGroupMembers(() => props.group.id, 'staff', listVisible)
const members = useGroupMembers(() => props.group.id, 'all', listVisible)
const requests = useGroupRequests(
  () => props.group.id,
  () => canManage.value,
)
const action = useGroupRequestAction(() => props.group.id)

const sentinel = ref<HTMLElement | null>(null)
const acting = ref<string | null>(null)
const failure = ref('')

const staffList = computed(() => staff.data.value?.pages.flatMap((page) => page.data) ?? [])
const memberList = computed(() => members.data.value?.pages.flatMap((page) => page.data) ?? [])
const requestList = computed(() => requests.data.value?.pages.flatMap((page) => page.data) ?? [])

function profile(member: GroupMember) {
  return { name: 'profile', params: { username: member.account.acct } }
}

function joined(member: GroupMember): string {
  return member.date ? t('webui.groups.group_members.joined_ago', { time: timeAgo(member.date) }) : member.account.acct
}

function respond(member: GroupMember, verdict: 'approve' | 'reject') {
  acting.value = member.account.id
  failure.value = ''
  action.mutate(
    { member, action: verdict },
    {
      onError: (error) => {
        failure.value = getErrorMessage(error, t('webui.groups.group_members.request_failed'))
      },
      onSettled: () => {
        acting.value = null
      },
    },
  )
}

useInfiniteScroll(sentinel, () => {
  if (members.hasNextPage.value && !members.isFetchingNextPage.value) {
    members.fetchNextPage()
  }
})

const heading = 'font-display text-title-sm'
const small = 'inline-flex h-9 shrink-0 items-center rounded-full px-4 text-[14px] font-semibold disabled:opacity-40'
</script>

<template>
  <section
    v-if="!listVisible"
    class="flex flex-col items-center gap-3 rounded-tile bg-tile px-6 py-12 text-center"
    aria-labelledby="group-members-count"
  >
    <span class="flex size-14 items-center justify-center rounded-full bg-surface dark:bg-screen">
      <AppIcon name="people-outline" :size="26" />
    </span>
    <h2 id="group-members-count" class="font-display text-title-sm">
      {{ memberCount }}
    </h2>
    <p class="max-w-[380px] text-[15px] text-pretty text-ink-soft">
      {{
        group.members_hidden
          ? t('webui.groups.group_members.members_private')
          : t('webui.groups.group_members.log_in_hint')
      }}
    </p>
    <div v-if="!user && !group.members_hidden" class="pt-2">
      <a :href="loginUrl(route.fullPath)" :class="primaryButton">{{ t('webui.common.log_in') }}</a>
    </div>
  </section>

  <div v-else class="flex flex-col gap-8">
    <p v-if="group.members_hidden" class="flex items-center gap-2 text-small text-mute">
      <AppIcon name="eye-off-outline" :size="16" />
      {{ t('webui.groups.group_members.staff_only') }}
    </p>

    <section v-if="canManage && requestList.length" class="flex flex-col gap-3" aria-labelledby="group-requests">
      <div class="flex items-baseline justify-between gap-3">
        <h2 id="group-requests" :class="heading">{{ t('webui.groups.group_members.requests_title') }}</h2>
        <span class="text-small text-mute">
          {{
            t(
              'webui.groups.group_members.request_count',
              { count: formatCount(requestList.length) },
              requestList.length,
            )
          }}
        </span>
      </div>
      <p v-if="failure" class="text-caption text-like" role="alert">{{ failure }}</p>
      <ul class="flex flex-col gap-1 rounded-tile bg-tile px-4 py-2">
        <li v-for="member in requestList" :key="member.account.id">
          <AccountRow
            :name="member.account.acct"
            :avatar="member.account.avatar"
            :sub="member.date ? t('webui.groups.group_members.asked_ago', { time: timeAgo(member.date) }) : ''"
            :to="profile(member)"
            :size="44"
          >
            <button
              type="button"
              :class="[small, 'text-ink-soft hover:bg-screen']"
              :disabled="acting === member.account.id"
              @click="respond(member, 'reject')"
            >
              {{ t('webui.groups.group_members.decline') }}
            </button>
            <button
              type="button"
              :class="[small, 'bg-ink text-bg']"
              :disabled="acting === member.account.id"
              @click="respond(member, 'approve')"
            >
              {{ t('webui.common.approve') }}
            </button>
          </AccountRow>
        </li>
      </ul>
      <button
        v-if="requests.hasNextPage.value"
        type="button"
        class="self-start text-small font-semibold text-accent"
        @click="requests.fetchNextPage()"
      >
        {{ t('webui.groups.group_members.more_requests') }}
      </button>
    </section>

    <section v-if="staffList.length" class="flex flex-col gap-3" aria-labelledby="group-staff">
      <h2 id="group-staff" :class="heading">{{ t('webui.groups.group_members.staff_title') }}</h2>
      <ul class="flex flex-col">
        <li v-for="member in staffList" :key="member.account.id">
          <AccountRow
            :name="member.account.acct"
            :avatar="member.account.avatar"
            :sub="roleLabel(member.role)"
            :to="profile(member)"
            :size="44"
          />
        </li>
      </ul>
    </section>

    <section class="flex flex-col gap-3" aria-labelledby="group-members">
      <div class="flex items-baseline justify-between gap-3">
        <h2 id="group-members" :class="heading">{{ t('webui.groups.group_members.members') }}</h2>
        <span class="text-small text-mute">{{ memberCount }}</span>
      </div>

      <div v-if="members.isPending.value" class="flex flex-col gap-3" aria-busy="true">
        <div v-for="index in 5" :key="index" class="flex items-center gap-3">
          <span class="size-11 rounded-full bg-tile" />
          <span class="h-3.5 w-36 rounded-full bg-tile" />
        </div>
      </div>

      <p v-else-if="members.isError.value" class="py-6 text-mute">
        {{ t('webui.groups.group_members.load_failed') }}
      </p>

      <ul v-else class="flex flex-col">
        <li v-for="member in memberList" :key="member.account.id">
          <AccountRow
            :name="member.account.acct"
            :avatar="member.account.avatar"
            :sub="joined(member)"
            :to="profile(member)"
            :size="44"
          >
            <span
              v-if="member.role && member.role !== 'member'"
              class="rounded-full bg-tile px-2.5 py-1 text-caption font-semibold text-ink-soft"
            >
              {{ roleLabel(member.role) }}
            </span>
          </AccountRow>
        </li>
      </ul>

      <p v-if="members.isFetchingNextPage.value" class="py-4 text-center text-small text-mute">
        {{ t('webui.common.loading_more') }}
      </p>
      <div ref="sentinel" class="h-px" />
    </section>
  </div>
</template>
