import { onBeforeUnmount, onMounted, ref, type Ref } from 'vue'

export function useElementWidth(target: Ref<HTMLElement | null>) {
  const width = ref(0)
  let observer: ResizeObserver | null = null

  onMounted(() => {
    const el = target.value
    if (!el) {
      return
    }
    width.value = el.clientWidth
    observer = new ResizeObserver((entries) => {
      const entry = entries[0]
      if (entry) {
        width.value = entry.contentRect.width
      }
    })
    observer.observe(el)
  })

  onBeforeUnmount(() => observer?.disconnect())

  return width
}
