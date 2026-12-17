<script setup lang="ts">
import TranslateLine from '@/components/TranslateLine.vue'
import { useSession } from '@/composables/useSession'
import { useTranslatable } from '@/composables/useTranslation'
import type { Status } from '@/types/pixelfed'

const props = defineProps<{
  status: Status
  mediaId: string
  text: string
}>()

const { user } = useSession()
const tr = useTranslatable(() => ({
  kind: 'alt',
  id: props.mediaId,
  text: props.text,
  guess: props.status.language,
  mine: user.value?.id === props.status.account.id,
}))
</script>

<template>
  <div
    class="absolute inset-x-2.5 bottom-11 flex max-h-[calc(100%-4rem)] flex-col gap-1.5 overflow-y-auto rounded-xl bg-black/80 px-3 py-2.5 text-small text-pretty text-white"
    @click.stop
  >
    <p>{{ tr.text.value ?? text }}</p>
    <TranslateLine :t="tr" size="sm" tone="overlay" />
  </div>
</template>
