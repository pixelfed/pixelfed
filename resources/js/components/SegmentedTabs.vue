<script setup lang="ts" generic="T extends string">
withDefaults(
  defineProps<{
    options: { key: T; label: string }[]
    label: string
    variant?: 'underline' | 'pill'
  }>(),
  {
    variant: 'underline',
  },
)

const model = defineModel<T>({ required: true })
</script>

<template>
  <div
    role="tablist"
    :aria-label="label"
    class="flex"
    :class="
      variant === 'pill'
        ? 'max-w-full [scrollbar-width:none] gap-1 self-start overflow-x-auto rounded-full bg-tile p-1 [&::-webkit-scrollbar]:hidden'
        : 'gap-6 border-b border-line'
    "
  >
    <button
      v-for="option in options"
      :key="option.key"
      type="button"
      role="tab"
      :aria-selected="model === option.key"
      class="flex h-touch shrink-0 items-center text-[15px] whitespace-nowrap"
      :class="
        variant === 'pill'
          ? ['rounded-full px-4 font-semibold', model === option.key ? 'bg-primary text-on-primary' : 'hover:bg-screen']
          : model === option.key
            ? 'font-semibold shadow-[inset_0_-2px_0_var(--color-ink)]'
            : 'font-medium text-mute'
      "
      @click="model = option.key"
    >
      {{ option.label }}
    </button>
  </div>
</template>
