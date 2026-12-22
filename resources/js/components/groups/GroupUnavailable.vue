<script setup lang="ts">
import { isAxiosError } from 'axios'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppIcon from '@/components/AppIcon.vue'
const { t } = useI18n()

const props = withDefaults(
  defineProps<{
    error?: unknown
    title?: string
  }>(),
  {
    title: '',
  },
)

const status = computed(() => (isAxiosError(props.error) ? props.error.response?.status : undefined))
const heading = computed(
  () =>
    props.title ||
    (status.value === 404
      ? t('webui.groups.group_unavailable.not_available_title')
      : t('webui.groups.group_unavailable.error_title')),
)
const text = computed(() =>
  status.value === 404
    ? t('webui.groups.group_unavailable.not_available_text')
    : t('webui.groups.group_unavailable.error_text'),
)
</script>

<template>
  <div class="flex flex-col items-center gap-3 py-20 text-center">
    <AppIcon name="people-outline" :size="36" class="text-mute" />
    <h1 class="font-display text-title">{{ heading }}</h1>
    <p class="max-w-[360px] text-[15px] text-pretty text-mute">{{ text }}</p>
    <RouterLink :to="{ name: 'groups' }" class="mt-2 text-small font-semibold text-accent">
      {{ t('webui.groups.group_unavailable.go_to_groups') }}
    </RouterLink>
  </div>
</template>
