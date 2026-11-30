import { computed, nextTick, onBeforeUnmount, ref, toValue, watch, type MaybeRefOrGetter, type Ref } from 'vue'

const WORD_LOOKBACK = 24
const SUFFIX_SLACK = 6
const VERIFY_STEPS = 8

export interface ReadMoreOptions {
  box: Ref<HTMLElement | null>
  content: Ref<HTMLElement | null>
  ruler: Ref<HTMLElement | null>
  source: MaybeRefOrGetter<unknown>
  maxLines: MaybeRefOrGetter<number>
  expanded: Ref<boolean>
}

interface Segment {
  node: Text
  start: number
  end: number
}

function lineHeightOf(el: HTMLElement): number {
  const style = getComputedStyle(el)
  const value = parseFloat(style.lineHeight)
  return Number.isFinite(value) ? value : parseFloat(style.fontSize) * 1.4
}

function findCut(box: HTMLElement, content: HTMLElement, lines: number, lineHeight: number, reserve: number): number {
  const segments: Segment[] = []
  const walker = document.createTreeWalker(content, NodeFilter.SHOW_TEXT | NodeFilter.SHOW_ELEMENT)
  const lineEnds = new Set<number>()
  let total = 0
  let full = ''

  while (walker.nextNode()) {
    const node = walker.currentNode
    if (node instanceof Text) {
      segments.push({ node, start: total, end: total + node.length })
      total += node.length
      full += node.data
    } else if (node instanceof HTMLBRElement) {
      lineEnds.add(total)
    }
  }
  lineEnds.add(total)

  const frame = box.getBoundingClientRect()
  const lastLineTop = frame.top + (lines - 1) * lineHeight
  const bottom = frame.top + lines * lineHeight
  const maxRight = frame.right - reserve
  const range = document.createRange()

  const rectAt = (index: number): DOMRect | null => {
    const segment = segments.find((item) => index >= item.start && index < item.end)
    if (!segment) {
      return null
    }
    range.setStart(segment.node, index - segment.start)
    range.setEnd(segment.node, index - segment.start + 1)
    const rects = range.getClientRects()
    for (let i = rects.length - 1; i >= 0; i--) {
      if (rects[i].width > 0 || rects[i].height > 0) {
        return rects[i]
      }
    }
    return null
  }

  const fits = (count: number): boolean => {
    for (let index = count - 1; index >= 0 && index >= count - WORD_LOOKBACK; index--) {
      const rect = rectAt(index)
      if (!rect) {
        continue
      }
      if (rect.bottom > bottom + 1) {
        return false
      }
      const onLastLine = (rect.top + rect.bottom) / 2 > lastLineTop
      return !(onLastLine && rect.right > maxRight)
    }
    return true
  }

  let low = 0
  let high = total
  while (low < high) {
    const middle = Math.ceil((low + high) / 2)
    if (fits(middle)) {
      low = middle
    } else {
      high = middle - 1
    }
  }

  let cut = low
  if (!lineEnds.has(cut)) {
    for (let index = cut; index > 0 && index > cut - WORD_LOOKBACK; index--) {
      if (/\s/.test(full[index] ?? '') || lineEnds.has(index)) {
        cut = index
        break
      }
    }
  }
  while (cut > 0 && /[\s.,;:!?…]/.test(full[cut - 1])) {
    cut -= 1
  }

  const code = full.charCodeAt(cut - 1)
  if (code >= 0xd800 && code <= 0xdbff) {
    cut -= 1
  }

  return Math.max(0, cut)
}

export function useReadMore(options: ReadMoreOptions) {
  const limit = ref(Number.POSITIVE_INFINITY)
  const isTruncated = ref(false)

  let run = 0
  let lastWidth = 0
  let observer: ResizeObserver | null = null

  const lines = computed(() => Math.max(0, Math.floor(toValue(options.maxLines))))
  const isClamped = computed(() => lines.value > 0 && !options.expanded.value)

  async function measure() {
    const current = ++run

    limit.value = Number.POSITIVE_INFINITY

    if (!isClamped.value) {
      return
    }

    await nextTick()

    const box = options.box.value
    const content = options.content.value
    if (current !== run || !box || !content || box.clientWidth === 0) {
      return
    }

    const lineHeight = lineHeightOf(box)
    const maxHeight = Math.ceil(lineHeight * lines.value) + 1

    if (box.scrollHeight <= maxHeight) {
      isTruncated.value = false
      return
    }

    const reserve = (options.ruler.value?.offsetWidth ?? 0) + SUFFIX_SLACK
    limit.value = findCut(box, content, lines.value, lineHeight, reserve)
    isTruncated.value = true

    for (let step = 0; step < VERIFY_STEPS; step++) {
      await nextTick()
      if (current !== run || limit.value <= 0 || box.scrollHeight <= maxHeight) {
        return
      }
      limit.value = Math.floor(limit.value * 0.9)
    }
  }

  function expand() {
    options.expanded.value = true
  }

  function collapse() {
    options.expanded.value = false
  }

  function disconnect() {
    observer?.disconnect()
    observer = null
  }

  watch([lines, () => toValue(options.source), options.expanded], measure, { flush: 'post' })

  watch(
    options.box,
    (el) => {
      disconnect()
      if (!el) {
        return
      }
      lastWidth = el.clientWidth
      observer = new ResizeObserver(() => {
        const width = options.box.value?.clientWidth ?? 0
        if (width !== lastWidth) {
          lastWidth = width
          measure()
        }
      })
      observer.observe(el)
      measure()
    },
    { immediate: true, flush: 'post' },
  )

  document.fonts?.ready.then(() => {
    if (observer) {
      measure()
    }
  })

  onBeforeUnmount(() => {
    disconnect()
    run += 1
  })

  return {
    limit,
    isClamped,
    isTruncated,
    expand,
    collapse,
    measure,
  }
}
