<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import AdminSwitch from '@/components/admin/AdminSwitch.vue'
import FormField from '@/components/FormField.vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import { useAutospamWords, useDeleteAutospamWord, useSaveAutospamWord } from '@/composables/useAdminTools'
import { getErrorMessage } from '@/lib/http'
import type { AutospamWord } from '@/types/admin'
import { inputClass, secondaryButton, selectClass } from '@/utils/form'

const emit = defineEmits<{ close: [] }>()

const { t } = useI18n()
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
        notice.value = t(
          word.category === 'spam'
            ? 'webui.admin.autospam_words_modal.now_spam'
            : 'webui.admin.autospam_words_modal.now_not_spam',
          { token: word.token },
        )
        token.value = ''
        note.value = ''
      },
      onError: (failure) => (error.value = getErrorMessage(failure, t('webui.admin.autospam_words_modal.add_error'))),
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
      onSuccess: (saved) =>
        (notice.value = t(
          saved.active ? 'webui.admin.autospam_words_modal.word_on' : 'webui.admin.autospam_words_modal.word_off',
          { token: saved.token },
        )),
      onError: (failure) =>
        (error.value = getErrorMessage(failure, t('webui.admin.autospam_words_modal.error_fallback'))),
      onSettled: () => (busyId.value = null),
    },
  )
}

function removeWord(word: AutospamWord) {
  busyId.value = word.id
  remove.mutate(word.id, {
    onSuccess: () => (notice.value = t('webui.admin.autospam_words_modal.word_removed', { token: word.token })),
    onError: (failure) =>
      (error.value = getErrorMessage(failure, t('webui.admin.autospam_words_modal.error_fallback'))),
    onSettled: () => (busyId.value = null),
  })
}
</script>

<template>
  <ModalShell :label="t('webui.admin.autospam_words_modal.title')" panel="w-full max-w-[640px]" @close="emit('close')">
    <div class="flex max-h-full w-full flex-col overflow-hidden rounded-tile bg-surface">
      <header class="flex h-16 shrink-0 items-center justify-between gap-3 border-b border-line pr-3 pl-7">
        <h2 class="truncate font-display text-title-sm">{{ t('webui.admin.autospam_words_modal.title') }}</h2>
        <IconButton icon="close" :label="t('webui.common.close')" @click="emit('close')" />
      </header>
      <div class="flex min-h-0 flex-col gap-4 overflow-y-auto px-7 py-5">
        <p class="m-0 text-small text-mute">
          {{ t('webui.admin.autospam_words_modal.intro') }}
        </p>
        <form class="flex flex-col gap-3 rounded-[20px] bg-tile p-4" @submit.prevent="add">
          <div class="grid grid-cols-1 gap-3 sm:grid-cols-[minmax(0,1fr)_150px_110px]">
            <FormField :label="t('webui.admin.autospam_words_modal.word_label')" for="aw-token">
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
            <FormField :label="t('webui.admin.autospam_words_modal.counts_as')" for="aw-category">
              <select id="aw-category" v-model="category" :class="selectClass" class="bg-surface">
                <option value="spam">{{ t('webui.admin.autospam_words_modal.spam') }}</option>
                <option value="ham">{{ t('webui.admin.autospam_words_modal.not_spam') }}</option>
              </select>
            </FormField>
            <FormField :label="t('webui.admin.autospam_words_modal.weight')" for="aw-weight">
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
          <FormField :label="t('webui.admin.autospam_words_modal.note_optional')" for="aw-note">
            <input id="aw-note" v-model="note" type="text" maxlength="200" :class="inputClass" class="bg-surface" />
          </FormField>
          <div class="flex flex-wrap items-center gap-3">
            <span v-if="error" class="flex-1 text-caption text-like" role="alert">{{ error }}</span>
            <button
              type="submit"
              class="ml-auto h-10 rounded-full bg-ink px-5 text-small font-semibold text-bg disabled:opacity-40"
              :disabled="token.trim().length < 2 || busy"
            >
              {{
                save.isPending.value && !busyId
                  ? t('webui.common.adding')
                  : t('webui.admin.autospam_words_modal.add_word')
              }}
            </button>
          </div>
        </form>
        <p v-if="notice" role="status" class="m-0 rounded-full bg-tile px-4 py-2 text-small font-semibold">
          {{ notice }}
        </p>
        <div role="group" :aria-label="t('webui.admin.autospam_words_modal.filter_label')" class="flex gap-2">
          <button
            v-for="f in [
              { key: 'all', label: t('webui.common.all') },
              { key: 'spam', label: t('webui.admin.autospam_words_modal.spam') },
              { key: 'ham', label: t('webui.admin.autospam_words_modal.not_spam') },
            ] as const"
            :key="f.key"
            type="button"
            :aria-pressed="filter === f.key"
            class="inline-flex h-9 items-center rounded-full px-3.5 text-caption font-semibold"
            :class="filter === f.key ? 'bg-ink text-bg' : 'border border-edge text-ink-soft'"
            @click="filter = f.key"
          >
            {{ f.label }}
          </button>
        </div>
        <div v-if="words.isPending.value" class="flex flex-col gap-2" aria-busy="true">
          <div v-for="n in 3" :key="n" class="h-[52px] rounded-[16px] bg-tile" />
        </div>
        <p v-else-if="!rows.length" class="m-0 text-body text-mute">
          {{ t('webui.admin.autospam_words_modal.empty') }}
        </p>
        <ul v-else class="m-0 flex list-none flex-col p-0" :aria-label="t('webui.admin.autospam_words_modal.title')">
          <li v-for="word in rows" :key="word.id" class="flex items-center gap-3 border-b border-line py-2.5">
            <span class="flex min-w-0 flex-1 flex-col leading-tight" :class="word.active ? '' : 'opacity-50'">
              <span class="truncate font-mono text-[14px] font-semibold">{{ word.token }}</span>
              <span class="truncate text-caption text-mute">
                {{
                  t('webui.admin.autospam_words_modal.category_weight', {
                    category:
                      word.category === 'spam'
                        ? t('webui.admin.autospam_words_modal.spam')
                        : t('webui.admin.autospam_words_modal.not_spam'),
                    weight: word.weight,
                  })
                }}
                <template v-if="word.note">· {{ word.note }}</template>
              </span>
            </span>
            <AdminSwitch
              :checked="word.active"
              :label="t('webui.admin.autospam_words_modal.use_word', { token: word.token })"
              :disabled="busyId !== null"
              @toggle="toggle(word)"
            />
            <button
              type="button"
              class="h-9 shrink-0 rounded-full px-3 text-caption font-semibold text-like disabled:opacity-40"
              :aria-label="t('webui.admin.autospam_words_modal.remove_word', { token: word.token })"
              :disabled="busyId !== null"
              @click="removeWord(word)"
            >
              {{ t('webui.common.remove') }}
            </button>
          </li>
        </ul>
      </div>
      <footer class="flex shrink-0 justify-end border-t border-line px-7 py-3.5">
        <button type="button" :class="secondaryButton" @click="emit('close')">{{ t('webui.common.done') }}</button>
      </footer>
    </div>
  </ModalShell>
</template>
