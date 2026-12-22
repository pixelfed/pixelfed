<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import {
  activeGallery,
  displayAvatar,
  displayBio,
  displayStatement,
  displayTagline,
  displayTitle,
  portfolioLinks,
  type PortfolioViewModel,
} from '../../model'
import { usePortfolioNav } from '../../nav'
import GalleryNav from '../GalleryNav.vue'
import PfText from '../PfText.vue'
import PortfolioLinks from '../PortfolioLinks.vue'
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
const gallery = computed(() => activeGallery(props.model))
const links = computed(() => portfolioLinks(props.model, t))
const home = { name: 'home' as const }

const label = 'pf-mono pb-1.5 text-[11px] tracking-[0.06em] text-(--pf-mute) uppercase'
</script>

<template>
  <div class="flex min-h-dvh flex-col gap-10 p-6 @3xl:flex-row @3xl:items-start @3xl:gap-12 @3xl:p-10">
    <aside class="flex w-full flex-col gap-8 @3xl:w-[280px] @3xl:shrink-0">
      <div class="flex flex-col gap-2.5">
        <img
          v-if="displayAvatar(model)"
          :src="displayAvatar(model) ?? ''"
          alt=""
          class="mb-1 size-12 rounded-full bg-(--pf-tile) object-cover"
        />
        <a :href="nav.href(home)" class="self-start" @click="nav.go(home, $event)">
          <h1 class="pf-display text-[28px] leading-[1.1] wrap-anywhere">
            <PfText :text="displayTitle(model)" :emojis="model.account.emojis" />
          </h1>
        </a>
        <p v-if="displayTagline(model)" class="text-[15px] leading-[1.5] text-pretty">
          <PfText :text="displayTagline(model)" :emojis="model.account.emojis" />
        </p>
        <p v-if="displayBio(model)" class="text-[14px] leading-[1.5] text-pretty text-(--pf-mute)">
          <PfText :text="displayBio(model)" :emojis="model.account.emojis" />
        </p>
        <PortfolioStatement
          v-if="displayStatement(model)"
          :text="displayStatement(model) ?? ''"
          :emojis="model.account.emojis"
          :lines="6"
          class="mt-1 text-[14px] leading-[1.6]"
        />
      </div>

      <div v-if="model.galleries.length" class="flex flex-col">
        <span :class="label">{{ t('webui.portfolio.index_template.galleries') }}</span>
        <GalleryNav :model="model" variant="list" />
      </div>

      <PortfolioLinks v-if="links.length" :model="model" variant="list" />

      <a href="https://pixelfed.org" class="pf-mono self-start text-[11px] text-(--pf-mute) hover:text-(--pf-ink)">
        {{ t('webui.portfolio.index_template.made_with') }}
      </a>
    </aside>

    <main class="flex min-w-0 flex-1 flex-col gap-6">
      <div v-if="gallery" class="flex flex-col gap-1">
        <h2 class="pf-display text-[22px] leading-tight">{{ gallery.title }}</h2>
        <p v-if="gallery.description" class="max-w-[60ch] text-[14px] text-(--pf-mute)">{{ gallery.description }}</p>
      </div>
      <PostFeed :model="model" caption="index" :slide="slide" @more="emit('more')" @slide="emit('slide', $event)" />
    </main>
  </div>
</template>
