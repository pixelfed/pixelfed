<script setup lang="ts">
withDefaults(
  defineProps<{
    id: string
    domain: string
    disabled?: boolean
  }>(),
  {
    disabled: false,
  },
)

const model = defineModel<string>({ required: true })

function onInput(event: Event) {
  const input = event.target as HTMLInputElement
  const clean = input.value
    .toLowerCase()
    .replace(/^[!@]+/, '')
    .replace(/[^a-z0-9_]/g, '')
  input.value = clean
  model.value = clean
}
</script>

<template>
  <div
    class="flex h-12 w-full items-center rounded-xl border border-edge px-3.5 text-[15px] focus-within:border-ink"
    :class="disabled ? 'bg-tile text-mute' : ''"
    data-group-handle
  >
    <span aria-hidden="true" class="shrink-0 text-mute">!</span>
    <input
      :id="id"
      :value="model"
      type="text"
      inputmode="text"
      autocomplete="off"
      autocapitalize="none"
      spellcheck="false"
      maxlength="30"
      :disabled="disabled"
      class="min-w-0 flex-1 bg-transparent outline-none placeholder:text-mute disabled:cursor-not-allowed"
      @input="onInput"
    />
    <span aria-hidden="true" class="max-w-[50%] shrink-0 truncate text-mute">@{{ domain }}</span>
  </div>
</template>
