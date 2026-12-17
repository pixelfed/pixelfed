<script setup lang="ts">
import { useNavLabels } from '@/composables/useNavItems'

withDefaults(
  defineProps<{
    wide?: boolean
    full?: boolean
  }>(),
  {
    wide: false,
    full: false,
  },
)

const { labels } = useNavLabels()
</script>

<template>
  <div class="flex min-h-dvh bg-bg text-ink">
    <nav
      aria-label="Main"
      data-vt-nav
      class="sticky top-0 z-30 flex h-dvh shrink-0 flex-col items-center justify-between gap-2 border-r border-line py-3.5"
      :class="labels ? 'w-max min-w-nav-rail' : 'w-rail'"
    >
      <slot name="nav" />
    </nav>

    <main v-if="full" class="flex h-dvh min-w-0 flex-1">
      <slot />
    </main>

    <main v-else class="flex min-w-0 flex-1 justify-center gap-16 px-6 pb-16">
      <div class="w-full" :class="wide ? 'max-w-[936px]' : 'max-w-feed-rail'">
        <slot />
      </div>

      <aside v-if="!wide" class="hidden w-aside shrink-0 pt-7 lg:block">
        <slot name="aside" />
      </aside>
    </main>
  </div>
</template>
