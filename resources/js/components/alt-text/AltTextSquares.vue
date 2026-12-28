<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { useAltTextSquares } from '@/composables/useAltText'
import { usePosterFormat } from '@/composables/usePosterFormat'
import type { AltTextCounts, AltTextPhoto, AltTextSquare } from '@/types/altText'
import { vivid } from '@/utils/everyColor'

const props = defineProps<{ counts: AltTextCounts; photo: AltTextPhoto | null }>()

const { t } = useI18n()
const { count } = usePosterFormat()
const { squares, per, current } = useAltTextSquares(() => props.photo)

const label = computed(() =>
  t('webui.alt_text.have', {
    count: count(props.counts.total - props.counts.missing),
    total: count(props.counts.total),
  }),
)

function fill(square: AltTextSquare): Record<string, string> {
  return {
    height: `${((square.total - square.missing) / square.total) * 100}%`,
    background: square.color ? vivid(square.color) : 'var(--color-dim)',
  }
}
</script>

<template>
  <div class="flex min-h-[46px] flex-col gap-2.5">
    <div
      role="img"
      :aria-label="label"
      class="grid gap-[3px]"
      :class="
        squares.length > 80
          ? 'grid-cols-[repeat(auto-fill,minmax(12px,1fr))]'
          : 'grid-cols-[repeat(20,minmax(0,1fr))] sm:grid-cols-[repeat(40,minmax(0,1fr))]'
      "
      data-alt-squares
    >
      <span
        v-for="(square, index) in squares"
        :key="square.last.id"
        class="relative flex aspect-square flex-col justify-end overflow-hidden rounded-[3px]"
        :class="[
          index === current && square.missing ? 'z-[1] ring-[3px] ring-ink' : '',
          square.missing ? 'border-[1.5px] border-off' : '',
        ]"
      >
        <span
          class="w-full transition-[height] duration-500 ease-out motion-reduce:transition-none"
          :style="fill(square)"
        />
      </span>
    </div>
    <p class="text-small text-mute">
      {{ per > 1 ? t('webui.alt_text.squares_many', { count: count(per) }) : t('webui.alt_text.squares') }}
    </p>
  </div>
</template>
