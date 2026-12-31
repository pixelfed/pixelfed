<script setup lang="ts" generic="T extends string | number">
defineProps<{
  options: { key: T; label: string; disabled?: boolean }[]
  label: string
}>()

const model = defineModel<T>({ required: true })

function onKeydown(event: KeyboardEvent, options: { key: T; disabled?: boolean }[], index: number) {
  const step =
    event.key === 'ArrowRight' || event.key === 'ArrowDown'
      ? 1
      : event.key === 'ArrowLeft' || event.key === 'ArrowUp'
        ? -1
        : 0
  if (!step) {
    return
  }
  event.preventDefault()
  let next = (index + step + options.length) % options.length
  while (options[next].disabled && next !== index) {
    next = (next + step + options.length) % options.length
  }
  model.value = options[next].key
  const group = (event.currentTarget as HTMLElement).parentElement
  group?.querySelectorAll<HTMLElement>('[role="radio"]')[next]?.focus()
}
</script>

<template>
  <div role="radiogroup" :aria-label="label" class="flex flex-wrap gap-1 self-start rounded-full bg-surface p-1">
    <button
      v-for="(option, index) in options"
      :key="option.key"
      type="button"
      role="radio"
      :aria-checked="model === option.key"
      :tabindex="model === option.key ? 0 : -1"
      :disabled="option.disabled"
      class="h-10 min-w-10 rounded-full px-4 text-small font-semibold tabular-nums disabled:opacity-40"
      :class="model === option.key ? 'bg-primary text-on-primary' : 'text-ink-soft hover:bg-tile'"
      @click="model = option.key"
      @keydown="onKeydown($event, options, index)"
    >
      {{ option.label }}
    </button>
  </div>
</template>
