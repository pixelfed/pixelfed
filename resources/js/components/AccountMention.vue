<script setup lang="ts">
import { useQuery } from '@tanstack/vue-query'
import { computed, watch } from 'vue'
import { useRoute, type RouteLocationRaw } from 'vue-router'
import { fetchProfileCard } from '@/api/accounts'
import { keys } from '@/api/keys'
import ModalShell from '@/components/ModalShell.vue'
import AccountCard from '@/components/profile/AccountCard.vue'
import { seedFollowState } from '@/composables/useFollow'
import { useHoverCard } from '@/composables/useHoverCard'
import { settleProfile } from '@/lib/followCounts'

const props = defineProps<{
  text: string
  to: RouteLocationRaw
  acct: string
  linkClass: string
}>()

const route = useRoute()

const {
  anchor,
  card,
  wanted,
  open,
  popped,
  sheet,
  cardStyle,
  close,
  keepOpen,
  scheduleClose,
  onEnter,
  onLeave,
  onPressStart,
  onPressMove,
  onPressEnd,
  onClick,
  onContextMenu,
} = useHoverCard({ width: 320, height: 360 })

const query = useQuery({
  queryKey: computed(() => keys.profileCard(props.acct)),
  queryFn: () => fetchProfileCard(props.acct).then(settleProfile),
  enabled: wanted,
  staleTime: 60_000,
  retry: false,
})

const profile = computed(() => query.data.value ?? null)
const name = computed(() => profile.value?.account.display_name?.trim() || profile.value?.account.username || '')
const label = computed(() => (name.value ? `${props.text}, ${name.value}` : props.text))

watch(
  () => query.data.value,
  (data) => {
    if (data) {
      seedFollowState(data.account.id, data.relationship)
    }
  },
  { immediate: true },
)

watch(
  () => query.isError.value,
  (failed) => {
    if (failed) {
      close()
    }
  },
)

watch(
  () => route.fullPath,
  () => close(),
)
</script>

<template>
  <RouterLink v-slot="{ href, navigate }" :to="to" custom>
    <a
      ref="anchor"
      :href="href"
      :class="linkClass"
      class="[-webkit-touch-callout:none]"
      :aria-label="label"
      :aria-expanded="open"
      data-account-mention
      :data-acct="acct"
      @click="onClick($event, navigate)"
      @pointerenter="onEnter"
      @pointerleave="onLeave"
      @pointerdown="onPressStart"
      @pointermove="onPressMove"
      @pointerup="onPressEnd"
      @pointercancel="onPressEnd"
      @contextmenu="onContextMenu"
    >
      {{ text }}
    </a>
  </RouterLink>

  <Teleport v-if="popped && !query.isError.value" to="body">
    <div
      ref="card"
      role="dialog"
      :aria-label="name || 'Loading account'"
      class="fixed z-[70]"
      :style="cardStyle"
      @pointerenter="keepOpen"
      @pointerleave="scheduleClose"
    >
      <AccountCard v-if="profile" :card="profile" />
      <div
        v-else
        class="flex w-[320px] flex-col gap-3 rounded-[20px] border border-line bg-surface p-4 shadow-dock"
        aria-busy="true"
        data-account-card-loading
      >
        <span class="flex items-start justify-between">
          <span class="size-14 rounded-full bg-tile" />
          <span class="h-[34px] w-[76px] rounded-full bg-tile" />
        </span>
        <span class="h-4 w-36 rounded-full bg-tile" />
        <span class="h-3 w-28 rounded-full bg-tile" />
        <span class="h-3 w-64 rounded-full bg-tile" />
        <span class="h-3 w-52 rounded-full bg-tile" />
        <span class="h-3.5 w-48 rounded-full bg-tile" />
      </div>
    </div>
  </Teleport>

  <ModalShell v-if="sheet && profile" :label="name || acct" padding="p-0" panel="w-full self-end" @close="close">
    <div class="w-full rounded-t-[28px] bg-surface px-5 pt-3 pb-8">
      <span aria-hidden="true" class="mx-auto mb-4 block h-[5px] w-10 rounded-full bg-edge" />
      <AccountCard :card="profile" sheet />
    </div>
  </ModalShell>
</template>
