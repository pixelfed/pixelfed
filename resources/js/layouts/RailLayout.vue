<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import { FEED_GUTTERS, FEED_WIDTHS, type FeedSpacing } from '@/composables/useFeedSpacing'
import { useNavLabels } from '@/composables/useNavItems'

const { t } = useI18n()
withDefaults(
  defineProps<{
    wide?: boolean
    full?: boolean
    spacing?: FeedSpacing
  }>(),
  {
    wide: false,
    full: false,
    spacing: 'default',
  },
)

const { labels } = useNavLabels()
</script>

<template>
  <div class="flex min-h-dvh bg-bg text-ink">
    <nav
      :aria-label="t('webui.layouts.main')"
      data-vt-nav
      class="sticky top-0 z-30 flex h-dvh shrink-0 flex-col items-center justify-between gap-2 border-r border-line py-3.5"
      :class="labels ? 'w-max min-w-nav-rail' : 'w-rail'"
    >
      <slot name="nav" />
    </nav>

    <main v-if="full" class="flex h-dvh min-w-0 flex-1">
      <slot />
    </main>

    <main
      v-else
      class="flex min-w-0 flex-1 justify-center pb-16"
      :class="wide ? FEED_GUTTERS.default : FEED_GUTTERS[spacing]"
    >
      <div class="w-full min-w-0" :class="wide ? 'max-w-[936px]' : FEED_WIDTHS[spacing]">
        <slot />
      </div>

      <aside v-if="!wide" class="hidden w-aside shrink-0 pt-7 lg:block">
        <slot name="aside" />
      </aside>
    </main>
  </div>
</template>
