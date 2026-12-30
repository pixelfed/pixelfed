import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useLayout } from '@/composables/useLayout'

const OPEN_DELAY = 500
const CLOSE_DELAY = 150
const PRESS_DELAY = 500
const EDGE = 12
const GAP = 8
const SCROLL_GRACE = 200
const MOVE_SLOP = 10

export function useHoverCard(
  size: { width: number; height: number },
  press: () => boolean = () => true,
  placement: 'below' | 'beside' = 'below',
) {
  const { isCompact } = useLayout()

  const anchor = ref<HTMLElement | null>(null)
  const card = ref<HTMLElement | null>(null)
  const wanted = ref(false)
  const open = ref(false)
  const mode = ref<'pop' | 'sheet'>('pop')
  const position = ref({ left: 0, top: 0, above: false })

  let openedAt = 0
  let openTimer: ReturnType<typeof setTimeout> | undefined
  let closeTimer: ReturnType<typeof setTimeout> | undefined
  let pressTimer: ReturnType<typeof setTimeout> | undefined
  let pressStart: { x: number; y: number } | null = null
  let pressed = false
  let held = false
  let observer: ResizeObserver | null = null

  const popped = computed(() => open.value && mode.value === 'pop')
  const sheet = computed(() => open.value && mode.value === 'sheet')
  const cardStyle = computed(() => ({
    left: `${position.value.left}px`,
    top: `${position.value.top}px`,
    width: `${size.width}px`,
    transform: position.value.above ? 'translateY(-100%)' : undefined,
  }))

  function place() {
    const rect = anchor.value?.getBoundingClientRect()
    if (!rect) {
      return
    }
    if (placement === 'beside') {
      const height = card.value?.offsetHeight ?? size.height
      const after = rect.right + EDGE
      const fits = after + size.width + EDGE <= window.innerWidth
      const centered = rect.top + (rect.height - height) / 2
      position.value = {
        left: fits ? after : Math.max(rect.left - EDGE - size.width, EDGE),
        top: Math.max(Math.min(centered, window.innerHeight - height - EDGE), EDGE),
        above: false,
      }
      return
    }
    const left = Math.min(Math.max(rect.left - 16, EDGE), window.innerWidth - size.width - EDGE)
    const above = window.innerHeight - rect.bottom < size.height + GAP && rect.top > size.height + GAP
    position.value = { left, top: above ? rect.top - GAP : rect.bottom + GAP, above }
  }

  function show(next: 'pop' | 'sheet') {
    clearTimeout(openTimer)
    clearTimeout(closeTimer)
    wanted.value = true
    openedAt = performance.now()
    mode.value = next
    if (next === 'pop') {
      place()
    }
    open.value = true
  }

  function close() {
    clearTimeout(openTimer)
    clearTimeout(closeTimer)
    held = false
    open.value = false
  }

  function toggle() {
    if (open.value && held) {
      close()
      return
    }
    held = true
    show(isCompact.value ? 'sheet' : 'pop')
  }

  function keepOpen() {
    clearTimeout(closeTimer)
  }

  function scheduleClose() {
    if (held) {
      return
    }
    clearTimeout(closeTimer)
    closeTimer = setTimeout(close, CLOSE_DELAY)
  }

  function onEnter(event: PointerEvent) {
    if (event.pointerType !== 'mouse' || isCompact.value) {
      return
    }
    clearTimeout(closeTimer)
    if (!open.value) {
      clearTimeout(openTimer)
      openTimer = setTimeout(() => show('pop'), OPEN_DELAY)
    }
  }

  function onLeave(event: PointerEvent) {
    if (event.pointerType !== 'mouse') {
      return
    }
    clearTimeout(openTimer)
    if (popped.value) {
      scheduleClose()
    }
  }

  function onPressStart(event: PointerEvent) {
    if (event.pointerType === 'mouse' || !isCompact.value || !press()) {
      return
    }
    pressed = false
    pressStart = { x: event.clientX, y: event.clientY }
    clearTimeout(pressTimer)
    pressTimer = setTimeout(() => {
      pressed = true
      show('sheet')
    }, PRESS_DELAY)
  }

  function onPressMove(event: PointerEvent) {
    if (pressStart && Math.hypot(event.clientX - pressStart.x, event.clientY - pressStart.y) > MOVE_SLOP) {
      clearTimeout(pressTimer)
      pressStart = null
    }
  }

  function onPressEnd() {
    clearTimeout(pressTimer)
    pressStart = null
  }

  function onClick(event: MouseEvent, navigate: (event?: MouseEvent) => unknown) {
    if (pressed) {
      event.preventDefault()
      pressed = false
      return
    }
    close()
    navigate(event)
  }

  function onContextMenu(event: Event) {
    if (isCompact.value && press()) {
      event.preventDefault()
    }
  }

  function onKeydown(event: KeyboardEvent) {
    if (event.key === 'Escape') {
      close()
      anchor.value?.focus()
    }
  }

  function onOutside(event: PointerEvent) {
    const target = event.target as Node | null
    if (!target || anchor.value?.contains(target) || card.value?.contains(target)) {
      return
    }
    close()
  }

  function onScroll() {
    if (performance.now() - openedAt > SCROLL_GRACE) {
      close()
    }
  }

  function listen(on: boolean) {
    if (on) {
      document.addEventListener('pointerdown', onOutside, true)
      window.addEventListener('scroll', onScroll, true)
      window.addEventListener('resize', close)
      window.addEventListener('keydown', onKeydown)
      return
    }
    document.removeEventListener('pointerdown', onOutside, true)
    window.removeEventListener('scroll', onScroll, true)
    window.removeEventListener('resize', close)
    window.removeEventListener('keydown', onKeydown)
  }

  watch(popped, (next) => listen(next))

  watch(
    card,
    (el) => {
      observer?.disconnect()
      observer = null
      if (el && placement === 'beside') {
        place()
        observer = new ResizeObserver(place)
        observer.observe(el)
      }
    },
    { flush: 'post' },
  )

  onBeforeUnmount(() => {
    clearTimeout(openTimer)
    clearTimeout(closeTimer)
    clearTimeout(pressTimer)
    observer?.disconnect()
    listen(false)
  })

  return {
    anchor,
    card,
    wanted,
    open,
    popped,
    sheet,
    cardStyle,
    close,
    toggle,
    keepOpen,
    scheduleClose,
    onEnter,
    onLeave,
    onPressStart,
    onPressMove,
    onPressEnd,
    onClick,
    onContextMenu,
  }
}
