<script setup lang="ts">
import { computed, onMounted } from 'vue'
import { useI18n } from 'vue-i18n'
import PfRoot from '../components/PfRoot.vue'
import { THEME_FALLBACK } from '../theme'
import { store } from '../store'

const { t } = useI18n()
const settings = computed(() => store.boot.settings ?? THEME_FALLBACK)
const home = computed(() => store.boot.urls?.app ?? '/')

onMounted(() => {
  document.title = t('webui.common.not_found')
})
</script>

<template>
  <PfRoot :settings="settings">
    <main class="flex min-h-dvh flex-col items-center justify-center gap-4 px-6 text-center">
      <h1 class="pf-display text-[34px] leading-tight">{{ t('webui.portfolio.missing_page.title') }}</h1>
      <p class="max-w-[40ch] text-[15px] text-(--pf-mute)">
        {{ t('webui.portfolio.missing_page.text') }}
      </p>
      <a
        :href="home"
        class="mt-2 inline-flex h-11 items-center rounded-full border-[1.5px] border-(--pf-ink) px-[18px] text-[15px] font-semibold"
      >
        {{ t('webui.portfolio.missing_page.go_to_pixelfed') }}
      </a>
    </main>
  </PfRoot>
</template>
