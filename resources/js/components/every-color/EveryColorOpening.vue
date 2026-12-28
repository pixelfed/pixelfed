<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppIcon from '@/components/AppIcon.vue'
import ColorStripes from '@/components/every-color/ColorStripes.vue'
import PosterText from '@/components/every-color/PosterText.vue'
import { usePosterFormat } from '@/composables/usePosterFormat'
import { usePosterStage } from '@/composables/usePosterStage'
import { appConfig } from '@/lib/config'
import { sampleStripes, spread, vividAll } from '@/utils/everyColor'

export type OpeningView =
  | 'loading'
  | 'start'
  | 'building'
  | 'ready'
  | 'few'
  | 'few_late'
  | 'failed'
  | 'offline'
  | 'busy'
  | 'closed'
  | 'not_open'
  | 'off'

const BLANK = ['#e9e9ec', '#dfdfe3']
const BARS = 160

const props = withDefaults(
  defineProps<{
    view: OpeningView
    year: number
    progress?: number
    stripes?: string[]
    photos?: number
    needed?: number
    builtAt?: string | null
    canUpdate?: boolean
  }>(),
  {
    progress: 0,
    stripes: () => [],
    photos: 0,
    needed: 3,
    builtAt: null,
    canUpdate: false,
  },
)

const emit = defineEmits<{ action: []; update: []; close: [] }>()

const { t } = useI18n()
const { day, percent, count } = usePosterFormat()
const stage = usePosterStage()

const colors = computed(() =>
  props.stripes.length ? vividAll(spread(props.stripes, Math.max(BARS, props.stripes.length))) : sampleStripes(BARS),
)
const lit = computed(() => {
  switch (props.view) {
    case 'ready':
    case 'closed':
    case 'not_open':
    case 'off':
      return 1
    case 'building':
      return props.progress / 100
    case 'few':
    case 'few_late':
      return props.photos / props.needed
    default:
      return 0
  }
})
const bars = computed(() =>
  colors.value.map((color, index) => (index / colors.value.length < lit.value ? color : BLANK[index % 2])),
)
const short = computed(() => ['closed', 'not_open', 'off'].includes(props.view))
const reach = computed(() => {
  if (short.value) {
    return [4, 11]
  }
  return stage.tall ? [22, 40] : [18, 40]
})
const missing = computed(() => Math.max(1, props.needed - props.photos))

const title = computed(() => {
  switch (props.view) {
    case 'loading':
      return ''
    case 'building':
      return percent(Math.round(props.progress))
    case 'few':
      return t('webui.every_color.open.few_title', { count: count(missing.value) }, missing.value)
    case 'few_late':
      return t('webui.every_color.open.few_late_title', { count: count(missing.value) }, missing.value)
    case 'failed':
    case 'offline':
      return t('webui.every_color.open.failed_title')
    case 'busy':
      return t('webui.every_color.open.busy_title')
    case 'closed':
    case 'not_open':
      return t('webui.every_color.open.closed_title')
    case 'off':
      return t('webui.every_color.open.off_title')
    default:
      return t('webui.every_color.question', { year: props.year })
  }
})
const text = computed(() => {
  switch (props.view) {
    case 'loading':
      return ''
    case 'ready':
      return t('webui.every_color.open.ready', { date: day(props.builtAt, false) })
    case 'few':
      return t(
        'webui.every_color.open.few',
        { count: count(props.photos), needed: props.needed, year: props.year },
        props.photos,
      )
    case 'few_late':
      return t('webui.every_color.open.few_late', { needed: props.needed, year: props.year })
    case 'off':
      return t('webui.every_color.open.off', { domain: appConfig.domain })
    default:
      return t(`webui.every_color.open.${props.view}`, { year: props.year })
  }
})
const action = computed(() => {
  switch (props.view) {
    case 'start':
      return t('webui.every_color.open.show_me')
    case 'ready':
      return t('webui.every_color.play')
    case 'few':
    case 'few_late':
      return t('webui.every_color.open.share_photo')
    case 'failed':
    case 'offline':
    case 'busy':
      return t('webui.every_color.open.try_again')
    case 'closed':
    case 'not_open':
    case 'off':
      return t('webui.every_color.open.back', { name: appConfig.name })
    default:
      return ''
  }
})
const question = computed(() => props.view === 'start' || props.view === 'ready')
</script>

<template>
  <main class="absolute inset-0 bg-white text-black" :data-every-color-view="view">
    <ColorStripes
      v-if="view !== 'loading'"
      :key="question ? 'question' : 'other'"
      :colors="bars"
      :low="reach[0]"
      :high="reach[1]"
      :stagger="0.002"
      :animate="question"
      class="absolute inset-0"
    />
    <button
      type="button"
      :aria-label="t('webui.every_color.close')"
      class="absolute top-6 right-6 z-10 flex size-12 items-center justify-center bg-white poster-tall:top-3.5 poster-tall:right-3.5"
      data-every-color-close
      @click="emit('close')"
    >
      <AppIcon name="close" :size="28" />
    </button>
    <div class="absolute inset-x-10 bottom-9 poster-tall:inset-x-5 poster-tall:bottom-6">
      <p v-if="view === 'building'" class="sr-only" role="status">
        {{ t('webui.every_color.open.progress', { percent: percent(Math.round(progress / 10) * 10) }) }}
      </p>
      <PosterText
        :key="view"
        as="h1"
        :text="title"
        :aria-hidden="view === 'building' || undefined"
        :lines="view === 'building' ? 1 : 2"
        :tall-lines="question ? 3 : view === 'building' ? 1 : 2"
        :class="
          view === 'building'
            ? 'text-[min(34cqw,48cqh)] tabular-nums poster-tall:text-[min(56cqw,26cqh)]'
            : question
              ? 'text-[min(17cqw,27cqh)] poster-tall:text-[min(25cqw,13cqh)]'
              : 'text-[min(20cqw,27cqh)] poster-tall:text-[min(27cqw,15cqh)]'
        "
      />
      <div class="mt-[22px] flex min-h-[60px] flex-wrap items-center justify-between gap-x-8 gap-y-5 poster-tall:mt-5">
        <p class="poster-copy max-w-[760px] flex-[1_1_280px]">{{ text }}</p>
        <div v-if="action" class="flex flex-wrap items-center gap-2.5 poster-tall:w-full">
          <button
            v-if="canUpdate"
            type="button"
            class="min-h-[60px] px-2 text-[24px] underline decoration-[3px] underline-offset-[5px] poster-tall:order-2 poster-tall:w-full"
            data-every-color-update
            @click="emit('update')"
          >
            {{ t('webui.every_color.open.update') }}
          </button>
          <button
            type="button"
            class="min-h-[60px] bg-black px-8 text-[30px] text-white poster-tall:w-full"
            data-every-color-action
            @click="emit('action')"
          >
            {{ action }}
          </button>
        </div>
      </div>
    </div>
  </main>
</template>
