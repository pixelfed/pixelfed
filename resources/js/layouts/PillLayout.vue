<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import { FEED_GUTTERS, FEED_WIDTHS, type FeedSpacing } from '@/composables/useFeedSpacing'
import { useHiddenNavState, useImmersiveState } from '@/composables/useImmersive'
import { usePinnedHeader } from '@/composables/useStaticHeader'

const { t } = useI18n()
const props = withDefaults(
  defineProps<{
    upright: boolean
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

const pin = usePinnedHeader(() => !props.upright && !props.full)
const immersive = useImmersiveState()
const navHidden = useHiddenNavState()
</script>

<template>
  <div v-if="upright" class="flex min-h-dvh bg-bg text-ink">
    <nav
      :aria-label="t('webui.layouts.main')"
      data-vt-nav
      class="sticky top-0 z-30 flex h-dvh w-[104px] shrink-0 flex-col items-center justify-between gap-2 py-5"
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

  <div
    v-else
    class="flex flex-col bg-bg text-ink"
    :class="full ? 'h-dvh' : 'min-h-dvh'"
    :style="pin.active.value ? { '--pin-top': '68px' } : undefined"
  >
    <header
      v-if="!immersive"
      class="flex min-h-[68px] shrink-0 items-center justify-between px-4 py-3 sm:px-8"
      :class="pin.headerClass.value"
      :data-static-header="pin.active.value ? '' : undefined"
    >
      <slot name="header" />
    </header>

    <main
      v-if="full"
      class="mx-auto flex min-h-0 w-full flex-1"
      :class="immersive ? '' : 'max-w-[1032px] px-4 pt-2 pb-6 sm:px-6'"
    >
      <slot />
    </main>

    <main
      v-else
      class="mx-auto flex w-full flex-1 flex-col px-4 pt-2 sm:px-6"
      :class="[wide ? 'max-w-[984px]' : 'max-w-[728px]', navHidden ? 'pb-0' : 'pb-14']"
    >
      <slot />
    </main>

    <div
      v-if="!full && !navHidden"
      aria-hidden="true"
      data-pill-fade
      class="pointer-events-none fixed inset-x-0 bottom-0 z-[9] h-[calc(6rem+env(safe-area-inset-bottom))] bg-linear-to-t from-bg to-transparent"
    />

    <nav
      v-if="!immersive && !navHidden"
      :aria-label="t('webui.layouts.main')"
      data-vt-nav
      class="sticky bottom-[calc(1.25rem+env(safe-area-inset-bottom))] z-10 mb-[calc(1.25rem+env(safe-area-inset-bottom))] shrink-0 self-center"
    >
      <slot name="nav" />
    </nav>
  </div>
</template>
