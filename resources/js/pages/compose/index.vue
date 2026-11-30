<script setup lang="ts">
import { useRouter } from 'vue-router'
import ComposeForm from '@/components/ComposeForm.vue'
import { useLayout } from '@/composables/useLayout'

const router = useRouter()
const { active } = useLayout()

function onDone() {
  router.push({ name: 'home' })
}
</script>

<template>
  <div class="flex flex-col">
    <header v-if="active !== 'dock'" class="flex h-16 items-center">
      <h1 class="font-display text-title">New post</h1>
    </header>
    <ComposeForm variant="page" @done="onDone" />
  </div>
</template>
