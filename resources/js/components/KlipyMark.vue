<script setup lang="ts">
withDefaults(
  defineProps<{
    small?: boolean
    placed?: boolean
  }>(),
  {
    small: false,
    placed: true,
  },
)
</script>

<template>
  <img
    src="/img/klipy/logo-light.svg"
    alt="Powered by KLIPY"
    data-klipy-mark
    draggable="false"
    class="pointer-events-none w-auto select-none"
    :class="[
      small ? 'h-2.5' : 'h-3.5',
      placed ? (small ? 'absolute bottom-1 left-1' : 'absolute bottom-1.5 left-2') : '',
    ]"
  />
</template>
