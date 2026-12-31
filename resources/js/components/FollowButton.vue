<script setup lang="ts">
import { computed } from 'vue'
import { useFollow } from '@/composables/useFollow'
import type { Account } from '@/types/pixelfed'

const props = withDefaults(
  defineProps<{
    account: Account
    variant?: 'pill' | 'text' | 'small'
  }>(),
  {
    variant: 'text',
  },
)

const emit = defineEmits<{
  followed: []
}>()

const { stateOf, labelOf, toggle } = useFollow()

function click() {
  toggle(props.account, () => emit('followed'))
}

const active = computed(() => stateOf(props.account.id) !== 'none')
</script>

<template>
  <button
    v-if="variant === 'pill'"
    type="button"
    class="inline-flex h-touch items-center justify-center rounded-full px-[18px] text-[15px] font-semibold"
    :class="active ? 'border-[1.5px] border-ink' : 'bg-primary text-on-primary'"
    :aria-pressed="active"
    @click="click"
  >
    {{ labelOf(account.id) }}
  </button>
  <button
    v-else-if="variant === 'small'"
    type="button"
    class="relative inline-flex h-[34px] shrink-0 items-center justify-center rounded-full px-4 text-small font-semibold before:absolute before:inset-x-0 before:-inset-y-[5px] before:content-['']"
    :class="active ? 'border-[1.5px] border-line' : 'bg-primary text-on-primary'"
    :aria-pressed="active"
    @click="click"
  >
    {{ labelOf(account.id) }}
  </button>
  <button
    v-else
    type="button"
    class="min-h-touch text-small font-semibold"
    :class="active ? 'text-mute' : 'text-accent'"
    :aria-pressed="active"
    @click="click"
  >
    {{ labelOf(account.id) }}
  </button>
</template>
