<script setup lang="ts">
import { computed, ref } from 'vue'
import AdminSwitch from '@/components/admin/AdminSwitch.vue'
import FormField from '@/components/FormField.vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import { useAutospamWords, useDeleteAutospamWord, useSaveAutospamWord } from '@/composables/useAdminTools'
import { getErrorMessage } from '@/lib/http'
import type { AutospamWord } from '@/types/admin'
import { inputClass, secondaryButton, selectClass } from '@/utils/form'

const emit = defineEmits<{ close: [] }>()

const words = useAutospamWords()
const save = useSaveAutospamWord()
const remove = useDeleteAutospamWord()

const token = ref('')
const category = ref<'spam' | 'ham'>('spam')
const weight = ref(5)
const note = ref('')
const error = ref('')
const notice = ref('')
const busyId = ref<string | null>(null)
const filter = ref<'all' | 'spam' | 'ham'>('all')

const rows = computed(() =>
  (words.data.value?.data ?? []).filter((w) => filter.value === 'all' || w.category === filter.value),
)
const busy = computed(() => save.isPending.value || remove.isPending.value)

function add() {
  if (token.value.trim().length < 2 || busy.value) {
    return
  }
  error.value = ''
  save.mutate(
    {
      id: null,
      input: {
        token: token.value.trim(),
        category: category.value,
        weight: weight.value,
        note: note.value.trim() || null,
        active: true,
      },
    },
    {
      onSuccess: (word) => {
        notice.value = `"${word.token}" now counts as ${word.category === 'spam' ? 'spam' : 'not spam'}.`
        token.value = ''
        note.value = ''
      },
      onError: (failure) => (error.value = getErrorMessage(failure, 'The word could not be added.')),
    },
  )
}

function toggle(word: AutospamWord) {
  busyId.value = word.id
  save.mutate(
    {
      id: word.id,
      input: { token: word.token, category: word.category, weight: word.weight, note: word.note, active: !word.active },
    },
    {
      onSuccess: (saved) => (notice.value = `"${saved.token}" is ${saved.active ? 'on' : 'off'}.`),
      onError: (failure) => (error.value = getErrorMessage(failure, 'That did not work.')),
      onSettled: () => (busyId.value = null),
    },
  )
}

function removeWord(word: AutospamWord) {
  busyId.value = word.id
  remove.mutate(word.id, {
    onSuccess: () => (notice.value = `"${word.token}" is removed.`),
    onError: (failure) => (error.value = getErrorMessage(failure, 'That did not work.')),
    onSettled: () => (busyId.value = null),
  })
}
</script>

<template>
  <ModalShell label="Custom words" panel="w-full max-w-[640px]" @close="emit('close')">
    <div class="flex max-h-full w-full flex-col overflow-hidden rounded-tile bg-surface">
      <header class="flex h-16 shrink-0 items-center justify-between gap-3 border-b border-line pr-3 pl-7">
        <h2 class="truncate font-display text-title-sm">Custom words</h2>
        <IconButton icon="close" label="Close" @click="emit('close')" />
      </header>
      <div class="flex min-h-0 flex-col gap-4 overflow-y-auto px-7 py-5">
        <p class="m-0 text-small text-mute">
          Teach the trained filter words it hasn't seen enough of. Higher weights count for more. Changes apply within a
          minute.
        </p>
        <form class="flex flex-col gap-3 rounded-[20px] bg-tile p-4" @submit.prevent="add">
          <div class="grid grid-cols-1 gap-3 sm:grid-cols-[minmax(0,1fr)_150px_110px]">
            <FormField label="Word or phrase" for="aw-token">
              <input
                id="aw-token"
                v-model="token"
                type="text"
                maxlength="60"
                autocomplete="off"
                spellcheck="false"
                :class="inputClass"
                class="bg-surface"
              />
            </FormField>
            <FormField label="Counts as" for="aw-category">
              <select id="aw-category" v-model="category" :class="selectClass" class="bg-surface">
                <option value="spam">Spam</option>
                <option value="ham">Not spam</option>
              </select>
            </FormField>
            <FormField label="Weight" for="aw-weight">
              <input
                id="aw-weight"
                v-model.number="weight"
                type="number"
                min="1"
                max="100"
                :class="inputClass"
                class="bg-surface"
              />
            </FormField>
          </div>
          <FormField label="Note (optional)" for="aw-note">
            <input id="aw-note" v-model="note" type="text" maxlength="200" :class="inputClass" class="bg-surface" />
          </FormField>
          <div class="flex flex-wrap items-center gap-3">
            <span v-if="error" class="flex-1 text-caption text-like" role="alert">{{ error }}</span>
            <button
              type="submit"
              class="ml-auto h-10 rounded-full bg-primary px-5 text-small font-semibold text-on-primary disabled:opacity-40"
              :disabled="token.trim().length < 2 || busy"
            >
              {{ save.isPending.value && !busyId ? 'Adding' : 'Add word' }}
            </button>
          </div>
        </form>
        <p v-if="notice" role="status" class="m-0 rounded-full bg-tile px-4 py-2 text-small font-semibold">
          {{ notice }}
        </p>
        <div role="group" aria-label="Filter words" class="flex gap-2">
          <button
            v-for="f in [
              { key: 'all', label: 'All' },
              { key: 'spam', label: 'Spam' },
              { key: 'ham', label: 'Not spam' },
            ] as const"
            :key="f.key"
            type="button"
            :aria-pressed="filter === f.key"
            class="inline-flex h-9 items-center rounded-full px-3.5 text-caption font-semibold"
            :class="filter === f.key ? 'bg-primary text-on-primary' : 'border border-edge text-ink-soft'"
            @click="filter = f.key"
          >
            {{ f.label }}
          </button>
        </div>
        <div v-if="words.isPending.value" class="flex flex-col gap-2" aria-busy="true">
          <div v-for="n in 3" :key="n" class="h-[52px] rounded-[16px] bg-tile" />
        </div>
        <p v-else-if="!rows.length" class="m-0 text-body text-mute">No custom words yet.</p>
        <ul v-else class="m-0 flex list-none flex-col p-0" aria-label="Custom words">
          <li v-for="word in rows" :key="word.id" class="flex items-center gap-3 border-b border-line py-2.5">
            <span class="flex min-w-0 flex-1 flex-col leading-tight" :class="word.active ? '' : 'opacity-50'">
              <span class="truncate font-mono text-[14px] font-semibold">{{ word.token }}</span>
              <span class="truncate text-caption text-mute">
                {{ word.category === 'spam' ? 'Spam' : 'Not spam' }} · weight {{ word.weight }}
                <template v-if="word.note">· {{ word.note }}</template>
              </span>
            </span>
            <AdminSwitch
              :checked="word.active"
              :label="`Use ${word.token}`"
              :disabled="busyId !== null"
              @toggle="toggle(word)"
            />
            <button
              type="button"
              class="h-9 shrink-0 rounded-full px-3 text-caption font-semibold text-like disabled:opacity-40"
              :aria-label="`Remove ${word.token}`"
              :disabled="busyId !== null"
              @click="removeWord(word)"
            >
              Remove
            </button>
          </li>
        </ul>
      </div>
      <footer class="flex shrink-0 justify-end border-t border-line px-7 py-3.5">
        <button type="button" :class="secondaryButton" @click="emit('close')">Done</button>
      </footer>
    </div>
  </ModalShell>
</template>
