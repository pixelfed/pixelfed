<script setup lang="ts">
withDefaults(defineProps<{ size?: number }>(), { size: 22 })
</script>

<template>
  <svg viewBox="0 0 22 22" :width="size" :height="size" aria-hidden="true" class="block shrink-0">
    <path fill="#e32012" d="M2 3h3v13H2z" />
    <path fill="#ffb01f" d="M5 3h3v10H5z" />
    <path fill="#6cc83a" d="M8 3h3v15H8z" />
    <path fill="#1fbdae" d="M11 3h3v11h-3z" />
    <path fill="#2f6bde" d="M14 3h3v16h-3z" />
    <path fill="#ff5f9a" d="M17 3h3v12h-3z" />
  </svg>
</template>
