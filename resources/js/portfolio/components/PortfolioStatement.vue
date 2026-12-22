<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import type { PortfolioEmoji } from '../types'
import PfLinkText from './PfLinkText.vue'

const CLAMPS: Record<number, string> = {
  3: 'line-clamp-2 @3xl:line-clamp-3',
  4: 'line-clamp-2 @3xl:line-clamp-4',
  5: 'line-clamp-3 @3xl:line-clamp-5',
  6: 'line-clamp-3 @3xl:line-clamp-6',
}

const props = withDefaults(
  defineProps<{
    text: string
    emojis?: PortfolioEmoji[] | null
    lines?: number
  }>(),
  {
    emojis: null,
    lines: 4,
  },
)

const { t } = useI18n()
const body = ref<HTMLElement | null>(null)
const open = ref(false)
const overflows = ref(false)
const clamp = computed(() => CLAMPS[props.lines] ?? CLAMPS[4])
const paragraphs = computed(() =>
  props.text
    .split(/\n{2,}/)
    .map((part) => part.trim())
    .filter(Boolean),
)
let observer: ResizeObserver | null = null

function measure() {
  const el = body.value
  if (!el || open.value) {
    return
  }
  overflows.value = el.scrollHeight - el.clientHeight > 2
}

watch(
  () => props.text,
  async () => {
    open.value = false
    await nextTick()
    measure()
  },
)

onMounted(() => {
  measure()
  if (body.value && typeof ResizeObserver !== 'undefined') {
    observer = new ResizeObserver(measure)
    observer.observe(body.value)
  }
})

onBeforeUnmount(() => observer?.disconnect())
</script>

<template>
  <div class="flex flex-col items-start gap-1" data-portfolio-statement>
    <div ref="body" class="w-full text-left text-pretty wrap-anywhere" :class="open ? '' : clamp">
      <p
        v-for="(paragraph, index) in paragraphs"
        :key="index"
        class="whitespace-pre-line"
        :class="index ? 'mt-[0.7em]' : ''"
      >
        <PfLinkText :text="paragraph" :emojis="emojis" />
      </p>
    </div>
    <button
      v-if="overflows || open"
      type="button"
      class="inline-flex min-h-10 items-center text-[14px] font-semibold underline underline-offset-4"
      :aria-expanded="open"
      @click="open = !open"
    >
      {{ open ? t('webui.portfolio.portfolio_statement.less') : t('webui.common.more') }}
    </button>
  </div>
</template>
