<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppIcon from '@/components/AppIcon.vue'
import { useAltTextSummary } from '@/composables/useAltText'
import { useAltTextFormat } from '@/composables/useAltTextFormat'
import { usePosterFormat } from '@/composables/usePosterFormat'
import { settingsRoute } from '@/lib/settingsNav'
import { missingShare } from '@/utils/altText'

const { t } = useI18n()
const { count } = usePosterFormat()
const { percent } = useAltTextFormat()
const { data } = useAltTextSummary()

const counts = computed(() => (data.value?.total ? data.value : null))
</script>

<template>
  <RouterLink
    v-if="counts"
    :to="settingsRoute('Alt text')"
    class="flex items-center gap-4 rounded-[18px] border border-line px-[18px] py-4 hover:bg-tile"
    data-alt-card
  >
    <strong class="font-display text-[34px] leading-none font-bold tracking-[-0.04em] tabular-nums">
      {{ percent(missingShare(counts.missing, counts.total), counts.total) }}
    </strong>
    <span class="flex min-w-0 flex-1 flex-col">
      <span class="text-[15px] font-semibold">{{ t('webui.alt_text.card') }}</span>
      <span class="text-small text-mute">
        {{
          counts.missing
            ? t(
                'webui.alt_text.card_text',
                { count: count(counts.missing), total: count(counts.total) },
                counts.missing,
              )
            : t('webui.alt_text.card_done')
        }}
      </span>
    </span>
    <AppIcon name="chevron-forward" :size="18" class="shrink-0 text-mute" />
  </RouterLink>
</template>
