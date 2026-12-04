<script setup lang="ts">
import { computed } from 'vue'
import { EMPTY_LANDING } from '@/api/instance'
import GuestHeader from '@/components/GuestHeader.vue'
import LandingView from '@/components/landing/LandingView.vue'
import { useLanding } from '@/composables/useInstance'
import { appConfig } from '@/lib/config'

const landing = useLanding()

const ready = computed(() => landing.isFetched.value)
const data = computed(() => landing.data.value ?? EMPTY_LANDING)
const waiting = computed(() => !ready.value && appConfig.landing !== 'gallery')
</script>

<template>
  <div v-if="waiting" class="min-h-dvh bg-bg text-ink">
    <GuestHeader />
  </div>
  <LandingView v-else :landing="data" :ready="ready" />
</template>
