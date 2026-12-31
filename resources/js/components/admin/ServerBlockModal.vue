<script setup lang="ts">
import { computed, ref } from 'vue'
import FormField from '@/components/FormField.vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import { useRestrictServer } from '@/composables/useAdminFederation'
import { getErrorMessage } from '@/lib/http'
import type { ServerDetail } from '@/types/admin'
import { inputClass, primaryButton, secondaryButton, textareaClass } from '@/utils/form'

const props = withDefaults(
  defineProps<{
    domain?: string
  }>(),
  {
    domain: '',
  },
)

const emit = defineEmits<{
  close: []
  saved: [server: ServerDetail]
}>()

const save = useRestrictServer()

const domain = ref(props.domain)
const level = ref<'block' | 'limit'>('block')
const unlisted = ref(true)
const sensitive = ref(false)
const notes = ref('')
const error = ref('')

const cleanDomain = computed(() =>
  domain.value
    .trim()
    .toLowerCase()
    .replace(/^[a-z]+:\/\//, '')
    .split('/')[0]
    .replace(/^\*\./, ''),
)
const domainValid = computed(() => /^[a-z0-9-]+(\.[a-z0-9-]+)+$/.test(cleanDomain.value))
const ready = computed(() => domainValid.value && (level.value === 'block' || unlisted.value || sensitive.value))

const LEVELS = [
  {
    key: 'block' as const,
    label: 'Block',
    hint: 'Nothing is sent there or accepted from there, and its people and posts are hidden here.',
  },
  {
    key: 'limit' as const,
    label: 'Limit',
    hint: 'Keep federating, with the limits you pick below.',
  },
]

function submit() {
  if (!ready.value || save.isPending.value) {
    return
  }
  error.value = ''
  save.mutate(
    {
      domain: cleanDomain.value,
      blocked: level.value === 'block',
      unlisted: level.value === 'limit' && unlisted.value,
      sensitive: level.value === 'limit' && sensitive.value,
      notes: notes.value.trim() || null,
    },
    {
      onSuccess: (server) => emit('saved', server),
      onError: (failure) => {
        error.value = getErrorMessage(failure, 'That server could not be saved.')
      },
    },
  )
}
</script>

<template>
  <ModalShell label="Block a server" panel="w-full max-w-[520px]" @close="emit('close')">
    <form class="flex max-h-full w-full flex-col overflow-hidden rounded-tile bg-surface" @submit.prevent="submit">
      <header class="flex h-16 shrink-0 items-center justify-between gap-3 border-b border-line pr-3 pl-7">
        <h2 class="truncate font-display text-title-sm">Block a server</h2>
        <IconButton icon="close" label="Close" @click="emit('close')" />
      </header>
      <div class="flex min-h-0 flex-col gap-4 overflow-y-auto px-7 py-5">
        <FormField
          label="Domain"
          for="block-domain"
          :error="domain.trim() && !domainValid ? 'Enter a domain like example.com.' : ''"
        >
          <input
            id="block-domain"
            v-model="domain"
            type="text"
            inputmode="url"
            autocomplete="off"
            autocapitalize="off"
            spellcheck="false"
            placeholder="example.com"
            :class="inputClass"
          />
        </FormField>
        <fieldset class="m-0 flex flex-col gap-2 border-0 p-0">
          <legend class="mb-2 text-small font-semibold text-mute">What happens</legend>
          <label
            v-for="option in LEVELS"
            :key="option.key"
            class="flex cursor-pointer items-start gap-3 rounded-[18px] border px-4 py-3"
            :class="level === option.key ? 'border-ink' : 'border-edge'"
          >
            <input v-model="level" type="radio" name="block-level" :value="option.key" class="mt-1 accent-primary" />
            <span class="flex flex-col">
              <span class="font-semibold">{{ option.label }}</span>
              <span class="text-small text-mute">{{ option.hint }}</span>
            </span>
          </label>
        </fieldset>
        <div v-if="level === 'limit'" class="flex flex-col gap-2 pl-1">
          <label class="flex items-start gap-3">
            <input v-model="unlisted" type="checkbox" class="mt-1 accent-primary" />
            <span class="flex flex-col">
              <span class="font-semibold">Hide from public feeds</span>
              <span class="text-small text-mute">New posts from there stay out of public and network feeds.</span>
            </span>
          </label>
          <label class="flex items-start gap-3">
            <input v-model="sensitive" type="checkbox" class="mt-1 accent-primary" />
            <span class="flex flex-col">
              <span class="font-semibold">Mark posts sensitive</span>
              <span class="text-small text-mute">New posts from there are shown behind a warning.</span>
            </span>
          </label>
        </div>
        <FormField label="Note for staff" for="block-notes" :count="notes.length" :max="500">
          <textarea
            id="block-notes"
            v-model="notes"
            rows="3"
            maxlength="500"
            placeholder="Why, with a link to the report if there is one"
            :class="textareaClass"
          />
        </FormField>
      </div>
      <footer class="flex shrink-0 flex-wrap items-center justify-end gap-3 border-t border-line px-7 py-3.5">
        <span v-if="error" class="mr-auto text-caption text-like" role="alert">{{ error }}</span>
        <button type="button" :class="secondaryButton" @click="emit('close')">Cancel</button>
        <button type="submit" :class="primaryButton" :disabled="!ready || save.isPending.value">
          {{ save.isPending.value ? 'Saving' : level === 'block' ? 'Block' : 'Limit' }}
        </button>
      </footer>
    </form>
  </ModalShell>
</template>
