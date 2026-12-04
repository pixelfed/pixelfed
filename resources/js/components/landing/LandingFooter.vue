<script setup lang="ts">
defineProps<{ domain: string }>()
</script>

<template>
  <footer
    class="mx-auto flex w-full max-w-[75rem] flex-wrap items-center justify-between gap-x-6 gap-y-3 px-6 pt-8 pb-10 text-small text-mute"
  >
    <span>{{ domain }}</span>
    <nav aria-label="Footer" class="flex flex-wrap gap-x-6 gap-y-2">
      <RouterLink :to="{ name: 'about' }">About</RouterLink>
      <a href="/site/help">Help</a>
      <RouterLink :to="{ name: 'terms' }">Terms</RouterLink>
      <RouterLink :to="{ name: 'privacy' }">Privacy</RouterLink>
      <a href="/site/language">Language</a>
    </nav>
  </footer>
</template>
