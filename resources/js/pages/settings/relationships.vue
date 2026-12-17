<script setup lang="ts">
import { useMutation, useQueryClient, type InfiniteData } from '@tanstack/vue-query'
import { computed, ref, watch } from 'vue'
import type { FollowListKind } from '@/api/follows'
import { keys } from '@/api/keys'
import { blockAccount, fetchFollowedTags, muteAccount, removeFollower, unfollowTag } from '@/api/relationships'
import AccountRow from '@/components/AccountRow.vue'
import DropdownItem from '@/components/DropdownItem.vue'
import DropdownMenu from '@/components/DropdownMenu.vue'
import FollowButton from '@/components/FollowButton.vue'
import IconButton from '@/components/IconButton.vue'
import SegmentedTabs from '@/components/SegmentedTabs.vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import SettingsList from '@/components/Settings/SettingsList.vue'
import SettingsPage from '@/components/Settings/SettingsPage.vue'
import { useFollowList } from '@/composables/useFollowList'
import { useLayout } from '@/composables/useLayout'
import { useSession } from '@/composables/useSession'
import { useSettingsList } from '@/composables/useSettings'
import { getErrorMessage } from '@/lib/http'
import type { Paginated } from '@/lib/pagination'
import type { Account } from '@/types/pixelfed'
import { secondaryButton } from '@/utils/form'

type Tab = FollowListKind | 'hashtags'
type Action = 'remove' | 'mute' | 'block'

const TABS: { key: Tab; label: string }[] = [
  { key: 'followers', label: 'Followers' },
  { key: 'following', label: 'Following' },
  { key: 'hashtags', label: 'Hashtags' },
]

const ACTION_COPY: Record<Action, { title: string; body: string; label: string; pending: string }> = {
  remove: {
    title: 'Remove follower',
    body: "They won't be told you removed them. They can follow you again unless your account is private.",
    label: 'Remove',
    pending: 'Removing',
  },
  mute: {
    title: 'Mute account',
    body: "You won't see their posts in your feeds. They won't be told.",
    label: 'Mute',
    pending: 'Muting',
  },
  block: {
    title: 'Block account',
    body: "They won't be able to follow you, see your posts or message you, and they'll stop following you.",
    label: 'Block',
    pending: 'Blocking',
  },
}

const { active } = useLayout()
const { user } = useSession()
const queryClient = useQueryClient()

const tab = ref<Tab>('followers')
const accountKind = ref<FollowListKind>('followers')
const pending = ref<{ action: Action; account: Account } | null>(null)

watch(tab, (value) => {
  if (value !== 'hashtags') {
    accountKind.value = value
  }
})

const accounts = useFollowList(() => user.value?.id ?? '', accountKind)
const tags = useSettingsList(keys.settingsList('relationships', 'tags'), fetchFollowedTags)

const accountItems = computed(() => accounts.data.value?.pages.flatMap((page) => page.data) ?? [])

function dropAccount(kind: FollowListKind, id: string) {
  queryClient.setQueryData<InfiniteData<Paginated<Account>, string | null>>(
    [...keys.account(user.value?.id ?? ''), 'follow-list', kind],
    (data) =>
      data
        ? { ...data, pages: data.pages.map((page) => ({ ...page, data: page.data.filter((item) => item.id !== id) })) }
        : data,
  )
}

const act = useMutation({
  mutationFn: ({ action, account }: { action: Action; account: Account }) =>
    action === 'remove'
      ? removeFollower(account.id)
      : action === 'mute'
        ? muteAccount(account.id)
        : blockAccount(account.id),
  onSuccess: (relationship, { action, account }) => {
    queryClient.setQueryData(keys.relationship(account.id), relationship)
    if (action === 'remove' || action === 'block') {
      dropAccount('followers', account.id)
    }
    if (action === 'block') {
      dropAccount('following', account.id)
    }
    pending.value = null
  },
})

const unfollow = useMutation({
  mutationFn: unfollowTag,
  onSuccess: (_result, name) => {
    tags.removeWhere((tag) => tag.name === name)
    queryClient.invalidateQueries({ queryKey: keys.followedTags() })
  },
})

