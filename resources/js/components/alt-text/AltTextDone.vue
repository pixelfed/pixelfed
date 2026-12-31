<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { fetchMediaSettings, updateMediaSettings } from '@/api/settings'
import AltTextHeader from '@/components/alt-text/AltTextHeader.vue'
import SwitchRow from '@/components/SwitchRow.vue'
import { usePosterFormat } from '@/composables/usePosterFormat'
import { useSettingsResource } from '@/composables/useSettings'
import { settingsRoute } from '@/lib/settingsNav'
import type { AltTextCounts } from '@/types/altText'
import { primaryButton } from '@/utils/form'

defineProps<{ counts: AltTextCounts }>()

const { t } = useI18n()
const { count } = usePosterFormat()
const media = useSettingsResource({ section: 'media', fetch: fetchMediaSettings, update: updateMediaSettings })
const required = computed(() => media.data.value?.media_descriptions)
</script>

<template>
  <div class="mx-auto flex w-full max-w-[680px] flex-col" data-alt-finished>
    <AltTextHeader :switcher="false" />
    <p
      role="status"
      class="font-display text-[34px] leading-[1.04] font-bold tracking-[-0.04em] text-balance sm:text-[48px]"
    >
      {{ counts.total ? t('webui.alt_text.done') : t('webui.alt_text.none') }}
    </p>
    <template v-if="counts.total">
      <div aria-hidden="true" class="mt-5 h-3 rounded-full bg-primary" />
      <p class="mt-3.5 text-[15px] text-ink-soft">
        {{ t('webui.alt_text.done_text', { count: count(counts.total) }, counts.total) }}
      </p>
      <div v-if="required !== undefined" class="mt-8 border-y border-line">
        <SwitchRow
          :model-value="required"
          :label="t('webui.alt_text.require')"
          :hint="t('webui.alt_text.require_hint')"
          @update:model-value="(value) => media.save({ media_descriptions: value })"
        />
      </div>
    </template>
    <RouterLink :to="settingsRoute('Accessibility')" :class="primaryButton" class="mt-7 self-start">
      {{ t('webui.alt_text.back') }}
    </RouterLink>
  </div>
</template>
