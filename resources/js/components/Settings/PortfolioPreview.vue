<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, provide, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import PortfolioView from '@/portfolio/components/PortfolioView.vue'
import type { PortfolioViewModel } from '@/portfolio/model'
import { inertNav, NAV_KEY } from '@/portfolio/nav'
import { useElementWidth } from '@/portfolio/useElementWidth'

const props = withDefaults(
  defineProps<{
    model: PortfolioViewModel
    loading?: boolean
  }>(),
  {
    loading: false,
  },
)

const { t } = useI18n()
provide(NAV_KEY, inertNav)

const DEVICES = [
  { key: 'desktop', label: 'webui.settings.portfolio_preview.desktop', width: 1280 },
  { key: 'phone', label: 'webui.settings.portfolio_preview.phone', width: 390 },
] as const

const device = ref<(typeof DEVICES)[number]['key']>('desktop')
const frame = ref<HTMLElement | null>(null)
const content = ref<HTMLElement | null>(null)
const height = ref(0)
const frameWidth = useElementWidth(frame)
let observer: ResizeObserver | null = null

const width = computed(() => DEVICES.find((item) => item.key === device.value)?.width ?? 1280)
const scale = computed(() => (frameWidth.value ? Math.min(1, frameWidth.value / width.value) : 0.4))

onMounted(() => {
  if (!content.value) {
    return
  }
  height.value = content.value.offsetHeight
  observer = new ResizeObserver(() => {
    height.value = content.value?.offsetHeight ?? 0
  })
  observer.observe(content.value)
})

onBeforeUnmount(() => observer?.disconnect())
</script>

<template>
  <section :aria-label="t('webui.common.preview')" class="flex flex-col gap-3 rounded-tile bg-tile p-4 sm:p-5">
    <div class="flex items-center justify-between gap-3">
      <h3 class="flex items-center gap-2 text-small font-semibold text-mute">
        {{ t('webui.common.preview') }}
        <span v-if="props.loading" class="font-normal" role="status">
          {{ t('webui.settings.portfolio_preview.updating') }}
        </span>
      </h3>
      <div
        role="radiogroup"
        :aria-label="t('webui.settings.portfolio_preview.size')"
        class="flex gap-1 rounded-full bg-screen p-1"
      >
        <button
          v-for="item in DEVICES"
          :key="item.key"
          type="button"
          role="radio"
          :aria-checked="device === item.key"
          class="flex h-9 items-center rounded-full px-3.5 text-small font-semibold"
          :class="device === item.key ? 'bg-ink text-bg' : 'text-ink hover:bg-tile'"
          @click="device = item.key"
        >
          {{ t(item.label) }}
        </button>
      </div>
    </div>

    <div
      ref="frame"
      class="max-h-[min(76vh,820px)] overflow-x-hidden overflow-y-auto rounded-2xl border border-line bg-surface"
    >
      <div class="relative mx-auto" :style="{ width: `${width * scale}px`, height: `${height * scale}px` }">
        <div
          ref="content"
          inert
          class="absolute top-0 left-0 origin-top-left"
          :style="{ width: `${width}px`, transform: `scale(${scale})` }"
        >
          <PortfolioView :model="model" />
        </div>
      </div>
    </div>
  </section>
</template>
