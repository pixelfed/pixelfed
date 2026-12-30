<script setup lang="ts">
import { computed } from 'vue'
import {
  activeGallery,
  displayAvatar,
  displayStatement,
  displayTagline,
  displayTitle,
  type PortfolioViewModel,
} from '../../model'
import GalleryNav from '../GalleryNav.vue'
import PfText from '../PfText.vue'
import PortfolioFooter from '../PortfolioFooter.vue'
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

const gallery = computed(() => activeGallery(props.model))
</script>

<template>
  <div class="flex min-h-dvh flex-col">
    <header
      class="mx-auto flex w-full max-w-[1120px] flex-col items-center gap-3.5 px-6 pt-14 pb-8 text-center @3xl:pt-20"
    >
      <img
        v-if="displayAvatar(model)"
        :src="displayAvatar(model) ?? ''"
        alt=""
        class="size-20 rounded-full bg-(--pf-tile) object-cover"
      />
      <h1 class="pf-display mt-1.5 text-[34px] leading-[1.05] wrap-anywhere @3xl:text-[44px]">
        <PfText :text="displayTitle(model)" :emojis="model.account.emojis" />
      </h1>
      <p v-if="displayTagline(model)" class="max-w-[520px] text-[15px] leading-[1.45] text-pretty text-(--pf-mute)">
        <PfText :text="displayTagline(model)" :emojis="model.account.emojis" />
      </p>
      <PortfolioStatement
        v-if="displayStatement(model)"
        :text="displayStatement(model) ?? ''"
        :emojis="model.account.emojis"
        class="mt-1 w-full max-w-[600px] text-[15px] leading-[1.65]"
      />
      <PortfolioLinks :model="model" variant="pills" class="mt-1.5" />
    </header>

    <div v-if="model.galleries.length" class="mx-auto w-full max-w-[1120px] px-6">
      <GalleryNav :model="model" variant="tabs" class="justify-center border-b border-(--pf-line)" />
    </div>

    <p
      v-if="gallery?.description"
      class="mx-auto w-full max-w-[640px] px-6 pt-8 text-center text-[15px] text-pretty text-(--pf-mute)"
    >
      {{ gallery.description }}
    </p>

    <main class="mx-auto w-full max-w-[1120px] flex-1 px-6 pt-8 pb-16">
      <PostFeed
        :model="model"
        rounded="rounded-md"
        :slide="slide"
        @more="emit('more')"
        @slide="emit('slide', $event)"
      />
    </main>

    <PortfolioFooter :model="model" />
  </div>
</template>
