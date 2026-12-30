<script setup lang="ts">
withDefaults(defineProps<{ dark?: boolean; busy?: boolean; disabled?: boolean }>(), {
  dark: false,
  busy: false,
  disabled: false,
})
</script>

<template>
  <button
    type="button"
    class="min-h-14 px-[26px] text-[26px] disabled:cursor-default"
    :class="[dark ? 'bg-black text-white' : 'bg-white text-black', disabled && !busy ? 'opacity-40' : '']"
    :disabled="disabled || busy"
    :aria-busy="busy || undefined"
  >
    <slot />
  </button>
</template>
