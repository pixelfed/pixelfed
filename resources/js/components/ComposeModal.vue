<script setup lang="ts">
import ComposeForm from '@/components/ComposeForm.vue'
import ModalShell from '@/components/ModalShell.vue'
import { useCompose, useComposeModal } from '@/composables/useCompose'

const { close } = useComposeModal()
const { isEmpty, draft } = useCompose()
</script>

<template>
  <ModalShell
    :label="draft.quote ? 'Quote post' : 'New post'"
    :panel="isEmpty ? 'w-full max-w-[600px]' : 'w-full max-w-[1040px]'"
    @close="close"
  >
    <ComposeForm variant="modal" @close="close" @done="close" />
  </ModalShell>
</template>
