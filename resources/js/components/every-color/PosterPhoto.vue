<script setup lang="ts">
import { ref, watch } from 'vue'
import { focusStyle } from '@/lib/focus'
import type { YearReviewPhoto } from '@/types/yearReview'
import { photoSource } from '@/utils/everyColor'

const props = defineProps<{
  photo: YearReviewPhoto | null | undefined
}>()

const failed = ref(false)

watch(
  () => props.photo?.id,
  () => {
    failed.value = false
  },
)
</script>

<template>
  <img
    v-if="photo && !failed"
    :src="photoSource(photo)"
    :alt="photo.description ?? ''"
    class="block size-full object-cover"
    :style="focusStyle(photo)"
    draggable="false"
    @error="failed = true"
  />
</template>
