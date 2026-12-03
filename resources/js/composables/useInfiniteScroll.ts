import { onBeforeUnmount, watch, type Ref } from 'vue'

export function useInfiniteScroll(
  target: Ref<HTMLElement | null>,
  onReach: () => void,
  rootMargin = '800px',
  root: Ref<HTMLElement | null> | null = null,
) {
  let observer: IntersectionObserver | null = null

  const stop = watch(
    () => [target.value, root?.value ?? null] as const,
    ([el, container]) => {
      observer?.disconnect()
      if (!el) {
        return
      }
      observer = new IntersectionObserver(
        (entries) => {
          if (entries.some((entry) => entry.isIntersecting)) {
            onReach()
          }
        },
        { root: container, rootMargin },
      )
      observer.observe(el)
    },
    { immediate: true },
  )

  onBeforeUnmount(() => {
    stop()
    observer?.disconnect()
  })
}
