<script setup lang="ts">
import { computed, ref } from 'vue'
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
import { pluralize, timeAgo } from '@/utils/format'
import { roleLabel } from '@/utils/groups'

const props = defineProps<{
  group: Group
}>()

const route = useRoute()
const { user } = useSession()

const canManage = computed(() => props.group.self?.role === 'founder' || props.group.self?.role === 'admin')
const listVisible = computed(
  () => !!user.value && (!props.group.members_hidden || !!props.group.self?.can_moderate || !!user.value.is_admin),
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
  return member.date ? `Joined ${timeAgo(member.date)}` : member.account.acct
}

function respond(member: GroupMember, verdict: 'approve' | 'reject') {
  acting.value = member.account.id
  failure.value = ''
  action.mutate(
    { member, action: verdict },
    {
      onError: (error) => {
        failure.value = getErrorMessage(error, 'That request could not be updated.')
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
      {{ pluralize(group.member_count, 'member', 'members') }}
    </h2>
    <p class="max-w-[380px] text-[15px] text-pretty text-ink-soft">
      {{ group.members_hidden ? 'The admins keep the member list private.' : 'Log in to see who is in this group.' }}
    </p>
    <div v-if="!user && !group.members_hidden" class="pt-2">
      <a :href="loginUrl(route.fullPath)" :class="primaryButton">Log in</a>
    </div>
  </section>

  <div v-else class="flex flex-col gap-8">
    <p v-if="group.members_hidden" class="flex items-center gap-2 text-small text-mute">
      <AppIcon name="eye-off-outline" :size="16" />
      Only admins and moderators can see this list.
    </p>

    <section v-if="canManage && requestList.length" class="flex flex-col gap-3" aria-labelledby="group-requests">
      <div class="flex items-baseline justify-between gap-3">
        <h2 id="group-requests" :class="heading">Requests to join</h2>
        <span class="text-small text-mute">{{ pluralize(requestList.length, 'request', 'requests') }}</span>
      </div>
      <p v-if="failure" class="text-caption text-like" role="alert">{{ failure }}</p>
      <ul class="flex flex-col gap-1 rounded-tile bg-tile px-4 py-2">
        <li v-for="member in requestList" :key="member.account.id">
          <AccountRow
            :name="member.account.acct"
            :avatar="member.account.avatar"
            :sub="member.date ? `Asked ${timeAgo(member.date)}` : ''"
            :to="profile(member)"
            :size="44"
          >
            <button
              type="button"
              :class="[small, 'text-ink-soft hover:bg-screen']"
              :disabled="acting === member.account.id"
              @click="respond(member, 'reject')"
            >
              Decline
            </button>
            <button
              type="button"
              :class="[small, 'bg-primary text-on-primary']"
              :disabled="acting === member.account.id"
              @click="respond(member, 'approve')"
            >
              Approve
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
        Show more requests
      </button>
    </section>

    <section v-if="staffList.length" class="flex flex-col gap-3" aria-labelledby="group-staff">
      <h2 id="group-staff" :class="heading">Admins and moderators</h2>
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
        <h2 id="group-members" :class="heading">Members</h2>
        <span class="text-small text-mute">{{ pluralize(group.member_count, 'member', 'members') }}</span>
      </div>

      <div v-if="members.isPending.value" class="flex flex-col gap-3" aria-busy="true">
        <div v-for="index in 5" :key="index" class="flex items-center gap-3">
          <span class="size-11 rounded-full bg-tile" />
          <span class="h-3.5 w-36 rounded-full bg-tile" />
        </div>
      </div>

      <p v-else-if="members.isError.value" class="py-6 text-mute">Members did not load.</p>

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

      <p v-if="members.isFetchingNextPage.value" class="py-4 text-center text-small text-mute">Loading more</p>
      <div ref="sentinel" class="h-px" />
    </section>
  </div>
</template>
