<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import AltTextDone from '@/components/alt-text/AltTextDone.vue'
import AltTextFocus from '@/components/alt-text/AltTextFocus.vue'
import AltTextHeader from '@/components/alt-text/AltTextHeader.vue'
import AltTextList from '@/components/alt-text/AltTextList.vue'
import AltTextSplit from '@/components/alt-text/AltTextSplit.vue'
import SettingsLoadError from '@/components/Settings/SettingsLoadError.vue'
import SettingsSkeleton from '@/components/Settings/SettingsSkeleton.vue'
import { useAltTextLayout, useAltTextQueue, useMissingShare } from '@/composables/useAltText'
import { useAltTextFormat } from '@/composables/useAltTextFormat'
import { useLayout } from '@/composables/useLayout'

const VIEWS = { list: AltTextList, split: AltTextSplit, focus: AltTextFocus }

const { t } = useI18n()
const { active } = useLayout()
const layout = useAltTextLayout()
const queue = useAltTextQueue()
const { share, shown } = useMissingShare(queue.counts)
const { percent } = useAltTextFormat()

const spoken = ref('')
const ready = computed(() => !!queue.query.data)

watch(share, (value, before) => {
  if (before) {
    spoken.value = t('webui.alt_text.missing', { percent: percent(value, queue.counts.total) })
  }
})
</script>

<template>
  <section
    :aria-label="t('webui.alt_text.title')"
    data-settings-page
    class="w-full min-w-0 pb-10"
    :class="active === 'dock' ? '' : 'pt-2'"
  >
    <p class="sr-only" role="status">{{ spoken }}</p>
    <div v-if="!ready" class="mx-auto w-full max-w-[680px]">
      <AltTextHeader :switcher="false" />
      <SettingsLoadError
        v-if="queue.query.isError"
        :message="t('webui.alt_text.load_failed')"
        @retry="queue.query.refetch()"
      />
      <SettingsSkeleton v-else :rows="5" />
    </div>
    <AltTextDone v-else-if="queue.counts.missing === 0" :counts="queue.counts" />
    <component :is="VIEWS[layout]" v-else :queue="queue" :percent="percent(shown, queue.counts.total)" />
  </section>
</template>
