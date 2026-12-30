import { computed, nextTick, onBeforeUnmount, ref } from 'vue'

const HOLD_MS = 300
const SLOP = 8
let lists = 0

export function useReorder(moveTo: (from: number, to: number) => void, count: () => number) {
  const list = `reorder-${++lists}`
  const from = ref<number | null>(null)
  const over = ref<number | null>(null)
  const touching = ref(false)

  let timer: ReturnType<typeof setTimeout> | undefined
  let start = { x: 0, y: 0 }
  let grab = { x: 0, y: 0 }
  let source: HTMLElement | null = null
  let ghost: HTMLElement | null = null
  let pending: number | null = null

  function reset() {
    if (timer) {
      clearTimeout(timer)
      timer = undefined
    }
    ghost?.remove()
    ghost = null
    if (source) {
      source.draggable = true
    }
    source = null
    pending = null
    from.value = null
    over.value = null
    touching.value = false
  }

  function element(index: number): HTMLElement | null {
    return document.querySelector<HTMLElement>(`[data-reorder="${list}"][data-reorder-index="${index}"]`)
  }

  function indexAt(x: number, y: number): number | null {
    const target = document.elementFromPoint(x, y)?.closest<HTMLElement>('[data-reorder]')
    if (!target || target.dataset.reorder !== list) {
      return null
    }
    const index = Number(target.dataset.reorderIndex)
    return Number.isInteger(index) ? index : null
  }

  function place(x: number, y: number) {
    if (ghost) {
      ghost.style.transform = `translate(${x - grab.x}px, ${y - grab.y - 12}px) scale(1.08)`
    }
  }

  function lift(target: HTMLElement) {
    const rect = target.getBoundingClientRect()
    grab = { x: start.x - rect.left, y: start.y - rect.top }
    ghost = target.cloneNode(true) as HTMLElement
    ghost.removeAttribute('data-reorder')
    ghost.removeAttribute('data-reorder-index')
    ghost.removeAttribute('id')
    ghost.setAttribute('aria-hidden', 'true')
    Object.assign(ghost.style, {
      position: 'fixed',
      left: '0',
      top: '0',
      width: `${rect.width}px`,
      height: `${rect.height}px`,
      margin: '0',
      pointerEvents: 'none',
      zIndex: '2147483647',
      opacity: '0.92',
      transition: 'none',
      filter: 'drop-shadow(0 10px 18px rgb(0 0 0 / 0.28))',
    })
    place(start.x, start.y)
    document.body.appendChild(ghost)
  }

  function shift(index: number, to: number) {
    if (to < 0 || to >= count() || to === index) {
      return
    }
    moveTo(index, to)
    void nextTick(() => element(to)?.focus())
  }

  function bind(index: number) {
    return {
      draggable: true,
      class: 'select-none [-webkit-touch-callout:none]',
      'data-reorder': list,
      'data-reorder-index': index,
      'aria-keyshortcuts': 'Alt+ArrowLeft Alt+ArrowRight',
      onDragstart(event: DragEvent) {
        if (touching.value) {
          event.preventDefault()
          return
        }
        from.value = index
        if (event.dataTransfer) {
          event.dataTransfer.effectAllowed = 'move'
          event.dataTransfer.setData('text/plain', String(index))
        }
      },
      onDragenter(event: DragEvent) {
        if (from.value === null) {
          return
        }
        event.preventDefault()
        over.value = index
      },
      onDragover(event: DragEvent) {
        if (from.value !== null) {
          event.preventDefault()
        }
      },
      onDrop(event: DragEvent) {
        if (from.value === null) {
          return
        }
        event.preventDefault()
        const origin = from.value
        reset()
        if (origin !== index) {
          moveTo(origin, index)
        }
      },
      onDragend() {
        if (!touching.value) {
          reset()
        }
      },
      onPointerdown(event: PointerEvent) {
        if (event.pointerType === 'mouse' || !event.isPrimary || count() < 2) {
          return
        }
        reset()
        source = event.currentTarget as HTMLElement
        source.draggable = false
        try {
          source.setPointerCapture(event.pointerId)
        } catch {}
        start = { x: event.clientX, y: event.clientY }
        pending = index
        touching.value = true
        timer = setTimeout(() => {
          timer = undefined
          if (pending === null || !source) {
            return
          }
          from.value = pending
          over.value = pending
          lift(source)
          navigator.vibrate?.(10)
        }, HOLD_MS)
      },
      onPointermove(event: PointerEvent) {
        if (event.pointerType === 'mouse' || pending === null) {
          return
        }
        if (from.value === null) {
          if (Math.hypot(event.clientX - start.x, event.clientY - start.y) > SLOP) {
            reset()
          }
          return
        }
        place(event.clientX, event.clientY)
        const target = indexAt(event.clientX, event.clientY)
        if (target !== null) {
          over.value = target
        }
      },
      onPointerup(event: PointerEvent) {
        if (event.pointerType === 'mouse' || pending === null) {
          return
        }
        const origin = from.value
        const target = over.value
        reset()
        if (origin !== null && target !== null && origin !== target) {
          moveTo(origin, target)
        }
      },
      onPointercancel() {
        if (touching.value) {
          reset()
        }
      },
      onTouchmove(event: TouchEvent) {
        if (from.value !== null && touching.value && event.cancelable) {
          event.preventDefault()
        }
      },
      onContextmenu(event: Event) {
        if (touching.value) {
          event.preventDefault()
        }
      },
      onKeydown(event: KeyboardEvent) {
        if (!event.altKey || event.ctrlKey || event.metaKey) {
          return
        }
        const step =
          event.key === 'ArrowLeft' || event.key === 'ArrowUp'
            ? -1
            : event.key === 'ArrowRight' || event.key === 'ArrowDown'
              ? 1
              : 0
        if (step === 0) {
          return
        }
        event.preventDefault()
        shift(index, index + step)
      },
    }
  }

  onBeforeUnmount(reset)

  return {
    from,
    over,
    moving: computed(() => from.value !== null),
    bind,
  }
}
