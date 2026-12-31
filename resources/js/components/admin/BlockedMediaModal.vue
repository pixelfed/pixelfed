<script setup lang="ts">
import { computed, ref } from 'vue'
import FormField from '@/components/FormField.vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import { useBlockedMedia, useBlockMediaHash, useUnblockMedia } from '@/composables/useAdminTools'
import { getErrorMessage, getValidationErrors } from '@/lib/http'
import type { BlockedMedia } from '@/types/admin'
import { inputClass, secondaryButton, textButton } from '@/utils/form'
import { formatCount, timeAgo } from '@/utils/format'

const emit = defineEmits<{ close: [] }>()

const page = ref(1)
const list = useBlockedMedia(page)
const add = useBlockMediaHash()
const unblock = useUnblockMedia()

const hash = ref('')
const name = ref('')
const note = ref('')
const error = ref('')
const hashError = ref('')
const notice = ref('')
const busyId = ref<string | null>(null)

const rows = computed(() => list.data.value?.data ?? [])
const total = computed(() => list.data.value?.total ?? 0)
const validHash = computed(() => /^[A-Fa-f0-9]{64}$/.test(hash.value.trim()))

function submit() {
  if (!validHash.value || add.isPending.value) {
    return
  }
  error.value = ''
  hashError.value = ''
  add.mutate(
    { hash: hash.value.trim().toLowerCase(), name: name.value.trim() || null, note: note.value.trim() || null },
    {
      onSuccess: () => {
        notice.value = 'Blocked. New uploads of this file will be refused.'
        hash.value = ''
        name.value = ''
        note.value = ''
        page.value = 1
      },
      onError: (failure) => {
        const errors = getValidationErrors(failure)
        hashError.value = errors.hash?.[0] ?? ''
        error.value = hashError.value ? '' : getErrorMessage(failure, 'The image could not be blocked.')
      },
    },
  )
}

function remove(row: BlockedMedia) {
  busyId.value = row.id
  unblock.mutate(row.id, {
    onSuccess: () => (notice.value = 'Unblocked. That file can be uploaded again.'),
    onError: (failure) => (error.value = getErrorMessage(failure, 'That did not work.')),
    onSettled: () => (busyId.value = null),
  })
}

function short(value: string): string {
  return `${value.slice(0, 12)}…${value.slice(-8)}`
}
</script>

<template>
  <ModalShell label="Blocked images" panel="w-full max-w-[640px]" @close="emit('close')">
    <div class="flex max-h-full w-full flex-col overflow-hidden rounded-tile bg-surface">
      <header class="flex h-16 shrink-0 items-center justify-between gap-3 border-b border-line pr-3 pl-7">
        <h2 class="truncate font-display text-title-sm">Blocked images</h2>
        <IconButton icon="close" label="Close" @click="emit('close')" />
      </header>
      <div class="flex min-h-0 flex-col gap-4 overflow-y-auto px-7 py-5">
        <p class="m-0 text-small text-mute">
          Uploads, direct messages and apps refuse files on this list. Matching is by exact file, so an edited or
          resized copy is not caught. Posts already up stay until you remove them.
        </p>
        <form class="flex flex-col gap-3 rounded-[20px] bg-tile p-4" @submit.prevent="submit">
          <FormField label="SHA-256 hash" for="bm-hash" :error="hashError">
            <input
              id="bm-hash"
              v-model="hash"
              type="text"
              maxlength="64"
              autocomplete="off"
              spellcheck="false"
              :class="inputClass"
              class="bg-surface font-mono text-[13px]"
            />
          </FormField>
          <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
            <FormField label="Label (optional)" for="bm-name">
              <input id="bm-name" v-model="name" type="text" maxlength="120" :class="inputClass" class="bg-surface" />
            </FormField>
            <FormField label="Note (only staff see this)" for="bm-note">
              <input id="bm-note" v-model="note" type="text" maxlength="500" :class="inputClass" class="bg-surface" />
            </FormField>
          </div>
          <div class="flex flex-wrap items-center gap-3">
            <span v-if="error" class="flex-1 text-caption text-like" role="alert">{{ error }}</span>
            <button
              type="submit"
              class="ml-auto h-10 rounded-full bg-primary px-5 text-small font-semibold text-on-primary disabled:opacity-40"
              :disabled="!validHash || add.isPending.value"
            >
              {{ add.isPending.value ? 'Blocking' : 'Block' }}
            </button>
          </div>
        </form>
        <p v-if="notice" role="status" class="m-0 rounded-full bg-tile px-4 py-2 text-small font-semibold">
          {{ notice }}
        </p>
        <div v-if="list.isPending.value" class="flex flex-col gap-2" aria-busy="true">
          <div v-for="n in 3" :key="n" class="h-[56px] rounded-[16px] bg-tile" />
        </div>
        <p v-else-if="list.isError.value" class="m-0 text-body text-mute">
          {{ getErrorMessage(list.error.value) }}
          <button type="button" :class="textButton" @click="list.refetch()">Try again</button>
        </p>
        <p v-else-if="!rows.length" class="m-0 text-body text-mute">No images are blocked.</p>
        <template v-else>
          <span class="text-caption font-semibold text-mute">{{ formatCount(total) }} blocked</span>
          <ul class="m-0 flex list-none flex-col p-0" aria-label="Blocked images">
            <li v-for="row in rows" :key="row.id" class="flex items-center gap-3 border-b border-line py-2.5">
              <span class="flex min-w-0 flex-1 flex-col leading-tight">
                <span class="truncate font-semibold">{{ row.name || 'Unlabeled image' }}</span>
                <span class="truncate font-mono text-[12px] text-ink-soft" :title="row.hash">
                  {{ short(row.hash) }}
                </span>
                <span class="truncate text-caption text-mute">
                  {{ timeAgo(row.created_at) }}
                  <template v-if="row.by">by @{{ row.by }}</template>
                  <template v-if="row.note">· {{ row.note }}</template>
                </span>
              </span>
              <button
                type="button"
                class="h-9 shrink-0 rounded-full px-3 text-caption font-semibold text-like disabled:opacity-40"
                :aria-label="`Unblock ${row.name || short(row.hash)}`"
                :disabled="busyId !== null"
                @click="remove(row)"
              >
                Unblock
              </button>
            </li>
          </ul>
          <div v-if="page > 1 || list.data.value?.meta.has_more" class="flex justify-end gap-2">
            <button type="button" :class="secondaryButton" :disabled="page <= 1" @click="page -= 1">Previous</button>
            <button
              type="button"
              :class="secondaryButton"
              :disabled="!list.data.value?.meta.has_more"
              @click="page += 1"
            >
              Next
            </button>
          </div>
        </template>
      </div>
      <footer class="flex shrink-0 justify-end border-t border-line px-7 py-3.5">
        <button type="button" :class="secondaryButton" @click="emit('close')">Done</button>
      </footer>
    </div>
  </ModalShell>
</template>
