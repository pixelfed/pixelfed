<script setup lang="ts">
import { computed } from 'vue'
import { portfolioLinks, type PortfolioLink, type PortfolioViewModel } from '../model'
import { usePortfolioNav } from '../nav'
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

const ICONS: Record<string, PfIconName> = { profile: 'person', website: 'link', cv: 'document', rss: 'rss' }
const CV = { name: 'cv' as const }

const nav = usePortfolioNav()
const links = computed(() => portfolioLinks(props.model))

function href(link: PortfolioLink): string {
  return link.key === 'cv' ? nav.href(CV) : link.href
}

function rel(link: PortfolioLink): string | undefined {
  if (link.key === 'cv') {
    return undefined
  }
  return link.key === 'website' ? 'me noopener' : 'noopener'
}

function open(link: PortfolioLink, event: MouseEvent) {
  if (link.key === 'cv') {
    nav.go(CV, event)
  }
}
</script>

<template>
  <nav v-if="links.length && variant === 'pills'" aria-label="Links" class="flex flex-wrap justify-center gap-2">
    <a
      v-for="(link, index) in links"
      :key="link.key"
      :href="href(link)"
      :rel="rel(link)"
      class="inline-flex h-11 items-center gap-2 rounded-full px-[18px] text-[15px] font-semibold"
      :class="index === 0 ? 'border-[1.5px] border-(--pf-ink)' : 'bg-(--pf-tile) hover:bg-(--pf-line)'"
      :data-portfolio-link="link.key"
      @click="open(link, $event)"
    >
      <PfIcon :name="ICONS[link.key]" :size="18" />
      {{ link.label }}
    </a>
  </nav>

  <nav v-else-if="links.length && variant === 'underline'" aria-label="Links" class="flex flex-wrap gap-x-5 gap-y-1">
    <a
      v-for="link in links"
      :key="link.key"
      :href="href(link)"
      :rel="rel(link)"
      class="inline-flex min-h-11 items-center text-[15px] font-semibold underline underline-offset-4"
      :data-portfolio-link="link.key"
      @click="open(link, $event)"
    >
      {{ link.key === 'profile' ? 'Pixelfed profile' : link.label }}
    </a>
  </nav>

  <nav v-else-if="links.length" aria-label="Links" class="flex flex-col">
    <a
      v-for="link in links"
      :key="link.key"
      :href="href(link)"
      :rel="rel(link)"
      class="pf-mono flex min-h-10 items-center justify-between text-[13px] hover:underline"
      :data-portfolio-link="link.key"
      @click="open(link, $event)"
    >
      {{ link.key === 'profile' ? 'Pixelfed' : link.label }}
      <span aria-hidden="true">{{ link.key === 'cv' ? '→' : '↗' }}</span>
    </a>
  </nav>
</template>
