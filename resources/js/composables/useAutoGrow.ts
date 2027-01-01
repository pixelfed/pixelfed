import { nextTick, watch, type Ref } from 'vue'

const sizesItself = typeof CSS !== 'undefined' && !!CSS.supports?.('field-sizing', 'content')

export function useAutoGrow(field: Ref<HTMLTextAreaElement | null>, text: Ref<string>, maxHeight: number): () => void {
  if (sizesItself) {
    return () => {}
  }

  function fit() {
    const el = field.value
    const box = el?.parentElement
    if (!el || !box) {
      return
    }
    const held = box.style.minHeight
    box.style.minHeight = `${box.offsetHeight}px`
    el.style.height = 'auto'
    el.style.height = `${Math.min(el.scrollHeight, maxHeight)}px`
    box.style.minHeight = held
  }

  watch(text, () => nextTick(fit))

  return fit
}
