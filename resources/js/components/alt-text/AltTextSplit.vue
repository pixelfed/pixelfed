<script setup lang="ts">
import { computed, nextTick, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import AltTextBar from '@/components/alt-text/AltTextBar.vue'
import AltTextHeader from '@/components/alt-text/AltTextHeader.vue'
import AltTextInput from '@/components/alt-text/AltTextInput.vue'
import AltTextNote from '@/components/alt-text/AltTextNote.vue'
import AltTextPager from '@/components/alt-text/AltTextPager.vue'
import AltTextSave from '@/components/alt-text/AltTextSave.vue'
import AltTextWhen from '@/components/alt-text/AltTextWhen.vue'
import AppIcon from '@/components/AppIcon.vue'
import type { AltTextQueue } from '@/composables/useAltText'
import { useAltTextFormat } from '@/composables/useAltTextFormat'
import { useLayout } from '@/composables/useLayout'
import type { AltTextPhoto } from '@/types/altText'

const props = defineProps<{ queue: AltTextQueue; percent: string }>()

const { t } = useI18n()
const { date } = useAltTextFormat()
const { active } = useLayout()
const input = ref<InstanceType<typeof AltTextInput>[]>([])

const stage = computed(() => (active.value === 'dock' ? 'lg:h-[calc(100dvh-12.5rem)]' : 'lg:h-[calc(100dvh-3rem)]'))

function focus() {
  void nextTick(() => input.value[0]?.focus())
}

function pick(photo: AltTextPhoto) {
  props.queue.select(photo)
  focus()
}

async function save(photo: AltTextPhoto) {
  if (await props.queue.save(photo)) {
    await props.queue.advance(photo)
    focus()
  }
}
</script>

<template>
  <div
    class="flex flex-col lg:mx-[min(0px,calc(50%-min(620px,50dvw-5.25rem)))] lg:grid lg:grid-cols-[minmax(0,1fr)_420px] lg:grid-rows-[auto_1fr] lg:items-start lg:gap-x-8 lg:gap-y-1"
  >
    <div class="order-1 lg:order-2">
      <AltTextHeader />
      <div class="mb-4 flex items-center gap-3.5 lg:mb-5">
        <strong
          class="font-display text-[48px] leading-[0.9] font-bold tracking-[-0.055em] tabular-nums lg:text-[76px]"
          data-alt-percent
        >
          {{ percent }}
        </strong>
        <span class="max-w-[10em] text-[15px] leading-[1.3] lg:text-[17px]">
          {{ t('webui.alt_text.missing_label') }}
        </span>
      </div>
      <AltTextBar :counts="queue.counts" thin class="mb-4 lg:mb-5" />
    </div>

    <figure
      v-if="queue.current"
      class="sticky top-[var(--pin-top,0px)] z-10 order-2 -mx-4 flex h-[264px] flex-col items-center justify-center gap-4 bg-tile sm:-mx-6 lg:top-[calc(var(--pin-top,0px)+1.5rem)] lg:order-1 lg:row-span-2 lg:mx-0 lg:mt-4 lg:rounded-tile lg:p-8"
      :class="stage"
    >
      <img
        :key="queue.current.id"
        :src="queue.current.url"
        alt=""
        class="block max-h-full min-h-0 max-w-full object-contain lg:rounded-md"
        data-alt-stage
      />
      <figcaption class="hidden max-w-full shrink-0 lg:block"><AltTextWhen :photo="queue.current" /></figcaption>
    </figure>

    <div class="order-3 flex flex-col pt-3 lg:pt-0">
      <ul class="flex flex-col gap-1.5">
        <li v-for="photo in queue.photos" :key="photo.id" :data-alt-photo="photo.id">
          <div v-if="queue.current?.id === photo.id" class="rounded-[18px] bg-tile p-3">
            <div class="flex gap-3">
              <img :src="photo.preview_url" alt="" class="size-12 shrink-0 rounded-md object-cover" />
              <AltTextInput
                ref="input"
                :photo="photo"
                :queue="queue"
                :rows="4"
                class="min-w-0 flex-1 bg-transparent py-[3px] text-[16px] leading-[1.4]"
                @submit="save(photo)"
              />
            </div>
            <div class="flex items-center justify-between gap-3 pl-[60px]">
              <AltTextNote :photo="photo" :queue="queue" />
              <AltTextSave :photo="photo" :queue="queue" @click="save(photo)">
                {{ queue.saving[photo.id] ? t('webui.alt_text.saving') : t('webui.alt_text.save') }}
              </AltTextSave>
            </div>
          </div>
          <button
            v-else
            type="button"
            class="flex min-h-16 w-full items-center gap-3 rounded-[18px] px-3 py-2 text-left hover:bg-tile"
            :aria-label="
              t(queue.isSaved(photo) ? 'webui.alt_text.edit_label' : 'webui.alt_text.describe', {
                date: date(photo.created_at),
              })
            "
            @click="pick(photo)"
          >
            <img :src="photo.preview_url" alt="" class="size-12 shrink-0 rounded-md bg-tile object-cover" />
            <span class="min-w-0 flex-1 truncate text-[15px]" :class="queue.textOf(photo) ? '' : 'text-mute'">
              {{ queue.textOf(photo) || t('webui.alt_text.placeholder') }}
            </span>
            <AppIcon v-if="queue.isSaved(photo)" name="checkmark" :size="20" class="shrink-0" />
          </button>
        </li>
      </ul>
      <AltTextPager :queue="queue" compact class="pt-5" @turned="focus" />
    </div>
  </div>
</template>
