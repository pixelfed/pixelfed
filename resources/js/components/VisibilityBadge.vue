<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppIcon from '@/components/AppIcon.vue'
import type { Status } from '@/types/pixelfed'
import { visibilityMeta } from '@/utils/visibility'

const props = defineProps<{
  status: Status
}>()

const { t } = useI18n()
const meta = computed(() => visibilityMeta(props.status.reblog ?? props.status, t))
</script>

<template>
  <span
    v-if="meta"
    class="absolute top-2 left-2 flex size-[26px] items-center justify-center rounded-full bg-black/50 text-white"
    :title="meta.label"
    data-visibility-badge
  >
    <AppIcon :name="meta.icon" :size="15" />
    <span class="sr-only">{{ meta.label }}</span>
  </span>
</template>
