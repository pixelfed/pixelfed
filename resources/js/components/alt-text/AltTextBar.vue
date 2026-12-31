<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { usePosterFormat } from '@/composables/usePosterFormat'
import type { AltTextCounts } from '@/types/altText'

const props = withDefaults(defineProps<{ counts: AltTextCounts; thin?: boolean }>(), { thin: false })

const { t } = useI18n()
const { count } = usePosterFormat()

const have = computed(() => props.counts.total - props.counts.missing)
const share = computed(() => (props.counts.total ? (have.value / props.counts.total) * 100 : 0))
</script>

<template>
  <div>
    <div
      role="progressbar"
      :aria-label="t('webui.alt_text.progress')"
      aria-valuemin="0"
      aria-valuemax="100"
      :aria-valuenow="Math.round(share)"
      class="overflow-hidden rounded-full bg-screen"
      :class="thin ? 'h-1.5' : 'h-3'"
    >
      <div
        class="h-full rounded-full bg-primary transition-[width] duration-500 ease-out motion-reduce:transition-none"
        :style="{ width: `${share}%` }"
      />
    </div>
    <div class="mt-2.5 flex justify-between gap-4 tabular-nums">
      <span class="text-mute">
        {{ t('webui.alt_text.have', { count: count(have), total: count(counts.total) }) }}
      </span>
      <strong class="font-semibold">{{ t('webui.alt_text.left', { count: count(counts.missing) }) }}</strong>
    </div>
  </div>
</template>
