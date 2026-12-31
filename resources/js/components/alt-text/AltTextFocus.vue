<script setup lang="ts">
import { nextTick, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import AltTextHeader from '@/components/alt-text/AltTextHeader.vue'
import AltTextInput from '@/components/alt-text/AltTextInput.vue'
import AltTextNote from '@/components/alt-text/AltTextNote.vue'
import AltTextPager from '@/components/alt-text/AltTextPager.vue'
import AltTextSave from '@/components/alt-text/AltTextSave.vue'
import AltTextSquares from '@/components/alt-text/AltTextSquares.vue'
import AltTextWhen from '@/components/alt-text/AltTextWhen.vue'
import AppIcon from '@/components/AppIcon.vue'
import type { AltTextQueue } from '@/composables/useAltText'
import { useAltTextFormat } from '@/composables/useAltTextFormat'
import { usePosterFormat } from '@/composables/usePosterFormat'
import type { AltTextPhoto } from '@/types/altText'

const props = defineProps<{ queue: AltTextQueue; percent: string }>()

const { t } = useI18n()
const { count } = usePosterFormat()
const { date } = useAltTextFormat()
const input = ref<InstanceType<typeof AltTextInput> | null>(null)

function focus() {
  void nextTick(() => input.value?.focus())
}

function pick(photo: AltTextPhoto) {
  props.queue.select(photo)
  focus()
}

async function skip(photo: AltTextPhoto) {
  await props.queue.advance(photo)
  focus()
}

async function save(photo: AltTextPhoto) {
  if (await props.queue.save(photo)) {
    await skip(photo)
  }
}
</script>

<template>
  <div class="mx-auto flex w-full max-w-[732px] flex-col">
    <AltTextHeader />
    <div class="flex items-baseline justify-between gap-4">
      <p
        class="font-display text-[40px] leading-none font-bold tracking-[-0.045em] tabular-nums sm:text-[56px]"
        data-alt-percent
      >
        {{ t('webui.alt_text.missing_short', { percent }) }}
      </p>
      <strong class="shrink-0 text-[15px] font-semibold tabular-nums">
        {{ t('webui.alt_text.left', { count: count(queue.counts.missing) }) }}
      </strong>
    </div>
    <AltTextSquares :counts="queue.counts" :photo="queue.current" class="mt-4 mb-5" />

    <template v-if="queue.current">
      <figure
        class="flex h-[min(236px,40dvh)] items-center justify-center overflow-hidden rounded-md bg-tile sm:h-[min(481px,44dvh)]"
      >
        <img
          :key="queue.current.id"
          :src="queue.current.url"
          alt=""
          class="block max-h-full max-w-full object-contain"
          data-alt-stage
        />
      </figure>
      <AltTextWhen :photo="queue.current" class="mt-3.5 mb-2.5" />
      <AltTextInput
        ref="input"
        :photo="queue.current"
        :queue="queue"
        :rows="2"
        class="rounded-2xl bg-tile px-4 py-3.5 text-[17px] leading-[1.45] focus-visible:ring-2 focus-visible:ring-ink"
        @submit="save(queue.current)"
      />
      <div class="mt-3 flex items-center gap-2">
        <span class="min-w-0 flex-1"><AltTextNote :photo="queue.current" :queue="queue" /></span>
        <button
          type="button"
          class="min-h-touch shrink-0 rounded-full bg-tile px-[22px] font-semibold"
          data-alt-skip
          @click="skip(queue.current)"
        >
          {{ t('webui.alt_text.skip') }}
        </button>
        <AltTextSave :photo="queue.current" :queue="queue" @click="save(queue.current)">
          {{ queue.saving[queue.current.id] ? t('webui.alt_text.saving') : t('webui.alt_text.save_next') }}
        </AltTextSave>
      </div>

      <div class="mt-6 grid grid-cols-5 gap-2 border-t border-line pt-5">
        <button
          v-for="photo in queue.photos"
          :key="photo.id"
          type="button"
          class="relative h-14 overflow-hidden rounded-md bg-tile outline-offset-2 sm:h-20"
          :class="queue.current.id === photo.id ? 'outline-[3px] outline-ink outline-solid' : ''"
          :aria-pressed="queue.current.id === photo.id"
          :aria-label="
            t(queue.isSaved(photo) ? 'webui.alt_text.edit_label' : 'webui.alt_text.describe', {
              date: date(photo.created_at),
            })
          "
          :data-alt-photo="photo.id"
          @click="pick(photo)"
        >
          <img :src="photo.preview_url" alt="" class="size-full object-cover" />
          <span
            v-if="queue.isSaved(photo)"
            class="absolute right-1.5 bottom-1.5 flex size-6 items-center justify-center rounded-full bg-primary text-on-primary"
          >
            <AppIcon name="checkmark" :size="14" />
          </span>
        </button>
      </div>
      <AltTextPager :queue="queue" compact class="pt-4" @turned="focus" />
    </template>
  </div>
</template>
