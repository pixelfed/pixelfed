<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import { useHiddenNavState, useImmersiveState } from '@/composables/useImmersive'
import { usePinnedHeader } from '@/composables/useStaticHeader'

const { t } = useI18n()
const props = withDefaults(
  defineProps<{
    wide?: boolean
    full?: boolean
  }>(),
  {
    wide: false,
    full: false,
  },
)

const pin = usePinnedHeader(() => !props.full)
const immersive = useImmersiveState()
const navHidden = useHiddenNavState()
</script>

<template>
  <div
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

    <nav
      v-if="!immersive && !navHidden"
      :aria-label="t('webui.layouts.main')"
      data-vt-nav
      class="sticky bottom-[calc(1.5rem+env(safe-area-inset-bottom))] z-10 mb-[calc(1.5rem+env(safe-area-inset-bottom))] shrink-0 self-center"
    >
      <slot name="nav" />
    </nav>
  </div>
</template>
