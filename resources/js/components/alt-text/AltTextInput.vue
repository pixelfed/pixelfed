<script setup lang="ts">
import { nextTick, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useAltTextFormat } from '@/composables/useAltTextFormat'
import type { AltTextQueue } from '@/composables/useAltText'
import { useElementWidth } from '@/composables/useElementWidth'
import { useSiteConfig } from '@/composables/useSiteConfig'
import type { AltTextPhoto } from '@/types/altText'

const props = withDefaults(defineProps<{ photo: AltTextPhoto; queue: AltTextQueue; rows?: number }>(), { rows: 3 })
const emit = defineEmits<{ submit: [] }>()

const { t } = useI18n()
const { date } = useAltTextFormat()
const { limits } = useSiteConfig()
const field = ref<HTMLTextAreaElement | null>(null)
const width = useElementWidth(field)

function grow() {
  const el = field.value
  if (el) {
    el.style.height = 'auto'
    el.style.height = `${el.scrollHeight}px`
  }
}

function onKeydown(event: KeyboardEvent) {
  if (event.key === 'Enter' && (event.metaKey || event.ctrlKey) && !event.isComposing) {
    event.preventDefault()
    emit('submit')
  }
}

onMounted(grow)
watch([() => props.photo.id, () => props.queue.textOf(props.photo), width], () => void nextTick(grow))

defineExpose({ focus: () => field.value?.focus({ preventScroll: true }) })
</script>

<template>
  <textarea
    ref="field"
    :value="queue.textOf(photo)"
    :rows="rows"
    :maxlength="limits.altTextLength"
    :aria-label="t('webui.alt_text.label', { date: date(photo.created_at) })"
    :aria-invalid="photo.id in queue.errors || undefined"
    :aria-describedby="photo.id in queue.errors ? `alt-error-${photo.id}` : undefined"
    :placeholder="t('webui.alt_text.placeholder')"
    class="block w-full resize-none overflow-hidden outline-none placeholder:text-mute"
    :data-alt-input="photo.id"
    @input="queue.type(photo, ($event.target as HTMLTextAreaElement).value)"
    @keydown="onKeydown"
  />
</template>
