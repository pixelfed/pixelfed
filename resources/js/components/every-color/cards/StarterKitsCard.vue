<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import PosterText from '@/components/every-color/PosterText.vue'
import { useCardCopy } from '@/composables/useCardCopy'
import { usePosterFormat } from '@/composables/usePosterFormat'
import { usePosterStage } from '@/composables/usePosterStage'
import type { StarterKitsCard } from '@/types/yearReview'
import { KIT_COLORS } from '@/utils/everyColor'

const props = defineProps<{ card: StarterKitsCard }>()

const { t } = useI18n()
const { count } = usePosterFormat()
const copy = useCardCopy()
const stage = usePosterStage()

const columns = computed(() => {
  const people = props.card.people
  if (stage.tall) {
    return people <= 6 ? 3 : people <= 20 ? 5 : 7
  }
  return people <= 5 ? 6 : people <= 16 ? 8 : 11
})
const people = computed(() => {
  const space = stage.height * (stage.tall ? 0.62 : 0.6) - 82
  const size = (stage.width - (stage.tall ? 40 : 80)) / columns.value
  const rows = Math.max(1, Math.min(stage.tall ? 6 : 4, Math.floor(space / size)))
  return Array.from({ length: Math.min(props.card.people, columns.value * rows) }, (_, index) => ({
    avatar: photoOf(props.card.avatars[index]),
    style: {
      backgroundColor: KIT_COLORS[(index * 7) % KIT_COLORS.length],
      animationDelay: `${(index * 0.022).toFixed(2)}s`,
    },
  }))
})
const text = computed(() => copy.text(props.card))

function photoOf(avatar: string | undefined): string | null {
  return avatar && !/\/avatars\/default\.\w+/.test(avatar) ? avatar : null
}

function drop(event: Event) {
  const image = event.target
  if (image instanceof HTMLElement) {
    image.style.display = 'none'
  }
}
</script>

<template>
  <section class="absolute inset-0 bg-[#cdb6f0] text-black">
    <div
      aria-hidden="true"
      class="absolute inset-x-10 top-[82px] grid gap-2.5 poster-tall:inset-x-5 poster-tall:gap-[7px]"
      :style="{ gridTemplateColumns: `repeat(${columns}, minmax(0, 1fr))` }"
    >
      <span
        v-for="(person, index) in people"
        :key="index"
        class="every-color-pop block aspect-square overflow-hidden rounded-full"
        :style="person.style"
      >
        <img v-if="person.avatar" :src="person.avatar" alt="" class="block size-full object-cover" @error="drop" />
      </span>
    </div>
    <div class="absolute inset-x-10 bottom-7 poster-tall:inset-x-5">
      <PosterText
        :text="t('webui.every_color.cards.starter_kits', { count: count(card.total) }, card.total)"
        :lines="1"
        :tall-lines="2"
        class="text-[min(16cqw,25cqh)] poster-tall:text-[min(26cqw,12cqh)]"
      />
      <p v-if="text" class="poster-copy mt-3.5">{{ text }}</p>
    </div>
  </section>
</template>
