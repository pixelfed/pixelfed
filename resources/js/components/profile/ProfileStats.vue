<script setup lang="ts">
import { computed, ref } from 'vue'
import type { FollowListKind } from '@/api/follows'
import FollowListModal from '@/components/FollowListModal.vue'
import { appConfig } from '@/lib/config'
import type { Account } from '@/types/pixelfed'
import { formatCount } from '@/utils/format'

const props = withDefaults(
  defineProps<{
    account: Account
    mode?: 'inline' | 'columns' | 'divided' | 'stacked'
    small?: boolean
  }>(),
  {
    mode: 'inline',
    small: false,
  },
)

const list = ref<FollowListKind | null>(null)

const stats = computed<{ label: string; value: number; list: FollowListKind | null }[]>(() => [
  { label: props.account.statuses_count === 1 ? 'post' : 'posts', value: props.account.statuses_count, list: null },
  {
    label: props.account.followers_count === 1 ? 'follower' : 'followers',
    value: props.account.followers_count,
    list: appConfig.guest ? null : 'followers',
  },
  { label: 'following', value: props.account.following_count, list: appConfig.guest ? null : 'following' },
])

function open(kind: FollowListKind | null) {
  if (kind) {
    list.value = kind
  }
}
</script>

<template>
  <div v-if="mode === 'inline'" class="flex flex-wrap gap-x-7 gap-y-1" :class="small ? 'text-[14px]' : 'text-[15px]'">
    <component
      :is="stat.list ? 'button' : 'span'"
      v-for="stat in stats"
      :key="stat.label"
      :type="stat.list ? 'button' : undefined"
      :class="stat.list ? 'hover:underline' : ''"
      @click="open(stat.list)"
    >
      <strong class="font-semibold">{{ formatCount(stat.value) }}</strong>
      {{ stat.label }}
    </component>
    <FollowListModal v-if="list" :account="account" :initial="list" @close="list = null" />
  </div>

  <div v-else class="flex" :class="mode === 'stacked' ? 'gap-1' : ''">
    <component
      :is="stat.list ? 'button' : 'div'"
      v-for="(stat, index) in stats"
      :key="stat.label"
      :type="stat.list ? 'button' : undefined"
      class="relative flex flex-col items-center gap-0.5"
      :class="[mode === 'stacked' ? 'min-w-16 px-1' : 'flex-1', stat.list ? 'group' : '']"
      @click="open(stat.list)"
    >
      <span
        v-if="mode === 'divided' && index > 0"
        aria-hidden="true"
        class="absolute inset-y-1.5 left-0 w-px bg-line"
      />
      <strong
        class="leading-[1.1] group-hover:underline"
        :class="
          mode === 'stacked'
            ? 'text-[17px] font-bold'
            : ['font-display font-bold tracking-[-0.03em]', small ? 'text-[19px]' : 'text-[24px]']
        "
      >
        {{ formatCount(stat.value) }}
      </strong>
      <span class="text-mute" :class="mode === 'stacked' ? 'text-caption' : 'text-small'">{{ stat.label }}</span>
    </component>
    <FollowListModal v-if="list" :account="account" :initial="list" @close="list = null" />
  </div>
</template>
