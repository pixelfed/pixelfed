<script setup lang="ts">
import { computed } from 'vue'
import type { PortfolioViewModel } from '../model'
import PfRoot from './PfRoot.vue'
import DarkroomTemplate from './templates/DarkroomTemplate.vue'
import EditorialTemplate from './templates/EditorialTemplate.vue'
import GalleryTemplate from './templates/GalleryTemplate.vue'
import IndexTemplate from './templates/IndexTemplate.vue'

const props = withDefaults(
  defineProps<{
    model: PortfolioViewModel
    slide?: number
  }>(),
  {
    slide: 0,
  },
)

const emit = defineEmits<{
  more: []
  slide: [index: number]
}>()

const TEMPLATES = {
  gallery: GalleryTemplate,
  editorial: EditorialTemplate,
  darkroom: DarkroomTemplate,
  index: IndexTemplate,
}

const template = computed(() => TEMPLATES[props.model.settings.template] ?? GalleryTemplate)
</script>

<template>
  <PfRoot :settings="model.settings">
    <component :is="template" :model="model" :slide="slide" @more="emit('more')" @slide="emit('slide', $event)" />
  </PfRoot>
</template>
