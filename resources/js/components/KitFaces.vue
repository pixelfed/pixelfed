<script setup lang="ts">
import { computed } from 'vue'
import Avatar from '@/components/Avatar.vue'
import { formatCount } from '@/utils/format'

const props = withDefaults(
  defineProps<{
    faces: { id?: string; avatar?: string | null; acct?: string | null }[]
    size?: number
    extra?: number
  }>(),
  {
    size: 40,
    extra: 0,
  },
)

const overlap = computed(() => Math.round(props.size / 3))
const bubble = computed(() => ({
  width: `${props.size}px`,
  height: `${props.size}px`,
  marginLeft: `-${overlap.value}px`,
  fontSize: `${Math.max(11, Math.round(props.size / 3))}px`,
  zIndex: props.faces.length + 2,
}))
</script>

<template>
  <span class="flex items-center" data-kit-faces>
    <span
      v-for="(face, index) in faces"
      :key="face.id ?? index"
      class="relative block shrink-0 rounded-full ring-[2.5px] ring-bg"
      :style="{ marginLeft: index === 0 ? '0' : `-${overlap}px`, zIndex: faces.length - index + 1 }"
    >
      <Avatar :src="face.avatar" :name="face.acct ?? ''" :size="size" />
    </span>
    <span
      v-if="extra > 0"
      class="relative flex shrink-0 items-center justify-center rounded-full bg-tile font-bold text-ink-soft ring-[2.5px] ring-bg"
      :style="bubble"
    >
      +{{ formatCount(extra) }}
    </span>
  </span>
</template>
