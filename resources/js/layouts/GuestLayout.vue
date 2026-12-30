<script setup lang="ts">
import GuestHeader from '@/components/GuestHeader.vue'
</script>

<template>
  <div class="flex min-h-dvh flex-col bg-bg text-ink">
    <GuestHeader />
    <main class="mx-auto flex w-full max-w-[75rem] flex-1 flex-col px-6 pb-16">
      <slot />
    </main>
  </div>
</template>
