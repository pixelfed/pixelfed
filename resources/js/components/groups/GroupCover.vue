<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { groupTint } from '@/utils/groups'

const props = defineProps<{
  id: string
  src: string | null
}>()

const failed = ref(false)

watch(
  () => props.src,
  () => {
    failed.value = false
  },
)

const tint = computed(() => ({ backgroundImage: groupTint(props.id) }))
</script>

<template>
  <div class="relative overflow-hidden bg-tile" :data-hero="`cover:${id}`">
    <img
      v-if="src && !failed"
      :src="src"
      alt=""
      loading="lazy"
      class="absolute inset-0 size-full object-cover"
      @error="failed = true"
    />
    <div v-else aria-hidden="true" class="absolute inset-0" :style="tint" />
    <slot />
  </div>
</template>
