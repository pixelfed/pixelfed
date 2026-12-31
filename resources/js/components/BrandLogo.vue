<script setup lang="ts">
import { computed } from 'vue'
import BrandMark from '@/components/BrandMark.vue'
import { useTheme } from '@/composables/useTheme'
import { brand } from '@/lib/brand'

const props = withDefaults(defineProps<{ surface?: 'page' | 'bar' | 'dark' }>(), { surface: 'page' })

const { scheme } = useTheme()

const onDark = computed(() => {
  if (props.surface === 'dark') {
    return true
  }
  return props.surface === 'bar' && brand.bar ? brand.bar[scheme.value] : scheme.value === 'dark'
})
const picture = computed(() => (onDark.value && brand.images.logo_dark ? brand.images.logo_dark : brand.images.logo))
</script>

<template>
  <BrandMark
    :logo="brand.logo"
    :letter="brand.letter"
    :picture="picture"
    :fill="surface === 'dark' ? 'currentColor' : undefined"
    :text="surface === 'dark' ? '#111113' : undefined"
  />
</template>
