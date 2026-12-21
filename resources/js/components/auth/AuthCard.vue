<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import markUrl from '@/assets/pixelfed-mark.png'
import { appConfig } from '@/lib/config'

const { t } = useI18n()
withDefaults(defineProps<{ wide?: boolean }>(), { wide: false })
</script>

<template>
  <div
    class="flex min-h-dvh flex-col items-center bg-bg px-5 pt-[max(2.5rem,env(safe-area-inset-top))] pb-[max(1.5rem,env(safe-area-inset-bottom))] text-ink sm:bg-tile"
  >
    <div class="flex w-full flex-1 flex-col items-center sm:justify-center">
      <a href="/" class="mb-8 flex flex-col items-center gap-3 rounded-2xl">
        <img :src="markUrl" alt="" class="size-12 dark:invert" />
        <span class="font-display text-title-sm">{{ appConfig.name }}</span>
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
      <RouterLink to="/site/about" class="hover:text-ink">{{ t('webui.common.about') }}</RouterLink>
      <RouterLink to="/site/terms" class="hover:text-ink">{{ t('webui.common.terms') }}</RouterLink>
      <RouterLink to="/site/privacy" class="hover:text-ink">{{ t('webui.common.privacy') }}</RouterLink>
    </footer>
  </div>
</template>
