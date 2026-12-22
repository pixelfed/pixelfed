<script setup lang="ts">
import { computed, ref } from 'vue'
import FormField from '@/components/FormField.vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import { dangerButton, inputClass, primaryButton, secondaryButton } from '@/utils/form'
import { useI18n } from 'vue-i18n'

const props = withDefaults(
  defineProps<{
    title: string
    body?: string
    confirmLabel: string
    pendingLabel?: string
    tone?: 'default' | 'danger'
    pending?: boolean
    error?: string
    requirePassword?: boolean
    passwordLabel?: string
    acknowledge?: string
    disabled?: boolean
    cancelLabel?: string
  }>(),
  {
    body: '',
    pendingLabel: '',
    tone: 'default',
    pending: false,
    error: '',
    requirePassword: false,
    acknowledge: '',
    disabled: false,
  },
)

const { t } = useI18n()
const passwordText = computed(() => props.passwordLabel ?? t('webui.common.password'))
const cancelText = computed(() => props.cancelLabel ?? t('webui.common.cancel'))
const emit = defineEmits<{
  confirm: [payload: { password: string }]
  close: []
}>()

const password = ref('')
const acknowledged = ref(false)

const canConfirm = computed(
  () =>
    !props.pending &&
    !props.disabled &&
    (!props.requirePassword || password.value.length > 0) &&
    (!props.acknowledge || acknowledged.value),
)

function submit() {
  if (canConfirm.value) {
    emit('confirm', { password: password.value })
  }
}
</script>

<template>
  <ModalShell :label="title" @close="emit('close')">
    <form class="flex max-h-full w-full flex-col overflow-hidden rounded-tile bg-surface" @submit.prevent="submit">
      <header class="flex h-16 shrink-0 items-center justify-between gap-3 border-b border-line pr-3 pl-7">
        <h2 class="truncate font-display text-title-sm">{{ title }}</h2>
        <IconButton icon="close" :label="t('webui.common.close')" @click="emit('close')" />
      </header>

      <div class="flex min-h-0 flex-col gap-4 overflow-y-auto px-7 py-5">
        <p v-if="body" class="text-pretty">{{ body }}</p>
        <slot />

        <label v-if="acknowledge" class="flex cursor-pointer items-start gap-3 text-[15px]">
          <input v-model="acknowledged" type="checkbox" class="mt-0.5 size-5 shrink-0 accent-[var(--color-ink)]" />
          <span class="text-pretty">{{ acknowledge }}</span>
        </label>

        <FormField v-if="requirePassword" :label="passwordText" for="confirm-password">
          <input
            id="confirm-password"
            v-model="password"
            type="password"
            autocomplete="current-password"
            :class="inputClass"
          />
        </FormField>
      </div>

      <footer class="flex shrink-0 flex-wrap items-center justify-end gap-3 border-t border-line px-7 py-3.5">
        <span v-if="error" class="mr-auto text-caption text-like" role="alert">{{ error }}</span>
        <button v-if="cancelText" type="button" :class="secondaryButton" @click="emit('close')">
          {{ cancelText }}
        </button>
        <button type="submit" :class="tone === 'danger' ? dangerButton : primaryButton" :disabled="!canConfirm">
          {{ pending ? pendingLabel || confirmLabel : confirmLabel }}
        </button>
      </footer>
    </form>
  </ModalShell>
</template>
