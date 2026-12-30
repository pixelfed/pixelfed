<script setup lang="ts">
withDefaults(defineProps<{ size?: number; reserved?: boolean }>(), { size: 14, reserved: false })
</script>

<template>
  <span
    aria-hidden="true"
    class="flex shrink-0 items-center justify-center rounded-full leading-none font-extrabold tracking-[-0.04em]"
    :class="reserved ? '' : 'border-[1.5px] border-current'"
    :style="{ width: `${size}px`, height: `${size}px`, fontSize: `${Math.round(size * (reserved ? 0.9 : 0.46))}px` }"
  >
    {{ reserved ? '©' : 'cc' }}
  </span>
</template>
