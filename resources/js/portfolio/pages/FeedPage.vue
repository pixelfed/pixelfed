<script setup lang="ts">
import { computed, watch, watchEffect } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import PortfolioView from '../components/PortfolioView.vue'
import { activeGallery, displayTitle, type PortfolioViewModel } from '../model'
import { feedState, loadMore, store } from '../store'
import MissingPage from './MissingPage.vue'

const route = useRoute()
const router = useRouter()

const galleryId = computed(() => (typeof route.params.gallery === 'string' ? route.params.gallery : null))
const known = computed(() => !galleryId.value || store.boot.galleries.some((item) => item.id === galleryId.value))
const state = computed(() => feedState(galleryId.value))
const slide = computed(() => {
  const value = Number(route.query.slide)
  return Number.isInteger(value) && value > 0 ? value - 1 : 0
})

const model = computed<PortfolioViewModel>(() => ({
  account: store.boot.account,
  settings: store.boot.settings,
  galleries: store.boot.galleries,
  cover: store.boot.cover,
  urls: store.boot.urls,
  galleryId: galleryId.value,
  posts: state.value.posts,
  loading: state.value.loading,
  done: state.value.loaded && state.value.done,
  interactive: true,
}))

watch(
  galleryId,
  (id) => {
    if (known.value && !feedState(id).loaded) {
      loadMore(id)
    }
  },
  { immediate: true },
)

watchEffect(() => {
  const gallery = activeGallery(model.value)
  const name = displayTitle(model.value)
  document.title = gallery ? `${gallery.title} | ${name}` : name
})

function onSlide(index: number) {
  const value = index > 0 ? String(index + 1) : undefined
  if (route.query.slide !== value) {
    router.replace({ query: { ...route.query, slide: value } })
  }
}
</script>

<template>
  <PortfolioView v-if="known" :model="model" :slide="slide" @more="loadMore(galleryId)" @slide="onSlide" />
  <MissingPage v-else />
</template>
