<script setup lang="ts">
import { computed, ref } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import type { FilterVerdict } from '@/utils/filters'

const props = withDefaults(
  defineProps<{
    verdict: FilterVerdict | null
    variant?: 'dock' | 'rail'
  }>(),
  {
    variant: 'dock',
  },
)

defineSlots<{
  default(props: { blur: string | null }): unknown
}>()

const revealed = ref(false)

const warned = computed(() => props.verdict?.action === 'warn' && !revealed.value)
const blur = computed(() => (props.verdict?.action === 'blur' ? props.verdict.title : null))
const matches = computed(() => {
  const keywords = props.verdict?.keywords ?? []
  return keywords.length ? `Matches ${keywords.map((keyword) => `“${keyword}”`).join(', ')}` : ''
})
</script>

<template>
  <div
    v-if="warned && verdict"
    class="flex items-center gap-3"
    :class="variant === 'rail' ? 'border-b border-line py-4' : 'rounded-[20px] bg-tile px-4 py-3.5'"
  >
    <AppIcon name="eye-off-outline" :size="20" class="shrink-0 text-mute" />
    <div class="flex min-w-0 flex-1 flex-col">
      <span class="truncate font-semibold">Filtered: {{ verdict.title }}</span>
      <span v-if="matches" class="truncate text-small text-mute">{{ matches }}</span>
    </div>
    <button type="button" class="shrink-0 text-small font-semibold text-accent" @click="revealed = true">
      Show anyway
    </button>
  </div>
  <slot v-else-if="verdict?.action !== 'hide'" :blur="blur" />
</template>
