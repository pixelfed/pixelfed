<script setup lang="ts">
import { computed, ref, watch, watchEffect } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'
import PfRoot from '../components/PfRoot.vue'
import PortfolioPostView from '../components/PortfolioPostView.vue'
import { plainText } from '../emoji'
import { plainTitle, type PortfolioViewModel } from '../model'
import { cachedDetail, feedState, loadDetail, loadMore, store } from '../store'
import MissingPage from './MissingPage.vue'

const { t } = useI18n()
const route = useRoute()

const id = computed(() => String(route.params.id ?? ''))
const gallery = computed(() => {
  const value = route.query.gallery
  return typeof value === 'string' && /^\d+$/.test(value) ? value : null
})
const pending = ref(false)
const detail = computed(() => cachedDetail(id.value, gallery.value))
const state = computed(() => feedState(gallery.value))

const model = computed<PortfolioViewModel>(() => ({
  account: store.boot.account,
  settings: store.boot.settings,
  galleries: store.boot.galleries,
  cover: store.boot.cover,
  urls: store.boot.urls,
  galleryId: gallery.value,
  posts: state.value.posts,
  loading: state.value.loading,
  done: state.value.loaded && state.value.done,
  interactive: true,
}))

watch(
  [id, gallery],
  async ([postId, galleryId]) => {
    if (!feedState(galleryId).loaded) {
      loadMore(galleryId)
    }
    if (cachedDetail(postId, galleryId) === undefined) {
      pending.value = true
      await loadDetail(postId, galleryId)
      pending.value = false
    }
  },
  { immediate: true },
)

watchEffect(() => {
  const post = detail.value?.post
  const caption = post?.caption ? plainText(post.caption, post.emojis).split('\n')[0] : ''
  const name = plainTitle(model.value)
  document.title = `${caption ? caption.slice(0, 70) : t('webui.common.photo')} | ${name}`
})
</script>

<template>
  <PortfolioPostView v-if="detail" :model="model" :detail="detail" />
  <PfRoot v-else-if="pending || detail === undefined" :settings="store.boot.settings">
    <p class="flex min-h-dvh items-center justify-center text-(--pf-mute)" role="status">
      {{ t('webui.common.loading') }}
    </p>
  </PfRoot>
  <MissingPage v-else />
</template>
