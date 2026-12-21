<script setup lang="ts">
import { useMutation, useQuery, useQueryClient } from '@tanstack/vue-query'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { keys } from '@/api/keys'
import { clearTranslationModels, fetchTranslationUsage } from '@/api/translation'
import AdminSwitchRow from '@/components/admin/AdminSwitchRow.vue'
import { getErrorMessage } from '@/lib/http'
import { formatBytes, formatCount, timeAgo } from '@/utils/format'
import { secondaryButton } from '@/utils/form'

const enabled = defineModel<boolean>('enabled', { required: true })
const source = defineModel<'server' | 'mozilla'>('source', { required: true })

const { t } = useI18n()
const queryClient = useQueryClient()
const usage = useQuery({ queryKey: keys.adminTranslation(), queryFn: fetchTranslationUsage })
const clear = useMutation({
  mutationFn: clearTranslationModels,
  onSuccess: (data) => queryClient.setQueryData(keys.adminTranslation(), data),
})

const SOURCES = computed<{ value: 'server' | 'mozilla'; label: string }[]>(() => [
  { value: 'server', label: t('webui.admin.settings_translation.source_server') },
  { value: 'mozilla', label: t('webui.admin.settings_translation.source_mozilla') },
])

const summary = computed(() => {
  const data = usage.data.value
  if (!data) {
    return ''
  }
  const parts = [t('webui.admin.settings_translation.models', { count: formatCount(data.pairs) }, data.pairs)]
  if (data.last_used_at) {
    parts.push(t('webui.admin.settings_translation.last_used', { time: timeAgo(data.last_used_at) }))
  }
  return parts.join(' · ')
})
</script>

<template>
  <div class="flex flex-col gap-3 border-t border-line pt-3" data-admin-translation>
    <AdminSwitchRow
      v-model="enabled"
      :label="t('webui.admin.settings_translation.title')"
      :hint="t('webui.admin.settings_translation.hint')"
      class="border-t-0 pt-0"
    />
    <template v-if="enabled">
      <div class="flex flex-col gap-2">
        <span class="font-semibold">{{ t('webui.admin.settings_translation.source_title') }}</span>
        <div
          role="radiogroup"
          :aria-label="t('webui.admin.settings_translation.source_title')"
          class="flex flex-wrap gap-1.5"
        >
          <button
            v-for="option in SOURCES"
            :key="option.value"
            type="button"
            role="radio"
            :aria-checked="source === option.value"
            class="inline-flex h-9 items-center rounded-full px-4 text-[14px] font-semibold whitespace-nowrap"
            :class="source === option.value ? 'bg-ink text-bg' : 'bg-surface hover:bg-hover'"
            @click="source = option.value"
          >
            {{ option.label }}
          </button>
        </div>
        <span class="text-small text-mute">
          {{
            source === 'server'
              ? t('webui.admin.settings_translation.source_server_hint')
              : t('webui.admin.settings_translation.source_mozilla_hint')
          }}
        </span>
      </div>
      <div v-if="usage.data.value" class="flex items-center gap-3 rounded-2xl bg-surface px-4 py-3.5">
        <span class="flex min-w-0 flex-1 flex-col gap-0.5">
          <span class="font-semibold">
            {{ t('webui.admin.settings_translation.kept', { size: formatBytes(usage.data.value.bytes) }) }}
          </span>
          <span class="text-small text-mute">
            {{ clear.error.value ? getErrorMessage(clear.error.value) : summary }}
          </span>
        </span>
        <button
          type="button"
          :class="secondaryButton"
          :disabled="clear.isPending.value || usage.data.value.files === 0"
          @click="clear.mutate()"
        >
          {{ t('webui.common.clear') }}
        </button>
      </div>
    </template>
  </div>
</template>
