<script setup lang="ts">
import type { MediaAttachment } from '@/types/pixelfed'
import { markLoaded } from '@/utils/media'

withDefaults(
  defineProps<{
    item: MediaAttachment
    large?: boolean
    fit?: 'cover' | 'contain'
  }>(),
  {
    large: false,
    fit: 'cover',
  },
)
</script>

<template>
  <template v-if="fit === 'contain'">
    <img
      :src="item.preview_url || item.url"
      alt=""
      aria-hidden="true"
      loading="lazy"
      class="absolute inset-0 size-full scale-110 object-cover opacity-60 blur-2xl"
    />
    <img
      :src="large ? item.url || item.preview_url : item.preview_url || item.url"
      :alt="item.description ?? ''"
      :data-hero="`media:${item.id}`"
      loading="lazy"
      decoding="async"
      class="absolute inset-0 size-full object-contain"
      @load="markLoaded"
    />
  </template>
  <img
    v-else
    :src="large ? item.url || item.preview_url : item.preview_url || item.url"
    :alt="item.description ?? ''"
    :data-hero="`media:${item.id}`"
    loading="lazy"
    decoding="async"
    class="absolute inset-0 size-full object-cover"
    @load="markLoaded"
  />
</template>
