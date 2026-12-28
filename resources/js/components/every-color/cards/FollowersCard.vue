<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import ColorStripes from '@/components/every-color/ColorStripes.vue'
import PosterText from '@/components/every-color/PosterText.vue'
import { usePosterFormat } from '@/composables/usePosterFormat'
import type { FollowersCard } from '@/types/yearReview'
import { FOLLOWER_COLORS, FOLLOWING_COLORS } from '@/utils/everyColor'

const MAX_STRIPES = 204

const props = defineProps<{ card: FollowersCard }>()

const { t } = useI18n()
const { count } = usePosterFormat()

const people = (total: number, colors: string[]) =>
  Array.from(
    { length: Math.min(total, MAX_STRIPES) },
    (_, index) => colors[(index * index + index * 3) % colors.length],
  )

const halves = computed(() => {
  const both = props.card.followers + props.card.following
  const share = Math.min(0.7, Math.max(0.42, props.card.followers / Math.max(1, both)))
  return [
    {
      key: 'followers',
      total: props.card.followers,
      stripes: people(props.card.followers, FOLLOWER_COLORS),
      box: 'bg-[#ff6a2d] text-black',
      size: 'text-[min(38cqw,60cqh)] poster-tall:text-[min(50cqw,22cqh)]',
      grow: share,
    },
    {
      key: 'following',
      total: props.card.following,
      stripes: people(props.card.following, FOLLOWING_COLORS),
      box: 'bg-[#123aae] text-white',
      size: 'text-[min(20cqw,34cqh)] poster-tall:text-[min(36cqw,16cqh)]',
      grow: 1 - share,
    },
  ].filter((half) => half.total > 0)
})
</script>

<template>
  <section class="absolute inset-0 flex poster-tall:flex-col">
    <div
      v-for="(half, index) in halves"
      :key="half.key"
      class="relative flex min-h-0 min-w-0 basis-0 flex-col justify-end gap-5 px-10 pb-[34px] poster-tall:gap-3 poster-tall:px-5 poster-tall:pb-[22px]"
      :class="half.box"
      :style="{ flexGrow: half.grow }"
    >
      <ColorStripes
        :colors="half.stripes"
        :low="35"
        :high="100"
        :offset="index * 0.9"
        :stagger="0.004"
        animate
        class="absolute inset-x-0 top-0 h-[30%]"
      />
      <PosterText :text="`+${count(half.total)}`" :lines="1" class="every-color-rise" :class="half.size" />
      <p class="poster-copy">{{ t(`webui.every_color.cards.${half.key}`, half.total) }}</p>
    </div>
  </section>
</template>
