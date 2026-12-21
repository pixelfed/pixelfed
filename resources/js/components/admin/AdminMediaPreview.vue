<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import type { AdminStatusMedia } from '@/types/admin'
import { formatCount } from '@/utils/format'

const props = withDefaults(
  defineProps<{
    media: AdminStatusMedia[]
    sensitive?: boolean
    rounded?: string
    aspect?: string
    controls?: boolean
  }>(),
  {
    sensitive: false,
    rounded: 'rounded-[20px]',
    aspect: 'aspect-[4/3]',
    controls: true,
  },
)

const { t } = useI18n()
const revealed = ref(false)
const first = computed(() => props.media[0] ?? null)
const isVideo = computed(() => first.value?.type === 'video' || first.value?.type === 'gifv')
const hidden = computed(() => props.sensitive && !revealed.value)
const extra = computed(() => {
  const count = props.media.length
  if (count < 2) {
    return ''
  }
  const key = isVideo.value
    ? 'webui.admin.admin_media_preview.item_count'
    : 'webui.admin.admin_media_preview.photo_count'
  return t(key, { count: formatCount(count) }, count)
})

watch(
  () => first.value?.id,
  () => {
    revealed.value = false
  },
)
</script>

<template>
  <div
    v-if="first"
    class="relative w-full overflow-hidden"
    :class="[rounded, aspect, isVideo && first.url ? 'bg-black' : 'bg-screen']"
  >
    <video
      v-if="isVideo && first.url"
      :src="first.url"
      :poster="first.preview_url ?? undefined"
      :controls="controls && !hidden"
      preload="metadata"
      playsinline
      class="size-full object-cover"
      :class="hidden ? 'scale-110 blur-2xl' : ''"
    />
    <img
      v-else-if="first.preview_url || first.url"
      :src="first.preview_url ?? first.url ?? undefined"
      :alt="first.description ?? ''"
      loading="lazy"
      class="size-full object-cover"
      :class="hidden ? 'scale-110 blur-2xl' : ''"
    />
    <span
      v-if="extra"
      class="absolute top-2.5 right-2.5 inline-flex h-6 items-center rounded-full bg-surface px-2.5 text-caption font-semibold text-ink"
    >
      {{ extra }}
    </span>
    <button
      v-if="hidden"
      type="button"
      class="absolute inset-0 flex flex-col items-center justify-center gap-1 text-white"
      @click="revealed = true"
    >
      <span class="text-body font-semibold">{{ t('webui.admin.admin_media_preview.sensitive_media') }}</span>
      <span class="rounded-full bg-black/40 px-3 py-1 text-small font-semibold">{{ t('webui.common.show') }}</span>
    </button>
  </div>
</template>
