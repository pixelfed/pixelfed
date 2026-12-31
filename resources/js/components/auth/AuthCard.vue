<script setup lang="ts">
import BrandLogo from '@/components/BrandLogo.vue'
import { useWideLogo } from '@/composables/useWideLogo'
import { brand } from '@/lib/brand'

withDefaults(defineProps<{ wide?: boolean }>(), { wide: false })

const wideLogo = useWideLogo('page')
</script>

<template>
  <div
    class="flex min-h-dvh flex-col items-center bg-bg px-5 pt-[max(2.5rem,env(safe-area-inset-top))] pb-[max(1.5rem,env(safe-area-inset-bottom))] text-ink sm:bg-tile"
  >
    <div class="flex w-full flex-1 flex-col items-center sm:justify-center">
      <a href="/" class="mb-8 flex flex-col items-center gap-3 rounded-2xl">
        <img
          v-if="wideLogo"
          :src="wideLogo.src"
          :width="wideLogo.width"
          :height="wideLogo.height"
          :alt="brand.name"
          class="h-12 w-auto max-w-[240px] object-contain"
        />
        <template v-else>
          <BrandLogo class="size-12" />
          <span class="font-display text-title-sm">{{ brand.name }}</span>
        </template>
      </a>

      <main
        class="w-full sm:rounded-tile sm:border sm:border-line sm:bg-surface sm:p-9"
        :class="wide ? 'max-w-[520px]' : 'max-w-[420px]'"
      >
        <slot />
      </main>

      <div v-if="$slots.after" class="mt-6 w-full max-w-[420px] text-center text-[15px] text-mute">
        <slot name="after" />
      </div>
    </div>

    <footer class="mt-10 flex flex-wrap items-center justify-center gap-x-5 gap-y-2 text-small text-mute">
      <RouterLink to="/site/about" class="hover:text-ink">About</RouterLink>
      <RouterLink to="/site/terms" class="hover:text-ink">Terms</RouterLink>
      <RouterLink to="/site/privacy" class="hover:text-ink">Privacy</RouterLink>
      <a href="https://pixelfed.org" rel="noopener" class="hover:text-ink">Powered by Pixelfed</a>
    </footer>
  </div>
</template>
