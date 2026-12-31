<script setup lang="ts">
import { computed, ref } from 'vue'
import { useRouter } from 'vue-router'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import GroupAvatar from '@/components/groups/GroupAvatar.vue'
import { useGroupInviteAction, useGroupInvites } from '@/composables/useGroupAdmin'
import { useInfiniteScroll } from '@/composables/useInfiniteScroll'
import { getErrorMessage } from '@/lib/http'
import type { GroupInvite } from '@/types/groups'
import { pluralize, timeAgo } from '@/utils/format'
import { groupRoute, membershipLabel } from '@/utils/groups'

const props = withDefaults(
  defineProps<{
    embedded?: boolean
  }>(),
  {
    embedded: false,
  },
)

const router = useRouter()
const invites = useGroupInvites()
const action = useGroupInviteAction()
const sentinel = ref<HTMLElement | null>(null)
const acting = ref<string | null>(null)
const failure = ref('')

const list = computed(() => invites.data.value?.pages.flatMap((page) => page.data) ?? [])

function respond(invite: GroupInvite, accept: boolean) {
  acting.value = invite.id
  failure.value = ''
  action.mutate(
    { invite, accept },
    {
      onSuccess: (result) => {
        if (result?.self?.is_member) {
          router.push(groupRoute(result.id))
        }
      },
      onError: (error) => {
        failure.value = getErrorMessage(error, 'That invite could not be updated.')
      },
      onSettled: () => {
        acting.value = null
      },
    },
  )
}

useInfiniteScroll(sentinel, () => {
  if (invites.hasNextPage.value && !invites.isFetchingNextPage.value) {
    invites.fetchNextPage()
  }
})

const small = 'inline-flex h-9 shrink-0 items-center rounded-full px-4 text-[14px] font-semibold disabled:opacity-40'
</script>

<template>
  <div v-if="!props.embedded || list.length || failure" class="flex flex-col gap-3">
    <h2 v-if="props.embedded" class="text-small font-semibold text-mute">Invites</h2>
    <p v-if="failure" class="text-caption text-like" role="alert">{{ failure }}</p>

    <div v-if="invites.isPending.value && !props.embedded" class="flex flex-col gap-3" aria-busy="true">
      <div v-for="index in 3" :key="index" class="h-[88px] rounded-tile bg-tile" />
    </div>

    <p v-else-if="invites.isError.value" class="py-10 text-center text-mute">Invites did not load.</p>

    <div
      v-else-if="list.length === 0 && !props.embedded"
      class="flex flex-col items-center gap-2 rounded-tile bg-tile px-6 py-12 text-center"
    >
      <AppIcon name="mail-outline" :size="32" class="text-mute" />
      <p class="font-semibold">No invites right now</p>
      <p class="max-w-[320px] text-small text-pretty text-mute">
        When someone you know invites you to a group, it shows up here.
      </p>
    </div>

    <ul v-else class="flex flex-col gap-3">
      <li
        v-for="invite in list"
        :key="invite.id"
        class="flex flex-wrap items-center gap-x-4 gap-y-3 rounded-tile bg-tile py-4 pr-4 pl-4"
      >
        <RouterLink :to="groupRoute(invite.group.id)" class="flex min-w-[220px] flex-1 items-center gap-3.5">
          <GroupAvatar :src="invite.group.avatar" :name="invite.group.name" :size="56" />
          <span class="flex min-w-0 flex-col leading-[1.3]">
            <span class="truncate font-semibold">{{ invite.group.name }}</span>
            <span class="truncate text-small text-mute">
              {{ membershipLabel(invite.group.membership) }} ·
              {{ pluralize(invite.group.member_count, 'member', 'members') }}
            </span>
            <span class="mt-1 flex items-center gap-1.5 text-small text-ink-soft">
              <Avatar :src="invite.account.avatar" :name="invite.account.username" :size="18" />
              <span class="truncate">
                <strong class="font-semibold">{{ invite.account.acct }}</strong>
                invited you
                {{ timeAgo(invite.created_at, 'short') }}
              </span>
            </span>
          </span>
        </RouterLink>
        <div class="flex gap-2">
          <button
            type="button"
            :class="[small, 'text-ink-soft hover:bg-screen']"
            :disabled="acting === invite.id"
            @click="respond(invite, false)"
          >
            Decline
          </button>
          <button
            type="button"
            :class="[small, 'bg-primary text-on-primary']"
            :disabled="acting === invite.id"
            @click="respond(invite, true)"
          >
            {{ invite.group.membership === 'private' ? 'Accept' : 'Join' }}
          </button>
        </div>
      </li>
    </ul>

    <div ref="sentinel" class="h-px" />
  </div>
</template>
