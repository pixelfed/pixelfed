<script setup lang="ts">
import { nextTick, reactive, ref, watch } from 'vue'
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
import type { AltTextPhoto } from '@/types/altText'

const props = defineProps<{ queue: AltTextQueue; percent: string }>()

const { t } = useI18n()
const { date } = useAltTextFormat()
const expanded = ref<string | null>(null)
const editing = reactive(new Set<string>())
const list = ref<HTMLElement | null>(null)

const isDone = (photo: AltTextPhoto) => props.queue.isSaved(photo) && !editing.has(photo.id)

function focusOn(id: string) {
  void nextTick(() =>
    list.value?.querySelector<HTMLElement>(`[data-alt-input="${id}"]`)?.focus({ preventScroll: true }),
  )
}

function edit(photo: AltTextPhoto) {
  editing.add(photo.id)
  focusOn(photo.id)
}

async function save(photo: AltTextPhoto) {
  if (!(await props.queue.save(photo))) {
    return
  }
  editing.delete(photo.id)
  if (expanded.value === photo.id) {
    expanded.value = null
  }
  const at = props.queue.photos.findIndex((item) => item.id === photo.id)
  const next = props.queue.photos.slice(at + 1).find((item) => !isDone(item))
  if (next) {
    focusOn(next.id)
  }
}

watch(
  () => props.queue.page,
  () => {
    expanded.value = null
    editing.clear()
  },
)

function toTop() {
  void nextTick(() => list.value?.scrollIntoView({ block: 'start' }))
}
</script>

<template>
  <div class="mx-auto flex w-full max-w-[680px] flex-col">
    <AltTextHeader />
    <p
      class="font-display text-[34px] leading-[1.04] font-bold tracking-[-0.04em] text-balance tabular-nums sm:text-[48px]"
      data-alt-percent
    >
      {{ t('webui.alt_text.missing', { percent }) }}
    </p>
    <AltTextBar :counts="queue.counts" class="mt-5" />
    <p class="mt-7 mb-[18px] text-[15px] text-pretty text-ink-soft">{{ t('webui.alt_text.intro') }}</p>

    <ul ref="list" class="scroll-mt-[calc(var(--pin-top,0px)+1rem)] divide-y divide-line border-y border-line">
      <li v-for="photo in queue.photos" :key="photo.id" :data-alt-photo="photo.id">
        <div v-if="isDone(photo)" class="flex items-center gap-3.5 py-3.5" data-alt-done>
          <img :src="photo.preview_url" alt="" class="size-[52px] shrink-0 rounded-md bg-tile object-cover" />
          <div class="min-w-0 flex-1">
            <p class="flex items-center gap-1 text-small font-semibold">
              <AppIcon name="checkmark" :size="15" />
              {{ t('webui.alt_text.saved') }}
            </p>
            <p class="line-clamp-2 text-mute">{{ queue.saved[photo.id] }}</p>
          </div>
          <button
            type="button"
            class="min-h-touch min-w-touch font-semibold text-accent"
            :aria-label="t('webui.alt_text.edit_label', { date: date(photo.created_at) })"
            @click="edit(photo)"
          >
            {{ t('webui.alt_text.edit') }}
          </button>
        </div>

        <div v-else class="flex gap-4 py-5" :class="expanded === photo.id ? 'flex-col' : ''">
          <button
            type="button"
            class="relative flex shrink-0 justify-center overflow-hidden rounded-md bg-tile"
            :class="expanded === photo.id ? 'w-full' : 'size-[104px] sm:size-[148px]'"
            :aria-expanded="expanded === photo.id"
            :aria-label="
              t(expanded === photo.id ? 'webui.alt_text.shrink' : 'webui.alt_text.expand', {
                date: date(photo.created_at),
              })
            "
            data-alt-expand
            @click="expanded = expanded === photo.id ? null : photo.id"
          >
            <img
              :src="expanded === photo.id ? photo.url : photo.preview_url"
              :width="photo.width ?? undefined"
              :height="photo.height ?? undefined"
              alt=""
              :class="
                expanded === photo.id ? 'h-auto max-h-[min(620px,70dvh)] w-auto max-w-full' : 'size-full object-cover'
              "
            />
            <span
              aria-hidden="true"
              class="absolute right-2 bottom-2 flex size-8 items-center justify-center rounded-full bg-black/60 text-white"
            >
              <AppIcon :name="expanded === photo.id ? 'contract-outline' : 'expand-outline'" :size="16" />
            </span>
          </button>
          <div class="flex min-w-0 flex-1 flex-col gap-2.5">
            <AltTextWhen :photo="photo" />
            <AltTextInput
              :photo="photo"
              :queue="queue"
              class="rounded-[14px] bg-tile px-3.5 py-3 text-[16px] leading-[1.4] focus-visible:ring-2 focus-visible:ring-ink sm:text-[15px]"
              @submit="save(photo)"
            />
            <div class="flex min-h-touch items-center justify-between gap-3">
              <AltTextNote :photo="photo" :queue="queue" />
              <AltTextSave :photo="photo" :queue="queue" @click="save(photo)">
                {{ queue.saving[photo.id] ? t('webui.alt_text.saving') : t('webui.alt_text.save') }}
              </AltTextSave>
            </div>
          </div>
        </div>
      </li>
    </ul>
    <AltTextPager :queue="queue" class="pt-5" @turned="toTop" />
  </div>
</template>
