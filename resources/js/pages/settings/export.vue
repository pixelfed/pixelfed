<script setup lang="ts">
import { useMutation } from '@tanstack/vue-query'
import { isAxiosError } from 'axios'
import { ref } from 'vue'
import { downloadExport } from '@/api/settings'
import AppIcon from '@/components/AppIcon.vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import SettingsPage from '@/components/Settings/SettingsPage.vue'
import type { ExportType } from '@/types/settings'
import { saveBlob } from '@/utils/download'
import { secondaryButton } from '@/utils/form'

interface ExportItem {
  type: ExportType
  label: string
  hint: string
}

const EXPORTS: ExportItem[] = [
  { type: 'account', label: 'Profile', hint: 'Your profile as an ActivityPub actor.' },
  { type: 'statuses', label: 'Posts', hint: 'Everything you have posted, with captions and media links.' },
  { type: 'following', label: 'Following', hint: 'Accounts you follow.' },
  { type: 'followers', label: 'Followers', hint: 'Accounts that follow you.' },
  { type: 'mutes-blocks', label: 'Muted and blocked', hint: 'Accounts you have muted or blocked.' },
]

const pending = ref<ExportItem | null>(null)
const failure = ref('')
const done = ref<ExportType[]>([])

async function messageFrom(error: unknown): Promise<string> {
  if (isAxiosError(error) && error.response?.status === 429) {
    return 'Too many downloads. Try again later.'
  }
  if (isAxiosError(error) && error.response?.data instanceof Blob) {
    try {
      const data = JSON.parse(await error.response.data.text())
      return data?.errors?.password?.[0] || data?.message || data?.error || 'The download failed.'
    } catch {
      return 'The download failed.'
    }
  }
  return 'The download failed.'
}

const download = useMutation({
  mutationFn: downloadExport,
  onMutate: () => {
    failure.value = ''
  },
  onSuccess: ({ blob, filename }, { type }) => {
    saveBlob(blob, filename)
    done.value = [...new Set([...done.value, type])]
    pending.value = null
  },
  onError: async (error) => {
    failure.value = await messageFrom(error)
  },
})

function isBusy(type: ExportType): boolean {
  return download.isPending.value && download.variables.value?.type === type
}

function ask(item: ExportItem) {
  failure.value = ''
  download.reset()
  pending.value = item
}

function confirmDownload({ password }: { password: string }) {
  if (pending.value) {
    download.mutate({ type: pending.value.type, password })
  }
}
</script>

<template>
  <SettingsPage
    page="Export"
    title="Export"
    description="Download a copy of your data as JSON files. Large accounts can take a moment to prepare."
  >
    <ul class="flex flex-col divide-y divide-line border-y border-line">
      <li v-for="item in EXPORTS" :key="item.type" class="flex min-h-[72px] items-center gap-3 py-2">
        <AppIcon name="document-text-outline" :size="22" class="shrink-0 text-mute" />
        <div class="flex min-w-0 flex-1 flex-col gap-0.5">
          <span class="text-[15px] font-semibold">{{ item.label }}</span>
          <span class="text-caption text-pretty text-mute">{{ item.hint }}</span>
        </div>
        <button
          type="button"
          :class="secondaryButton"
          :disabled="download.isPending.value"
          :aria-label="`Download ${item.label}`"
          @click="ask(item)"
        >
          <AppIcon
            v-if="!isBusy(item.type)"
            :name="done.includes(item.type) ? 'checkmark' : 'download-outline'"
            :size="18"
            class="mr-2"
          />
          {{ isBusy(item.type) ? 'Preparing' : 'Download' }}
        </button>
      </li>
    </ul>
  </SettingsPage>

  <ConfirmModal
    v-if="pending"
    :title="`Download ${pending.label}`"
    body="Enter your password to download this file."
    confirm-label="Download"
    pending-label="Preparing"
    require-password
    :pending="download.isPending.value"
    :error="failure"
    @confirm="confirmDownload"
    @close="pending = null"
  />
</template>
