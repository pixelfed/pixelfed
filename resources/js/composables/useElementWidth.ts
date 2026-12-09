import { onBeforeUnmount, ref, watch, type Ref } from 'vue'

export function useElementWidth(target: Ref<HTMLElement | null>) {
  const width = ref(0)
  let observer: ResizeObserver | null = null

  watch(
    target,
    (element) => {
      observer?.disconnect()
      observer = null
      if (!element) {
        return
      }
      width.value = element.clientWidth
      observer = new ResizeObserver(([entry]) => {
        width.value = entry.contentRect.width
      })
      observer.observe(element)
    },
    { immediate: true, flush: 'post' },
  )

  onBeforeUnmount(() => observer?.disconnect())

  return width
}
