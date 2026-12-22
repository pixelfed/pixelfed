<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import {
  activeGallery,
  coverImage,
  coverPosition,
  displayStatement,
  displayTagline,
  displayTitle,
  type PortfolioViewModel,
} from '../../model'
import { usePortfolioNav } from '../../nav'
import { GAPS } from '../../theme'
import GalleryNav from '../GalleryNav.vue'
import PfText from '../PfText.vue'
import PortfolioFooter from '../PortfolioFooter.vue'
import PortfolioLinks from '../PortfolioLinks.vue'
import PortfolioStatement from '../PortfolioStatement.vue'
import PostFeed from '../PostFeed.vue'
import RowsLayout from '../layouts/RowsLayout.vue'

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
const cover = computed(() => (gallery.value ? null : coverImage(props.model)))
const position = computed(() => (gallery.value ? undefined : coverPosition(props.model)))
const sections = computed(() =>
  gallery.value ? [] : props.model.galleries.filter((item) => (item.posts?.length ?? 0) > 0),
)
const intro = computed(() => (gallery.value ? gallery.value.description : displayTagline(props.model)))
const gap = computed(() => GAPS[props.model.settings.spacing] ?? GAPS.large)
const home = { name: 'home' as const }
</script>

<template>
  <div class="flex min-h-dvh flex-col">
    <header class="mx-auto flex min-h-[72px] w-full max-w-[1280px] flex-wrap items-center justify-between gap-x-4 px-6">
      <a :href="nav.href(home)" class="pf-display py-3 text-[24px] leading-none" @click="nav.go(home, $event)">
        <PfText :text="displayTitle(model)" :emojis="model.account.emojis" />
      </a>
      <GalleryNav :model="model" variant="inline" :all-label="t('webui.portfolio.editorial_template.nav_work')" />
    </header>

    <div v-if="cover" class="h-[44vh] max-h-[560px] min-h-64 w-full bg-(--pf-tile)">
      <img
        :src="cover"
        alt=""
        class="size-full object-cover"
        :style="position ? { objectPosition: position } : undefined"
      />
    </div>

    <section
      class="mx-auto flex w-full max-w-[1280px] flex-wrap items-end gap-x-16 gap-y-6 px-6 pt-12 pb-14 @3xl:pt-16 @3xl:pb-18"
    >
      <h1 class="pf-display flex-[1_1_420px] text-[clamp(52px,9cqw,104px)] leading-[0.95] wrap-anywhere">
        <template v-if="gallery">{{ gallery.title }}</template>
        <PfText v-else :text="displayTitle(model)" :emojis="model.account.emojis" />
      </h1>
      <div class="flex flex-[1_1_360px] flex-col gap-3">
        <p v-if="intro" class="pf-display text-[20px] leading-[1.3] text-pretty @3xl:text-[22px]">
          <PfText :text="intro" :emojis="model.account.emojis" />
        </p>
        <PortfolioStatement
          v-if="displayStatement(model)"
          :text="displayStatement(model) ?? ''"
          :emojis="model.account.emojis"
          :lines="5"
          class="text-[15px] leading-[1.65]"
        />
        <a
          v-if="gallery"
          :href="nav.href(home)"
          class="inline-flex min-h-11 items-center self-start text-[15px] font-semibold underline underline-offset-4"
          @click="nav.go(home, $event)"
        >
          {{ t('webui.portfolio.editorial_template.all_work') }}
        </a>
        <PortfolioLinks v-else :model="model" variant="underline" />
      </div>
    </section>

    <section
      v-for="item in sections"
      :key="item.id"
      class="mx-auto flex w-full max-w-[1280px] flex-col gap-5 px-6 pb-18"
    >
      <div class="flex items-baseline justify-between gap-4 border-t border-(--pf-line) pt-5">
        <h2 class="pf-display text-[30px] leading-tight @3xl:text-[36px]">{{ item.title }}</h2>
        <a
          :href="nav.href({ name: 'gallery', id: item.id })"
          class="inline-flex min-h-11 shrink-0 items-center text-[15px] font-semibold"
          @click="nav.go({ name: 'gallery', id: item.id }, $event)"
        >
          {{ t('webui.portfolio.editorial_template.view_gallery') }}
        </a>
      </div>
      <RowsLayout
        :posts="(item.posts ?? []).slice(0, 4)"
        :gap="gap"
        :gallery="item.id"
        rounded=""
        :max-rows="1"
        fill-last
        captions
      />
    </section>

    <main class="mx-auto flex w-full max-w-[1280px] flex-1 flex-col gap-5 px-6 pb-18">
      <div v-if="sections.length" class="border-t border-(--pf-line) pt-5">
        <h2 class="pf-display text-[30px] leading-tight @3xl:text-[36px]">
          {{ t('webui.portfolio.editorial_template.all_work') }}
        </h2>
      </div>
      <PostFeed :model="model" caption="plain" :slide="slide" @more="emit('more')" @slide="emit('slide', $event)" />
    </main>

    <PortfolioFooter :model="model" padded="mx-auto w-full max-w-[1280px] px-6" />
  </div>
</template>
