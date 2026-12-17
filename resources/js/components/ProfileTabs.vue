<script setup lang="ts">
import { computed } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import type { IconName } from '@/utils/ionicons'

export type ProfileTab = 'posts' | 'collections' | 'shares' | 'kits'

const props = withDefaults(
  defineProps<{
    shares?: boolean
    kits?: boolean
  }>(),
  {
    shares: true,
    kits: false,
  },
)

const model = defineModel<ProfileTab>({ required: true })

const ALL: { key: ProfileTab; label: string; icon: IconName }[] = [
  { key: 'posts', label: 'Posts', icon: 'grid-outline' },
  { key: 'collections', label: 'Collections', icon: 'albums-outline' },
  { key: 'shares', label: 'Shares', icon: 'sync' },
  { key: 'kits', label: 'Starter kits', icon: 'people-outline' },
]

const tabs = computed(() =>
  ALL.filter((tab) => (tab.key !== 'shares' || props.shares) && (tab.key !== 'kits' || props.kits)),
)
const crowded = computed(() => tabs.value.length > 3)
</script>

<template>
  <div
    role="tablist"
    aria-label="Profile sections"
    class="flex justify-center border-t border-line"
    :class="crowded ? 'gap-6 sm:gap-12' : 'gap-12'"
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
      <AppIcon :name="tab.icon" :size="16" :class="crowded ? 'max-sm:hidden' : ''" />
      {{ tab.label }}
    </button>
  </div>
</template>
