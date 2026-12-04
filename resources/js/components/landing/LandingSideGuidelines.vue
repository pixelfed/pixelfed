<script setup lang="ts">
import LandingRules from '@/components/landing/LandingRules.vue'
import type { InstanceRule } from '@/types/pixelfed'

defineProps<{ title: string; rules: InstanceRule[] }>()
</script>

<template>
  <section aria-labelledby="landing-side-guidelines" class="flex flex-col gap-3.5 rounded-[28px] bg-tile p-6">
    <h2 id="landing-side-guidelines" class="text-[19px] leading-tight font-semibold">{{ title }}</h2>
    <LandingRules :rules="rules" />
  </section>
</template>