function ask(action: Action, account: Account) {
  act.reset()
  pending.value = { action, account }
}

function confirmAction() {
  if (pending.value) {
    act.mutate(pending.value)
  }
}
</script>

<template>
  <SettingsPage page="Relationships" title="Relationships">
    <SegmentedTabs
      v-model="tab"
      :options="TABS"
      label="Relationship type"
      :variant="active === 'dock' ? 'pill' : 'underline'"
    />

    <SettingsList
      v-if="tab === 'hashtags'"
      :pending="tags.query.isPending.value"
      :error="tags.query.isError.value"
      :count="tags.items.value.length"
      :has-more="tags.query.hasNextPage.value"
      :loading-more="tags.query.isFetchingNextPage.value"
      :avatars="false"
      empty="You aren't following any hashtags."
      @more="tags.query.fetchNextPage()"
      @retry="tags.query.refetch()"
    >
      <div v-for="tag in tags.items.value" :key="tag.name" class="flex min-h-[60px] items-center gap-3">
        <span
          class="flex size-11 shrink-0 items-center justify-center rounded-full bg-tile text-[18px] font-semibold"
          aria-hidden="true"
        >
          #
        </span>
        <RouterLink
          :to="{ name: 'tag', params: { name: tag.name } }"
          class="min-w-0 flex-1 truncate text-[15px] font-semibold"
        >
          #{{ tag.name }}
        </RouterLink>
        <button
          type="button"
          :class="secondaryButton"
          :disabled="unfollow.isPending.value && unfollow.variables.value === tag.name"
          @click="unfollow.mutate(tag.name)"
        >
          Unfollow
        </button>
      </div>
    </SettingsList>

    <SettingsList
      v-else
      :pending="accounts.isPending.value"
      :error="accounts.isError.value"
      :count="accountItems.length"
      :has-more="accounts.hasNextPage.value"
      :loading-more="accounts.isFetchingNextPage.value"
      :empty="tab === 'followers' ? 'Nobody follows you yet.' : 'You aren\'t following anyone yet.'"
      @more="accounts.fetchNextPage()"
      @retry="accounts.refetch()"
    >
      <AccountRow
        v-for="account in accountItems"
        :key="account.id"
        :name="account.acct"
        :avatar="account.avatar"
        :sub="account.display_name"
        :emojis="account.emojis"
        :to="{ name: 'profile', params: { username: account.acct } }"
        :size="44"
        class="min-h-[68px]"
      >
        <FollowButton :account="account" variant="pill" />
        <DropdownMenu :label="`Options for ${account.acct}`" :title="account.acct">
          <template #trigger="{ toggle, expanded }">
            <IconButton
              icon="ellipsis-horizontal"
              :label="`Options for ${account.acct}`"
              aria-haspopup="menu"
              :aria-expanded="expanded"
              @click="toggle"
            />
          </template>
          <DropdownItem v-if="tab === 'followers'" icon="close" @select="ask('remove', account)">
            Remove follower
          </DropdownItem>
          <DropdownItem icon="eye-off-outline" @select="ask('mute', account)">Mute</DropdownItem>
          <DropdownItem icon="ban-outline" tone="danger" @select="ask('block', account)">Block</DropdownItem>
        </DropdownMenu>
      </AccountRow>
    </SettingsList>
  </SettingsPage>

  <ConfirmModal
    v-if="pending"
    :title="`${ACTION_COPY[pending.action].title}`"
    :body="ACTION_COPY[pending.action].body"
    :confirm-label="ACTION_COPY[pending.action].label"
    :pending-label="ACTION_COPY[pending.action].pending"
    :tone="pending.action === 'block' ? 'danger' : 'default'"
    :pending="act.isPending.value"
    :error="act.isError.value ? getErrorMessage(act.error.value) : ''"
    @confirm="confirmAction"
    @close="pending = null"
  >
    <AccountRow
      :name="pending.account.acct"
      :avatar="pending.account.avatar"
      :sub="pending.account.display_name"
      :emojis="pending.account.emojis"
      :size="44"
    />
  </ConfirmModal>
</template>
