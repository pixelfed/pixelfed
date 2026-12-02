<script setup lang="ts">
import { computed } from 'vue'
import { useSiteConfig } from '@/composables/useSiteConfig'

const { config } = useSiteConfig()

const links = computed(() => [
  { name: 'about', label: 'About' },
  { name: 'newsroom', label: 'Newsroom' },
  { name: 'terms', label: 'Terms of use' },
  { name: 'privacy', label: 'Privacy policy' },
  { name: 'communityGuidelines', label: 'Community guidelines' },
  ...(config.value?.show_legal_notice_link ? [{ name: 'legalNotice', label: 'Legal notice' }] : []),
])
</script>

<template>
  <footer class="flex flex-wrap justify-center gap-x-5 gap-y-2 border-t border-line pt-5 text-small text-mute">
    <RouterLink
      v-for="link in links"
      :key="link.name"
      :to="{ name: link.name }"
      class="hover:text-ink"
      exact-active-class="font-semibold text-ink"
    >
      {{ link.label }}
    </RouterLink>
    <a href="/site/help" class="hover:text-ink">Help</a>
    <a href="https://pixelfed.org" rel="noopener" class="hover:text-ink">Powered by Pixelfed</a>
  </footer>
</template>
