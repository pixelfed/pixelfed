<script setup lang="ts">
import { computed, onMounted } from 'vue'
import PfRoot from '../components/PfRoot.vue'
import { THEME_FALLBACK } from '../theme'
import { store } from '../store'

const settings = computed(() => store.boot.settings ?? THEME_FALLBACK)
const home = computed(() => store.boot.urls?.app ?? '/')

onMounted(() => {
  document.title = 'Not found'
})
</script>

<template>
  <PfRoot :settings="settings">
    <main class="flex min-h-dvh flex-col items-center justify-center gap-4 px-6 text-center">
      <h1 class="pf-display text-[34px] leading-tight">Sorry, this page isn't available.</h1>
      <p class="max-w-[40ch] text-[15px] text-(--pf-mute)">
        This portfolio or photo isn't available. It may be private, turned off or removed.
      </p>
      <a
        :href="home"
        class="mt-2 inline-flex h-11 items-center rounded-full border-[1.5px] border-(--pf-ink) px-[18px] text-[15px] font-semibold"
      >
        Go to Pixelfed
      </a>
    </main>
  </PfRoot>
</template>
