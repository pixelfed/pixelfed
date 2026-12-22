<script setup lang="ts">
import { ref } from 'vue'
import SettingsSkeleton from '@/components/Settings/SettingsSkeleton.vue'
import { useInfiniteScroll } from '@/composables/useInfiniteScroll'
import { secondaryButton } from '@/utils/form'
import { useI18n } from 'vue-i18n'

const props = withDefaults(
  defineProps<{
    pending: boolean
    error: boolean
    count: number
    hasMore: boolean
    loadingMore: boolean
    empty: string
    failed?: string
    avatars?: boolean
  }>(),
  {
    avatars: true,
  },
)

const { t } = useI18n()
const emit = defineEmits<{
  more: []
  retry: []
}>()

const sentinel = ref<HTMLElement | null>(null)

useInfiniteScroll(sentinel, () => {
  if (props.hasMore && !props.loadingMore) {
    emit('more')
  }
})
</script>

<template>
  <SettingsSkeleton v-if="pending" :rows="5" :avatars="avatars" />

  <div v-else-if="error" class="flex flex-col items-start gap-3 py-6">
    <p class="text-mute">{{ failed ?? t('webui.settings.settings_list.failed') }}</p>
    <button type="button" :class="secondaryButton" @click="emit('retry')">{{ t('webui.common.try_again') }}</button>
  </div>

  <p v-else-if="count === 0" class="py-6 text-pretty text-mute">{{ empty }}</p>

  <div v-else class="flex flex-col divide-y divide-line border-y border-line">
    <slot />
  </div>

  <div ref="sentinel" class="h-px" />
  <SettingsSkeleton v-if="loadingMore" :rows="2" :avatars="avatars" />
</template>
