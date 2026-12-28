import { inject, onBeforeUnmount, onMounted, provide, reactive, type InjectionKey, type Ref } from 'vue'

export interface PosterStage {
  width: number
  height: number
  tall: boolean
  fonts: number
}

const STAGE: InjectionKey<PosterStage> = Symbol('poster-stage')

const FALLBACK: PosterStage = { width: 1280, height: 800, tall: false, fonts: 0 }

export function providePosterStage(root: Ref<HTMLElement | null>): PosterStage {
  const stage = reactive<PosterStage>({
    width: window.innerWidth,
    height: window.innerHeight,
    tall: window.innerWidth <= window.innerHeight,
    fonts: 0,
  })
  let observer: ResizeObserver | null = null

  function refit() {
    stage.fonts += 1
  }

  function measure() {
    const element = root.value
    if (!element || element.clientWidth === 0 || element.clientHeight === 0) {
      return
    }
    stage.width = element.clientWidth
    stage.height = element.clientHeight
    stage.tall = element.clientWidth <= element.clientHeight
  }

  onMounted(() => {
    measure()
    if (root.value && typeof ResizeObserver !== 'undefined') {
      observer = new ResizeObserver(measure)
      observer.observe(root.value)
    }
    document.fonts?.addEventListener('loadingdone', refit)
  })

  onBeforeUnmount(() => {
    observer?.disconnect()
    document.fonts?.removeEventListener('loadingdone', refit)
  })
  provide(STAGE, stage)

  return stage
}

export function usePosterStage(): PosterStage {
  return inject(STAGE, FALLBACK)
}
