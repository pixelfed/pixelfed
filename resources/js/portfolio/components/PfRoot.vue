<script setup lang="ts">
import '@fontsource-variable/jetbrains-mono'
import '@fontsource-variable/newsreader'
import { computed } from 'vue'
import { themeStyle } from '../theme'
import type { PortfolioDisplaySettings } from '../types'

const props = defineProps<{
  settings: Pick<PortfolioDisplaySettings, 'colors' | 'font' | 'spacing'>
}>()

const style = computed(() => themeStyle(props.settings))
</script>

<template>
  <div class="pf-root @container bg-(--pf-bg) text-(--pf-ink)" :style="style">
    <slot />
  </div>
</template>

<style>
.pf-root {
  font-family:
    'Inter Variable',
    Inter,
    system-ui,
    -apple-system,
    'Segoe UI',
    sans-serif;
  font-size: 15px;
  line-height: 1.45;
  -webkit-font-smoothing: antialiased;
}

.pf-display {
  font-family: var(--pf-display);
  font-weight: var(--pf-display-weight);
  letter-spacing: var(--pf-display-tracking);
}

.pf-mono {
  font-family: 'JetBrains Mono Variable', 'JetBrains Mono', ui-monospace, SFMono-Regular, Menlo, monospace;
}

.pf-root a:focus-visible,
.pf-root button:focus-visible {
  outline: 2px solid var(--pf-ink);
  outline-offset: 3px;
}
</style>
