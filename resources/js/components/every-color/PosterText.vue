<script setup lang="ts">
import { onMounted, ref, watch } from 'vue'
import { usePosterStage } from '@/composables/usePosterStage'

const props = withDefaults(
  defineProps<{
    text: string
    as?: string
    lines?: number
    tallLines?: number
    plain?: boolean
    bounded?: boolean
  }>(),
  {
    as: 'h2',
    lines: 2,
    tallLines: undefined,
    plain: false,
    bounded: false,
  },
)

const stage = usePosterStage()
const inner = ref<HTMLElement | null>(null)

function fits(element: HTMLElement, scale: number, lines: number): boolean {
  element.style.fontSize = `${scale}em`
  const style = getComputedStyle(element)
  const line = Number.parseFloat(style.lineHeight) || Number.parseFloat(style.fontSize)
  const room = props.bounded ? (element.parentElement?.parentElement?.clientHeight ?? Infinity) : Infinity
  return (
    element.scrollWidth <= element.clientWidth + 1 &&
    element.offsetHeight <= room &&
    Math.round(element.offsetHeight / line) <= lines
  )
}

function fit() {
  const element = inner.value
  if (!element || element.offsetHeight === 0) {
    return
  }
  const lines = stage.tall ? (props.tallLines ?? props.lines) : props.lines
  if (fits(element, 1, lines)) {
    return
  }
  let low = 0.1
  let high = 1
  for (let step = 0; step < 9; step++) {
    const middle = (low + high) / 2
    if (fits(element, middle, lines)) {
      low = middle
    } else {
      high = middle
    }
  }
  fits(element, low, lines)
}

onMounted(fit)
watch(() => [props.text, props.lines, props.tallLines, stage.width, stage.height, stage.fonts], fit, { flush: 'post' })
</script>

<template>
  <component
    :is="as"
    class="font-poster font-black"
    :class="plain ? '' : 'leading-[0.78] uppercase [:root:not(:lang(en))_&]:leading-[0.94]'"
  >
    <span ref="inner" class="block tracking-[-0.02em] whitespace-pre-line">{{ text }}</span>
  </component>
</template>
