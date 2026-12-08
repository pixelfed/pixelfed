<script setup lang="ts">
import { computed, ref } from 'vue'
import { displayTagline, displayTitle, portfolioLinks, activeGallery, type PortfolioViewModel } from '../../model'
import { usePortfolioNav } from '../../nav'
import GalleryNav from '../GalleryNav.vue'
import PfIcon, { type PfIconName } from '../PfIcon.vue'
import PfText from '../PfText.vue'
import PortfolioFooter from '../PortfolioFooter.vue'
import PostFeed from '../PostFeed.vue'

const props = defineProps<{
  model: PortfolioViewModel
  slide?: number
}>()

const emit = defineEmits<{
  more: []
  slide: [index: number]
}>()

const nav = usePortfolioNav()
const slideshow = ref(false)

const ICONS: Record<string, PfIconName> = { profile: 'person', website: 'link', rss: 'rss' }
const LABELS: Record<string, string> = { profile: 'Pixelfed profile', website: 'Website', rss: 'RSS feed' }

const links = computed(() => portfolioLinks(props.model))
const gallery = computed(() => activeGallery(props.model))
const intro = computed(() => (gallery.value ? gallery.value.description : displayTagline(props.model)))
const home = { name: 'home' as const }

const pill = 'inline-flex h-10 items-center justify-center rounded-full bg-(--pf-tile) hover:bg-(--pf-line)'
</script>

<template>
  <div class="flex min-h-dvh flex-col">
    <header class="flex flex-wrap items-center gap-x-6 gap-y-2 px-5 py-2.5">
      <a :href="nav.href(home)" class="pf-display py-2 text-[20px] leading-none" @click="nav.go(home, $event)">
        <PfText :text="displayTitle(model)" :emojis="model.account.emojis" />
      </a>
      <GalleryNav :model="model" variant="inline" all-label="All" class="min-w-0 flex-1" />
      <div class="ml-auto flex items-center gap-2">
        <button
          v-if="model.settings.layout !== 'slideshow' && model.posts.length"
          type="button"
          :aria-pressed="slideshow"
          :class="[pill, 'gap-2 px-4 text-[14px] font-semibold']"
          @click="slideshow = !slideshow"
        >
          <PfIcon name="play" :size="13" />
          Slideshow
        </button>
        <a
          v-for="link in links"
          :key="link.key"
          :href="link.href"
          :aria-label="LABELS[link.key]"
          :rel="link.key === 'website' ? 'me noopener' : 'noopener'"
          :class="[pill, 'w-11']"
        >
          <PfIcon :name="ICONS[link.key]" :size="18" />
        </a>
      </div>
    </header>

    <p v-if="intro" class="max-w-[640px] px-5 pt-3 pb-7 text-[15px] text-pretty text-(--pf-mute)">
      <PfText :text="intro" :emojis="model.account.emojis" />
    </p>
    <div v-else class="h-4" />

    <main class="flex-1 px-1 pb-10">
      <PostFeed
        :model="model"
        :layout="slideshow ? 'slideshow' : null"
        :slide="slide"
        @more="emit('more')"
        @slide="emit('slide', $event)"
      />
    </main>

    <PortfolioFooter :model="model" padded="px-5" />
  </div>
</template>
