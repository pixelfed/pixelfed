<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppIcon from '@/components/AppIcon.vue'
import type { AltTextQueue } from '@/composables/useAltText'

const props = withDefaults(defineProps<{ queue: AltTextQueue; compact?: boolean }>(), { compact: false })
const emit = defineEmits<{ turned: [] }>()

const { t } = useI18n()
const last = computed(() => props.queue.page >= props.queue.pages - 1)

async function go(by: number) {
  await props.queue.turn(props.queue.page + by)
  emit('turned')
}
</script>

<template>
  <nav
    v-if="queue.pages > 1"
    :aria-label="t('webui.alt_text.pages')"
    class="flex items-center justify-between gap-3"
    data-alt-pager
  >
    <template v-if="compact">
      <span class="text-mute tabular-nums">
        {{ t('webui.alt_text.page', { page: queue.page + 1, pages: queue.pages }) }}
      </span>
      <span class="flex gap-2">
        <button
          type="button"
          class="flex size-touch items-center justify-center rounded-full bg-tile disabled:text-mute"
          :disabled="queue.page === 0"
          :aria-label="t('webui.alt_text.previous_page')"
          @click="go(-1)"
        >
          <AppIcon name="chevron-back" :size="18" />
        </button>
        <button
          type="button"
          class="flex size-touch items-center justify-center rounded-full disabled:text-mute"
          :class="queue.cleared && !last ? 'bg-primary text-on-primary' : 'bg-tile'"
          :disabled="last"
          :aria-label="t('webui.alt_text.next_page')"
          @click="go(1)"
        >
          <AppIcon name="chevron-forward" :size="18" />
        </button>
      </span>
    </template>
    <template v-else>
      <button
        type="button"
        class="min-h-touch rounded-full bg-tile px-5 font-semibold disabled:text-mute"
        :disabled="queue.page === 0"
        @click="go(-1)"
      >
        {{ t('webui.alt_text.previous') }}
      </button>
      <span class="text-mute tabular-nums">
        {{ t('webui.alt_text.page', { page: queue.page + 1, pages: queue.pages }) }}
      </span>
      <button
        type="button"
        class="min-h-touch rounded-full px-5 font-semibold disabled:text-mute"
        :class="queue.cleared && !last ? 'bg-primary text-on-primary' : 'bg-tile'"
        :disabled="last"
        @click="go(1)"
      >
        {{ t('webui.alt_text.next') }}
      </button>
    </template>
  </nav>
</template>
