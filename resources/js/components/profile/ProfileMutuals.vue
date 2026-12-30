<script setup lang="ts">
import { computed, ref } from 'vue'
import Avatar from '@/components/Avatar.vue'
import MutualsModal from '@/components/profile/MutualsModal.vue'
import type { Account, ProfileMutuals } from '@/types/pixelfed'

const props = withDefaults(
  defineProps<{
    account: Account
    mutuals: ProfileMutuals | null
    center?: boolean
    ring?: 'bg' | 'surface'
    plain?: boolean
  }>(),
  {
    center: false,
    ring: 'bg',
    plain: false,
  },
)

const open = ref(false)

const named = computed(() => (props.mutuals?.accounts ?? []).slice(0, 2))
const others = computed(() => Math.max(0, (props.mutuals?.count ?? 0) - named.value.length))
const avatars = computed(() => (props.mutuals?.accounts ?? []).slice(0, 3))
</script>

<template>
  <div
    v-if="mutuals && mutuals.count > 0 && named.length"
    class="flex min-w-0 items-center gap-2 text-small text-mute"
    :class="center ? 'justify-center' : ''"
  >
    <span class="flex shrink-0 items-center pl-0.5" aria-hidden="true">
      <span
        v-for="(item, index) in avatars"
        :key="item.id"
        class="relative block rounded-full ring-2"
        :class="[ring === 'surface' ? 'ring-surface' : 'ring-bg', index > 0 ? '-ml-1.5' : '']"
        :style="{ zIndex: avatars.length - index }"
      >
        <Avatar :src="item.avatar" :name="item.username ?? item.acct" :size="20" />
      </span>
    </span>
    <span class="min-w-0">
      Followed by
      <template v-for="(item, index) in named" :key="item.id">
        <RouterLink :to="{ name: 'profile', params: { username: item.acct } }" class="font-semibold text-ink">
          {{ item.username ?? item.acct }}
        </RouterLink>
        <template v-if="index < named.length - 1">{{ others > 0 ? ', ' : ' and ' }}</template>
      </template>
      <template v-if="others > 0">
        and
        <span v-if="plain">{{ others === 1 ? '1 other' : `${others} others` }}</span>
        <button v-else type="button" class="font-semibold text-ink hover:underline" @click="open = true">
          {{ others === 1 ? '1 other' : `${others} others` }}
        </button>
      </template>
    </span>
    <MutualsModal v-if="open" :account="account" @close="open = false" />
  </div>
</template>
