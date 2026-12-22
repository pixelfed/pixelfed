<script setup lang="ts">
import { secondaryButton } from '@/utils/form'
import { useI18n } from 'vue-i18n'

defineProps<{
  message?: string
}>()
const { t } = useI18n()

const emit = defineEmits<{
  retry: []
}>()
</script>

<template>
  <div class="flex flex-col items-start gap-3 py-6">
    <p class="text-mute">{{ message ?? t('webui.settings.settings_load_error.message') }}</p>
    <button type="button" :class="secondaryButton" @click="emit('retry')">{{ t('webui.common.try_again') }}</button>
  </div>
</template>
