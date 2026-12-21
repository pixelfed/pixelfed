<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import type { PortfolioViewModel } from '../model'
import { usePortfolioNav } from '../nav'
import type { PortfolioTarget } from '../types'

const props = withDefaults(
  defineProps<{
    model: PortfolioViewModel
    variant?: 'tabs' | 'inline' | 'list'
    allLabel?: string
  }>(),
  {
    variant: 'tabs',
    allLabel: undefined,
  },
)

const { t } = useI18n()
const nav = usePortfolioNav()

const items = computed(() => [
  {
    key: 'all',
    label: props.allLabel ?? t('webui.portfolio.gallery_nav.all_work'),
    target: { name: 'home' } as PortfolioTarget,
    active: !props.model.galleryId,
  },
  ...props.model.galleries.map((gallery) => ({
    key: gallery.id,
    label: gallery.title,
    target: { name: 'gallery', id: gallery.id } as PortfolioTarget,
    active: props.model.galleryId === gallery.id,
  })),
])
</script>

<template>
  <nav
    v-if="model.galleries.length"
    :aria-label="t('webui.portfolio.gallery_nav.label')"
    :class="variant === 'list' ? 'flex flex-col' : 'flex flex-wrap'"
  >
    <a
      v-for="item in items"
      :key="item.key"
      :href="nav.href(item.target)"
      :aria-current="item.active ? 'page' : undefined"
      :class="[
        variant === 'tabs'
          ? 'flex h-12 items-center px-3.5 text-[15px]'
          : variant === 'inline'
            ? 'flex min-h-11 items-center px-3 text-[14px]'
            : 'flex min-h-11 items-center justify-between border-t border-(--pf-line) text-[15px] last:border-b',
        item.active ? 'font-semibold text-(--pf-ink)' : 'text-(--pf-mute) hover:text-(--pf-ink)',
        variant === 'tabs' && item.active ? 'shadow-[inset_0_-2px_0_var(--pf-ink)]' : '',
      ]"
      @click="nav.go(item.target, $event)"
    >
      {{ item.label }}
      <span v-if="variant === 'list' && item.active" aria-hidden="true">&#8594;</span>
    </a>
  </nav>
</template>
