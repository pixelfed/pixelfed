<script setup lang="ts">
import { computed, ref } from 'vue'
import Avatar from '@/components/Avatar.vue'
import type { FollowListKind } from '@/api/follows'
import FollowButton from '@/components/FollowButton.vue'
import FollowListModal from '@/components/FollowListModal.vue'
import IconButton from '@/components/IconButton.vue'
import MoreMenu from '@/components/MoreMenu.vue'
import RichText from '@/components/RichText.vue'
import { usePortfolioLink } from '@/composables/usePortfolio'
import { appConfig } from '@/lib/config'
import type { Account } from '@/types/pixelfed'
import { formatCount } from '@/utils/format'

const props = withDefaults(
  defineProps<{
    account: Account
    variant?: 'rail' | 'dock'
    isSelf?: boolean
    canFollow?: boolean
  }>(),
  {
    variant: 'rail',
    isSelf: false,
    canFollow: true,
  },
)

const guest = appConfig.guest
const menuOpen = ref(false)
const portfolio = usePortfolioLink(() => props.account)
const followList = ref<FollowListKind | null>(null)

const hasBio = computed(() => !!(props.account.note?.trim() || props.account.note_text?.trim()))
const stats = computed<{ label: string; value: number; list: FollowListKind | null }[]>(() => [
  { label: props.account.statuses_count === 1 ? 'post' : 'posts', value: props.account.statuses_count, list: null },
  {
    label: props.account.followers_count === 1 ? 'follower' : 'followers',
    value: props.account.followers_count,
    list: guest ? null : 'followers',
  },
  { label: 'following', value: props.account.following_count, list: guest ? null : 'following' },
])

const secondary =
  'inline-flex h-touch items-center justify-center rounded-full border-[1.5px] border-ink px-[18px] text-[15px] font-semibold'
</script>

<template>
  <header
    v-if="variant === 'rail'"
    class="flex flex-col items-start gap-5 px-0 pb-11 sm:flex-row sm:items-center sm:gap-[72px] sm:px-12"
  >
    <Avatar :src="account.avatar" :name="account.username" :size="150" />
    <div class="flex w-full min-w-0 flex-1 flex-col gap-4">
      <div class="flex flex-wrap items-center gap-x-4 gap-y-3">
        <h1 class="mr-2 min-w-0 font-display text-title wrap-anywhere">{{ account.acct }}</h1>
        <RouterLink v-if="isSelf" to="/settings" :class="secondary">Edit profile</RouterLink>
        <template v-else-if="canFollow">
          <FollowButton :account="account" variant="pill" />
          <RouterLink v-if="!guest" to="/messages" :class="secondary">Message</RouterLink>
        </template>
        <a v-if="portfolio.data.value" :href="portfolio.data.value" :class="secondary">Portfolio</a>
        <div class="relative">
          <IconButton
            icon="ellipsis-horizontal"
            :label="isSelf ? 'More' : 'More options'"
            :size="20"
            :aria-expanded="isSelf ? menuOpen : undefined"
            @click="menuOpen = isSelf && !menuOpen"
          />
          <MoreMenu v-if="menuOpen" placement="bottom-end" @close="menuOpen = false" />
        </div>
      </div>
      <div class="flex flex-wrap gap-x-8 gap-y-2 text-[15px]">
        <component
          :is="stat.list ? 'button' : 'span'"
          v-for="stat in stats"
          :key="stat.label"
          :type="stat.list ? 'button' : undefined"
          :class="stat.list ? 'hover:underline' : ''"
          @click="stat.list && (followList = stat.list)"
        >
          <strong class="font-semibold">{{ formatCount(stat.value) }}</strong>
          {{ stat.label }}
        </component>
      </div>
      <div class="flex flex-col gap-0.5">
        <span v-if="account.display_name" class="font-semibold wrap-anywhere">{{ account.display_name }}</span>
        <RichText v-if="hasBio" :html="account.note" :text="account.note_text" class="max-w-[46ch] leading-[1.45]" />
        <a
          v-if="account.website"
          :href="account.website"
          rel="me noopener"
          class="font-semibold wrap-anywhere text-accent"
        >
          {{ account.website.replace(/^https?:\/\//, '') }}
        </a>
      </div>
    </div>
  </header>

  <header v-else class="flex flex-col items-center gap-4 text-center">
    <Avatar :src="account.avatar" :name="account.username" :size="112" />
    <div class="flex w-full min-w-0 flex-col items-center gap-1.5">
      <h1 class="max-w-full font-display text-display wrap-anywhere">{{ account.acct }}</h1>
      <RichText
        v-if="hasBio"
        :html="account.note"
        :text="account.note_text"
        class="max-w-[min(46ch,100%)] text-body-lg text-ink-soft"
      />
      <a
        v-if="account.website"
        :href="account.website"
        rel="me noopener"
        class="max-w-full font-semibold wrap-anywhere text-accent"
      >
        {{ account.website.replace(/^https?:\/\//, '') }}
      </a>
    </div>
    <div class="flex flex-wrap justify-center gap-x-7 gap-y-2 text-[15px]">
      <component
        :is="stat.list ? 'button' : 'span'"
        v-for="stat in stats"
        :key="stat.label"
        :type="stat.list ? 'button' : undefined"
        :class="stat.list ? 'hover:underline' : ''"
        @click="stat.list && (followList = stat.list)"
      >
        <strong class="font-semibold">{{ formatCount(stat.value) }}</strong>
        {{ stat.label }}
      </component>
    </div>
    <div class="flex flex-wrap items-center justify-center gap-2">
      <RouterLink v-if="isSelf" to="/settings" :class="secondary">Edit profile</RouterLink>
      <template v-else-if="canFollow">
        <FollowButton :account="account" variant="pill" />
        <RouterLink v-if="!guest" to="/messages" :class="secondary">Message</RouterLink>
      </template>
      <a v-if="portfolio.data.value" :href="portfolio.data.value" :class="secondary">Portfolio</a>
      <div class="relative">
        <IconButton
          icon="ellipsis-horizontal"
          :label="isSelf ? 'More' : 'More options'"
          :size="20"
          :aria-expanded="isSelf ? menuOpen : undefined"
          @click="menuOpen = isSelf && !menuOpen"
        />
        <MoreMenu v-if="menuOpen" placement="bottom-center" @close="menuOpen = false" />
      </div>
    </div>
  </header>

  <FollowListModal v-if="followList" :account="account" :initial="followList" @close="followList = null" />
</template>
