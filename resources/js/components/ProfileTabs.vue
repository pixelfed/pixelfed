<script setup lang="ts">
import { computed } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import type { IconName } from '@/utils/ionicons'

export type ProfileTab = 'posts' | 'collections' | 'shares' | 'kits' | 'archived'

const props = withDefaults(
  defineProps<{
    shares?: boolean
    kits?: boolean
    archived?: boolean
  }>(),
  {
    shares: true,
    kits: false,
    archived: false,
  },
)

const model = defineModel<ProfileTab>({ required: true })

const ALL: { key: ProfileTab; label: string; icon: IconName }[] = [
  { key: 'posts', label: 'Posts', icon: 'grid-outline' },
  { key: 'collections', label: 'Collections', icon: 'albums-outline' },
  { key: 'shares', label: 'Shares', icon: 'sync' },
  { key: 'kits', label: 'Starter kits', icon: 'people-outline' },
  { key: 'archived', label: 'Archived', icon: 'lock-closed-outline' },
]

const tabs = computed(() =>
  ALL.filter(
    (tab) =>
      (tab.key !== 'shares' || props.shares) &&
      (tab.key !== 'kits' || props.kits) &&
      (tab.key !== 'archived' || props.archived),
  ),
)
const crowded = computed(() => tabs.value.length > 3)
const dense = computed(() => tabs.value.length > 4)
</script>

<template>
  <div
    role="tablist"
    aria-label="Profile sections"
    class="flex justify-center border-t border-line"
    :class="dense ? 'gap-10 sm:gap-12' : crowded ? 'gap-6 sm:gap-12' : 'gap-12'"
  >
    <button
      v-for="tab in tabs"
      :key="tab.key"
      type="button"
      role="tab"
      :aria-selected="model === tab.key"
      class="-mt-px flex h-[52px] items-center gap-2 border-t text-small font-semibold"
      :class="model === tab.key ? 'border-ink' : 'border-transparent text-mute'"
      @click="model = tab.key"
    >
      <AppIcon :name="tab.icon" :size="16" :class="crowded && !dense ? 'max-sm:hidden' : ''" />
      <span :class="dense ? 'max-sm:sr-only' : ''">{{ tab.label }}</span>
    </button>
  </div>
</template>
