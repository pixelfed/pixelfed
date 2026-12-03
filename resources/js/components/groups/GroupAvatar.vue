<script setup lang="ts">
import { computed, ref, watch } from 'vue'

const props = withDefaults(
  defineProps<{
    src?: string | null
    name?: string
    size?: number
  }>(),
  {
    src: null,
    name: '',
    size: 48,
  },
)

const failed = ref(false)

watch(
  () => props.src,
  () => {
    failed.value = false
  },
)

const initial = computed(() => props.name.trim().charAt(0).toUpperCase() || '?')
const box = computed(() => ({
  width: `${props.size}px`,
  height: `${props.size}px`,
  borderRadius: `${Math.round(props.size * 0.28)}px`,
  fontSize: `${Math.round(props.size * 0.42)}px`,
}))
</script>

<template>
  <img
    v-if="src && !failed"
    :src="src"
    alt=""
    :data-hero="`avatar:${encodeURI(src)}`"
    loading="lazy"
    class="block shrink-0 bg-tile object-cover"
    :style="box"
    @error="failed = true"
  />
  <span
    v-else
    aria-hidden="true"
    class="flex shrink-0 items-center justify-center bg-screen font-display font-bold text-ink-soft"
    :style="box"
  >
    {{ initial }}
  </span>
</template>
