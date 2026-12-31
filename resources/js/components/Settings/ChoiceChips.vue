<script setup lang="ts" generic="T extends string">
withDefaults(
  defineProps<{
    options: { key: T; label: string }[]
    label: string
    disabled?: boolean
  }>(),
  {
    disabled: false,
  },
)

const model = defineModel<T>({ required: true })

function onKeydown(event: KeyboardEvent, options: { key: T }[], index: number) {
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
  const next = options[(index + step + options.length) % options.length]
  model.value = next.key
  const group = (event.currentTarget as HTMLElement).parentElement
  group?.querySelectorAll<HTMLElement>('[role="radio"]')[(index + step + options.length) % options.length]?.focus()
}
</script>

<template>
  <div
    role="radiogroup"
    :aria-label="label"
    :data-setting="label"
    class="flex gap-1 rounded-full bg-tile p-1"
    :class="disabled ? 'opacity-50' : ''"
  >
    <button
      v-for="(option, index) in options"
      :key="option.key"
      type="button"
      role="radio"
      :aria-checked="model === option.key"
      :tabindex="model === option.key ? 0 : -1"
      :disabled="disabled"
      class="flex h-touch min-w-0 flex-1 basis-0 items-center justify-center truncate rounded-full px-2 text-[15px] font-semibold"
      :class="model === option.key ? 'bg-primary text-on-primary' : 'hover:bg-screen'"
      @click="model = option.key"
      @keydown="onKeydown($event, options, index)"
    >
      {{ option.label }}
    </button>
  </div>
</template>
