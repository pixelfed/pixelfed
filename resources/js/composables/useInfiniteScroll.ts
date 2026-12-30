import { onBeforeUnmount, watch, type Ref } from 'vue'

export function useInfiniteScroll(
  target: Ref<HTMLElement | null>,
  onReach: () => void,
  rootMargin = '800px',
  root: Ref<HTMLElement | null> | null = null,
) {
  let observer: IntersectionObserver | null = null
  let resizer: ResizeObserver | null = null
  let visible = false
  let frame = 0

  function recheck() {
    if (frame || !visible) {
      return
    }
    frame = requestAnimationFrame(() => {
      frame = 0
      const el = target.value
      if (visible && el && observer) {
        observer.unobserve(el)
        observer.observe(el)
      }
    })
  }

  function disconnect() {
    observer?.disconnect()
    resizer?.disconnect()
    observer = null
    resizer = null
    visible = false
  }

  const stop = watch(
    () => [target.value, root?.value ?? null] as const,
    ([el, container]) => {
      disconnect()
      if (!el) {
        return
      }
      observer = new IntersectionObserver(
        (entries) => {
          visible = entries.at(-1)?.isIntersecting ?? false
          if (visible) {
            onReach()
          }
        },
        { root: container, rootMargin },
      )
      observer.observe(el)
      if (el.parentElement && typeof ResizeObserver !== 'undefined') {
        resizer = new ResizeObserver(recheck)
        resizer.observe(el.parentElement)
      }
    },
    { immediate: true },
  )

  onBeforeUnmount(() => {
    stop()
    disconnect()
    if (frame) {
      cancelAnimationFrame(frame)
    }
  })

  return { recheck }
}
