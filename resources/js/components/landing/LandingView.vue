<script setup lang="ts">
import type { Landing } from '@/api/instance'
import LandingFeed from '@/components/landing/LandingFeed.vue'
import LandingGallery from '@/components/landing/LandingGallery.vue'
import LandingServer from '@/components/landing/LandingServer.vue'
import LandingSpotlight from '@/components/landing/LandingSpotlight.vue'

defineProps<{ landing: Landing; ready: boolean }>()
</script>

<template>
  <LandingServer v-if="landing.layout === 'server'" :landing="landing" data-landing-layout="server" />
  <LandingFeed v-else-if="landing.layout === 'feed'" :landing="landing" data-landing-layout="feed" />
  <LandingSpotlight v-else-if="landing.layout === 'spotlight'" :landing="landing" data-landing-layout="spotlight" />
  <LandingGallery v-else :landing="landing" :ready="ready" data-landing-layout="gallery" />
</template>
