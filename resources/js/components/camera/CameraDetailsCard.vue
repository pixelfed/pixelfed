<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppIcon from '@/components/AppIcon.vue'
import type { CameraDetails } from '@/types/pixelfed'
import { cameraRows, cameraStats, cameraSubtitle, cameraTitle } from '@/utils/camera'

const props = withDefaults(
  defineProps<{
    camera: CameraDetails
    tone?: 'light' | 'dark'
    head?: boolean
  }>(),
  {
    tone: 'light',
    head: true,
  },
)

const { t } = useI18n()
const title = computed(() => cameraTitle(props.camera, t))
const subtitle = computed(() => cameraSubtitle(props.camera))
const stats = computed(() => cameraStats(props.camera, t))
const rows = computed(() => cameraRows(props.camera, t))
const dark = computed(() => props.tone === 'dark')
const mute = computed(() => (dark.value ? 'text-[#a1a1a6]' : 'text-mute'))
</script>

<template>
  <div data-camera-card class="flex flex-col gap-3.5" :class="dark ? 'text-[#f5f5f7]' : 'text-ink'">
    <div v-if="head" class="flex min-w-0 items-center gap-3">
      <span
        class="flex size-10 shrink-0 items-center justify-center rounded-full"
        :class="dark ? 'bg-white/10' : 'bg-tile'"
      >
        <AppIcon name="camera-outline" :size="20" />
      </span>
      <span class="flex min-w-0 flex-col leading-[1.3]">
        <span class="font-semibold wrap-anywhere">{{ title }}</span>
        <span v-if="subtitle" class="text-small wrap-anywhere" :class="mute">{{ subtitle }}</span>
      </span>
    </div>

    <dl v-if="stats.length" class="flex rounded-2xl" :class="dark ? 'bg-white/[0.08]' : 'bg-tile'">
      <div v-for="stat in stats" :key="stat.key" class="flex min-w-0 flex-1 flex-col items-center gap-0.5 px-1 py-2.5">
        <dt class="order-2 text-[11px]" :class="mute">{{ stat.label }}</dt>
        <dd class="order-1 text-[17px] leading-tight font-bold tracking-[-0.02em] tabular-nums">{{ stat.value }}</dd>
      </div>
    </dl>

    <dl v-if="rows.length" class="flex flex-col">
      <div
        v-for="row in rows"
        :key="row.key"
        class="flex items-center gap-2.5 border-t py-2 text-[14px] first:border-t-0"
        :class="dark ? 'border-white/[0.12]' : 'border-line'"
      >
        <AppIcon :name="row.icon" :size="17" class="shrink-0" :class="mute" />
        <dt class="flex-1" :class="mute">{{ row.label }}</dt>
        <dd class="min-w-0 text-right font-semibold wrap-anywhere">{{ row.value }}</dd>
      </div>
    </dl>
  </div>
</template>
