<script setup lang="ts">
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { VISIBILITIES, type Visibility } from '@/api/compose'
import PosterButton from '@/components/every-color/PosterButton.vue'
import PosterText from '@/components/every-color/PosterText.vue'
import { useCardImages } from '@/composables/useCardImages'
import { useSetPost } from '@/composables/useCardShare'
import { usePosterStage } from '@/composables/usePosterStage'
import { useSession } from '@/composables/useSession'
import { useSiteConfig } from '@/composables/useSiteConfig'
import { FEED_IMAGE } from '@/lib/everyColorImage'
import type { YearReviewCard } from '@/types/yearReview'
import { defaultPicks } from '@/utils/everyColor'

const props = defineProps<{ cards: YearReviewCard[]; year: number }>()
const emit = defineEmits<{ busy: [value: boolean] }>()

const { t } = useI18n()
const stage = usePosterStage()
const images = useCardImages()
const { user } = useSession()
const { limits, isLoading } = useSiteConfig()
const { step, uploading, error, status, post } = useSetPost()

const caption = ref(t('webui.every_color.feed.caption', { year: props.year }))
const visibility = ref<Visibility>(user.value?.locked ? 'private' : 'public')
const chosen = ref<number[] | null>(null)
const previews = reactive<Record<string, string>>({})

const limit = computed(() => Math.min(limits.value.albumLimit, props.cards.length))
const picks = computed(() => chosen.value ?? (isLoading.value ? [] : defaultPicks(props.cards.length, limit.value)))
const full = computed(() => picks.value.length >= limit.value)
const locked = computed(() => step.value !== 'idle')

const summary = computed(() => {
  const picked = picks.value.length
  if (picked === props.cards.length) {
    return t('webui.every_color.feed.all', { count: picked }, picked)
  }
  return full.value
    ? t('webui.every_color.feed.full', { count: picked })
    : t('webui.every_color.feed.picked', { count: picked, limit: limit.value }, picked)
})

const action = computed(() => {
  if (step.value === 'done') {
    return t('webui.every_color.share.posted')
  }
  return step.value === 'busy'
    ? t('webui.every_color.feed.posting', { number: uploading.value, total: picks.value.length })
    : t('webui.every_color.feed.post')
})

const grid = computed(() => {
  const columns = stage.tall ? 4 : 5
  const rows = Math.ceil(props.cards.length / columns)
  const gap = stage.tall ? 8 : 12
  const wide = stage.tall ? (stage.width - 40 - gap * (columns - 1)) / columns : (stage.width - 560) / columns
  const high = ((stage.height - (stage.tall ? 376 : 124) - gap * (rows - 1)) / rows) * 0.8
  const width = Math.floor(Math.max(44, Math.min(stage.tall ? 180 : 150, wide, high)))
  return { gridTemplateColumns: `repeat(${columns}, ${width}px)`, gap: `${gap}px` }
})

function toggle(index: number) {
  if (locked.value) {
    return
  }
  const now = picks.value
  if (now.includes(index)) {
    chosen.value = now.filter((item) => item !== index)
  } else if (!full.value) {
    chosen.value = [...now, index].toSorted((a, b) => a - b)
  }
}

function send() {
  void post(
    picks.value.map((index) => props.cards[index]),
    caption.value,
    visibility.value,
  )
}

watch(step, (value) => emit('busy', value === 'busy'))

onMounted(async () => {
  const order = [...defaultPicks(props.cards.length, 4), ...props.cards.keys()]
  for (const index of new Set(order)) {
    const card = props.cards[index]
    try {
      previews[card.type] = (await images.make(card, FEED_IMAGE)).url
    } catch {
      continue
    }
  }
})
</script>

<template>
  <div
    class="absolute inset-0 flex items-center-safe justify-center gap-14 overflow-y-auto px-12 pt-[72px] pb-7 poster-tall:flex-col poster-tall:items-center poster-tall:justify-start poster-tall:gap-4 poster-tall:px-5 poster-tall:pt-[64px] poster-tall:pb-5"
  >
    <div class="grid shrink-0" :style="grid">
      <button
        v-for="(card, index) in cards"
        :key="card.type"
        type="button"
        :aria-label="t('webui.every_color.feed.card', { number: index + 1, title: images.title(card) })"
        :aria-pressed="picks.includes(index)"
        :aria-disabled="locked || (full && !picks.includes(index)) || undefined"
        class="relative aspect-[4/5] overflow-hidden bg-white"
        :data-every-color-pick="card.type"
        @click="toggle(index)"
      >
        <img
          v-if="previews[card.type]"
          :src="previews[card.type]"
          alt=""
          class="size-full"
          :class="picks.includes(index) ? '' : full ? 'opacity-[0.28]' : 'opacity-45'"
        />
        <span
          v-if="picks.includes(index)"
          aria-hidden="true"
          class="absolute right-0 bottom-0 h-[30px] min-w-[30px] bg-black px-1 text-[24px] leading-[30px] text-white"
        >
          {{ picks.indexOf(index) + 1 }}
        </span>
      </button>
    </div>
    <div
      class="flex min-w-0 flex-[0_1_400px] flex-col items-stretch gap-3.5 poster-tall:w-full poster-tall:flex-none poster-tall:gap-2.5"
    >
      <PosterText
        v-if="!stage.tall && stage.height > 520"
        :text="t('webui.every_color.feed.heading')"
        class="mb-2 text-[min(10.4cqw,24cqh)]"
      />
      <p class="text-[24px] leading-[1.1]" role="status" data-every-color-count>{{ summary }}</p>
      <textarea
        v-model="caption"
        rows="2"
        :aria-label="t('webui.every_color.feed.caption_label')"
        :maxlength="limits.captionLength"
        :disabled="locked"
        class="w-full resize-none bg-white px-3.5 py-3 text-[26px] leading-[1.12] text-black outline-none select-text focus-visible:ring-4 focus-visible:ring-black disabled:opacity-60"
        data-every-color-caption
      />
      <div class="flex gap-2.5">
        <select
          v-model="visibility"
          :aria-label="t('webui.every_color.feed.visibility')"
          :disabled="locked"
          class="min-h-14 min-w-0 flex-1 bg-white px-3.5 text-[26px] text-black disabled:opacity-60"
          data-every-color-visibility
        >
          <option v-for="item in VISIBILITIES" :key="item.value" :value="item.value">
            {{ t(`webui.every_color.feed.${item.value}`) }}
          </option>
        </select>
        <PosterButton
          dark
          class="flex-1"
          :busy="step === 'busy'"
          :disabled="step === 'done' || picks.length === 0"
          data-every-color-post-feed
          @click="send"
        >
          {{ action }}
        </PosterButton>
      </div>
      <p v-if="error" role="alert" class="text-[22px] leading-[1.15]">{{ error }}</p>
      <RouterLink
        v-else-if="status"
        :to="{ name: 'post', params: { username: status.account.acct, id: status.id } }"
        class="poster-link self-start"
        data-every-color-see
      >
        {{ t('webui.every_color.feed.see') }}
      </RouterLink>
    </div>
  </div>
</template>
