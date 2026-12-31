<script setup lang="ts">
import { useMutation, useQuery, useQueryClient } from '@tanstack/vue-query'
import { computed } from 'vue'
import { keys } from '@/api/keys'
import { clearTranslationModels, fetchTranslationUsage } from '@/api/translation'
import AdminSwitchRow from '@/components/admin/AdminSwitchRow.vue'
import { getErrorMessage } from '@/lib/http'
import { formatBytes, pluralize, timeAgo } from '@/utils/format'
import { secondaryButton } from '@/utils/form'

const enabled = defineModel<boolean>('enabled', { required: true })
const source = defineModel<'server' | 'mozilla'>('source', { required: true })

const queryClient = useQueryClient()
const usage = useQuery({ queryKey: keys.adminTranslation(), queryFn: fetchTranslationUsage })
const clear = useMutation({
  mutationFn: clearTranslationModels,
  onSuccess: (data) => queryClient.setQueryData(keys.adminTranslation(), data),
})

const SOURCES: { value: 'server' | 'mozilla'; label: string }[] = [
  { value: 'server', label: 'This server, then Mozilla' },
  { value: 'mozilla', label: 'Mozilla only' },
]

const summary = computed(() => {
  const data = usage.data.value
  if (!data) {
    return ''
  }
  const parts = [pluralize(data.pairs, 'language model', 'language models')]
  if (data.last_used_at) {
    parts.push(`last used ${timeAgo(data.last_used_at)}`)
  }
  return parts.join(' · ')
})
</script>

<template>
  <div class="flex flex-col gap-3 border-t border-line pt-3" data-admin-translation>
    <AdminSwitchRow
      v-model="enabled"
      label="Post translation"
      hint="People can translate posts on their own device"
      class="border-t-0 pt-0"
    />
    <template v-if="enabled">
      <div class="flex flex-col gap-2">
        <span class="font-semibold">Where models come from</span>
        <div role="radiogroup" aria-label="Where models come from" class="flex flex-wrap gap-1.5">
          <button
            v-for="option in SOURCES"
            :key="option.value"
            type="button"
            role="radio"
            :aria-checked="source === option.value"
            class="inline-flex h-9 items-center rounded-full px-4 text-[14px] font-semibold whitespace-nowrap"
            :class="source === option.value ? 'bg-primary text-on-primary' : 'bg-surface hover:bg-hover'"
            @click="source = option.value"
          >
            {{ option.label }}
          </button>
        </div>
        <span class="text-small text-mute">
          {{
            source === 'server'
              ? 'This server downloads each model from Mozilla the first time someone needs it, checks it and keeps it. Readers only talk to this server. If that fails, they download from Mozilla directly.'
              : 'Readers download models from Mozilla directly, so Mozilla sees their address and the languages they translate.'
          }}
        </span>
      </div>
      <div v-if="usage.data.value" class="flex items-center gap-3 rounded-2xl bg-surface px-4 py-3.5">
        <span class="flex min-w-0 flex-1 flex-col gap-0.5">
          <span class="font-semibold">{{ formatBytes(usage.data.value.bytes) }} kept on this server</span>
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
          Clear
        </button>
      </div>
    </template>
  </div>
</template>
