<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import {
  activeGallery,
  displayStatement,
  displayTagline,
  displayTitle,
  portfolioLinks,
  type PortfolioLink,
  type PortfolioViewModel,
} from '../../model'
import { usePortfolioNav } from '../../nav'
import GalleryNav from '../GalleryNav.vue'
import PfIcon, { type PfIconName } from '../PfIcon.vue'
import PfText from '../PfText.vue'
import PortfolioFooter from '../PortfolioFooter.vue'
import PortfolioStatement from '../PortfolioStatement.vue'
import PostFeed from '../PostFeed.vue'

const props = defineProps<{
  model: PortfolioViewModel
  slide?: number
}>()

const emit = defineEmits<{
  more: []
  slide: [index: number]
}>()

const { t } = useI18n()
const nav = usePortfolioNav()
const slideshow = ref(false)

const ICONS: Record<string, PfIconName> = { profile: 'person', website: 'link', cv: 'document', rss: 'rss' }
const CV = { name: 'cv' as const }

const LABELS = computed<Record<string, string>>(() => ({ rss: t('webui.portfolio.darkroom_template.rss_feed') }))
const links = computed(() => portfolioLinks(props.model, t))
const gallery = computed(() => activeGallery(props.model))
const intro = computed(() => (gallery.value ? gallery.value.description : displayTagline(props.model)))
const statement = computed(() => displayStatement(props.model))
const home = { name: 'home' as const }

function linkHref(link: PortfolioLink): string {
  return link.key === 'cv' ? nav.href(CV) : link.href
}

function openLink(link: PortfolioLink, event: MouseEvent) {
  if (link.key === 'cv') {
    nav.go(CV, event)
  }
}

const pill = 'inline-flex h-10 items-center justify-center rounded-full bg-(--pf-tile) hover:bg-(--pf-line)'
</script>

<template>
  <div class="flex min-h-dvh flex-col">
    <header class="flex flex-wrap items-center gap-x-6 gap-y-2 px-5 py-2.5">
      <a :href="nav.href(home)" class="pf-display py-2 text-[20px] leading-none" @click="nav.go(home, $event)">
        <PfText :text="displayTitle(model)" :emojis="model.account.emojis" />
      </a>
      <GalleryNav :model="model" variant="inline" :all-label="t('webui.common.all')" class="min-w-0 flex-1" />
      <div class="ml-auto flex items-center gap-2">
        <button
          v-if="model.settings.layout !== 'slideshow' && model.posts.length"
          type="button"
          :aria-pressed="slideshow"
          :class="[pill, 'gap-2 px-4 text-[14px] font-semibold']"
          @click="slideshow = !slideshow"
        >
          <PfIcon name="play" :size="13" />
          {{ t('webui.portfolio.darkroom_template.slideshow') }}
        </button>
        <a
          v-for="link in links"
          :key="link.key"
          :href="linkHref(link)"
          :aria-label="LABELS[link.key] ?? link.label"
          :title="LABELS[link.key] ?? link.label"
          :rel="link.key === 'cv' ? undefined : link.key === 'website' ? 'me noopener' : 'noopener'"
          :class="[pill, 'w-11']"
          :data-portfolio-link="link.key"
          @click="openLink(link, $event)"
        >
          <PfIcon :name="ICONS[link.key]" :size="18" />
        </a>
      </div>
    </header>

    <div v-if="intro || statement" class="flex max-w-[680px] flex-col gap-3 px-5 pt-3 pb-7">
      <p v-if="intro" class="text-[15px] text-pretty text-(--pf-mute)">
        <PfText :text="intro" :emojis="model.account.emojis" />
      </p>
      <PortfolioStatement
        v-if="statement"
        :text="statement"
        :emojis="model.account.emojis"
        :lines="3"
        class="text-[15px] leading-[1.65]"
      />
    </div>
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
