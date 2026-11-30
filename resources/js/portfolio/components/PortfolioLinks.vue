<script setup lang="ts">
import { computed } from 'vue'
import { portfolioLinks, type PortfolioViewModel } from '../model'
import PfIcon, { type PfIconName } from './PfIcon.vue'

const props = withDefaults(
  defineProps<{
    model: PortfolioViewModel
    variant?: 'pills' | 'underline' | 'list'
  }>(),
  {
    variant: 'pills',
  },
)

const ICONS: Record<string, PfIconName> = { profile: 'person', website: 'link', rss: 'rss' }

const links = computed(() => portfolioLinks(props.model))
</script>

<template>
  <nav v-if="links.length && variant === 'pills'" aria-label="Links" class="flex flex-wrap justify-center gap-2">
    <a
      v-for="(link, index) in links"
      :key="link.key"
      :href="link.href"
      :rel="link.key === 'website' ? 'me noopener' : 'noopener'"
      class="inline-flex h-11 items-center gap-2 rounded-full px-[18px] text-[15px] font-semibold"
      :class="index === 0 ? 'border-[1.5px] border-(--pf-ink)' : 'bg-(--pf-tile) hover:bg-(--pf-line)'"
    >
      <PfIcon :name="ICONS[link.key]" :size="18" />
      {{ link.label }}
    </a>
  </nav>

  <nav v-else-if="links.length && variant === 'underline'" aria-label="Links" class="flex flex-wrap gap-x-5 gap-y-1">
    <a
      v-for="link in links"
      :key="link.key"
      :href="link.href"
      :rel="link.key === 'website' ? 'me noopener' : 'noopener'"
      class="inline-flex min-h-11 items-center text-[15px] font-semibold underline underline-offset-4"
    >
      {{ link.key === 'profile' ? 'Pixelfed profile' : link.label }}
    </a>
  </nav>

  <nav v-else-if="links.length" aria-label="Links" class="flex flex-col">
    <a
      v-for="link in links"
      :key="link.key"
      :href="link.href"
      :rel="link.key === 'website' ? 'me noopener' : 'noopener'"
      class="pf-mono flex min-h-10 items-center justify-between text-[13px] hover:underline"
    >
      {{ link.key === 'profile' ? 'Pixelfed' : link.label }}
      <span aria-hidden="true">&#8599;</span>
    </a>
  </nav>
</template>
