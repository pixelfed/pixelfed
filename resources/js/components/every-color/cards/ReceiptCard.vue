<script setup lang="ts">
import '@fontsource/vt323/400.css'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import PosterText from '@/components/every-color/PosterText.vue'
import { useCardCopy } from '@/composables/useCardCopy'
import { usePosterStage } from '@/composables/usePosterStage'
import type { ReceiptCard } from '@/types/yearReview'
import { spread, vivid } from '@/utils/everyColor'

const TEETH = Array.from({ length: 21 }, (_, index) => `${100 - index * 5}% ${index % 2 ? 100 : 98}%`)
const EDGE = { clipPath: `polygon(0 0, 100% 0, ${TEETH.join(', ')})` }

const props = defineProps<{ card: ReceiptCard; stripes: string[]; name: string }>()

const { t } = useI18n()
const copy = useCardCopy()
const stage = usePosterStage()

const lines = computed(() => copy.receiptLines(props.card))
const customer = computed(() => t('webui.every_color.receipt.customer', { name: props.name }))
const barcode = computed(() =>
  spread(props.stripes, 80).map((color, index) => ({ flexGrow: 1 + ((index * 7) % 4), backgroundColor: vivid(color) })),
)
</script>

<template>
  <section class="absolute inset-0 overflow-hidden bg-[#ff8fb3] text-black">
    <PosterText
      :text="stage.tall ? t('webui.every_color.receipt.title_line') : t('webui.every_color.receipt.title')"
      :lines="stage.tall ? 1 : 3"
      class="absolute top-[53%] left-10 w-[44cqw] -translate-y-1/2 text-[min(16.8cqw,28cqh)] poster-tall:inset-x-5 poster-tall:top-auto poster-tall:bottom-5 poster-tall:w-auto poster-tall:translate-y-0 poster-tall:text-center poster-tall:text-[min(20cqw,9cqh)]"
    />
    <div
      class="absolute top-0 right-[max(24px,15cqw)] w-[min(410px,36cqw)] poster-tall:inset-x-[8cqw] poster-tall:mx-auto poster-tall:w-auto poster-tall:max-w-[460px]"
    >
      <div
        class="every-color-print bg-white px-[26px] pt-[clamp(68px,10cqh,82px)] pb-10 font-receipt text-[clamp(11px,3.1cqh,26px)] leading-[1.12] font-normal poster-squat:pb-8 poster-squat:text-[clamp(15px,2.75cqh,26px)]"
        :style="EDGE"
      >
        <p class="text-center text-[1.3em] uppercase">{{ t('webui.every_color.receipt.shop') }}</p>
        <div class="@container border-b-[3px] border-dashed border-black pb-[0.4em] text-center">
          <p class="truncate" :style="{ fontSize: `min(1em, ${(240 / customer.length).toFixed(2)}cqw)` }">
            {{ customer }}
          </p>
        </div>
        <dl class="grid gap-1 py-[0.4em]">
          <div v-for="line in lines" :key="line.key" class="flex justify-between gap-3">
            <dt class="min-w-0 truncate">{{ line.label }}</dt>
            <dd class="shrink-0">{{ line.value }}</dd>
          </div>
        </dl>
        <p class="flex justify-between gap-3 border-t-[3px] border-dashed border-black py-[0.35em] text-[1.2em]">
          <span class="uppercase">{{ t('webui.every_color.receipt.total') }}</span>
          <span>{{ t('webui.every_color.receipt.good_year') }}</span>
        </p>
        <div aria-hidden="true" class="flex h-[2.3em]">
          <span v-for="(bar, index) in barcode" :key="index" class="min-w-0 basis-0" :style="bar" />
        </div>
        <p class="pt-[0.4em] text-center">{{ t('webui.every_color.receipt.thanks') }}</p>
      </div>
    </div>
  </section>
</template>
