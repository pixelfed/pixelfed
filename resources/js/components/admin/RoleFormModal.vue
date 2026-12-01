<script setup lang="ts">
import { computed, ref } from 'vue'
import FormField from '@/components/FormField.vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import { getErrorMessage } from '@/lib/http'
import type { StaffRole, StaffRoleInput } from '@/types/admin'
import { inputClass, primaryButton, secondaryButton } from '@/utils/form'

const props = withDefaults(
  defineProps<{
    role?: StaffRole | null
    copyFrom?: StaffRole | null
    pending?: boolean
    error?: unknown
  }>(),
  {
    role: null,
    copyFrom: null,
    pending: false,
    error: undefined,
  },
)

const emit = defineEmits<{
  submit: [input: StaffRoleInput]
  close: []
}>()

const name = ref(props.role?.name ?? '')
const description = ref(props.role?.description ?? '')
const copy = ref(!!props.copyFrom)

const title = computed(() => (props.role ? 'Rename role' : 'New staff role'))
const canSubmit = computed(() => !props.pending && name.value.trim().length >= 2)
const message = computed(() => (props.error ? getErrorMessage(props.error) : ''))

function submit() {
  if (!canSubmit.value) {
    return
  }
  const input: StaffRoleInput = {
    name: name.value.trim(),
    description: description.value.trim() || null,
  }
  if (!props.role) {
    input.permissions = copy.value && props.copyFrom ? [...props.copyFrom.permissions] : []
  }
  emit('submit', input)
}
</script>

<template>
  <ModalShell :label="title" @close="emit('close')">
    <form class="flex max-h-full w-full flex-col overflow-hidden rounded-tile bg-surface" @submit.prevent="submit">
      <header class="flex h-16 shrink-0 items-center justify-between gap-3 border-b border-line pr-3 pl-7">
        <h2 class="truncate font-display text-title-sm">{{ title }}</h2>
        <IconButton icon="close" label="Close" @click="emit('close')" />
      </header>

      <div class="flex min-h-0 flex-col gap-4 overflow-y-auto px-7 py-5">
        <FormField label="Name" for="role-name" :count="name.length" :max="60">
          <input id="role-name" v-model="name" type="text" maxlength="60" autocomplete="off" :class="inputClass" />
        </FormField>
        <FormField label="What it is for" for="role-description" :count="description.length" :max="160">
          <input
            id="role-description"
            v-model="description"
            type="text"
            maxlength="160"
            autocomplete="off"
            placeholder="Shown under the name in the list"
            :class="inputClass"
          />
        </FormField>
        <label v-if="!role && copyFrom" class="flex cursor-pointer items-start gap-3 text-[15px]">
          <input v-model="copy" type="checkbox" class="mt-0.5 size-5 shrink-0 accent-[var(--color-ink)]" />
          <span>Start with what {{ copyFrom.name }} can open</span>
        </label>
      </div>

      <footer class="flex shrink-0 flex-wrap items-center justify-end gap-3 border-t border-line px-7 py-3.5">
        <span v-if="message" class="mr-auto text-caption text-like" role="alert">{{ message }}</span>
        <button type="button" :class="secondaryButton" @click="emit('close')">Cancel</button>
        <button type="submit" :class="primaryButton" :disabled="!canSubmit">
          {{ role ? 'Save' : pending ? 'Creating' : 'Create role' }}
        </button>
      </footer>
    </form>
  </ModalShell>
</template>
