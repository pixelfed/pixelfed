<script setup lang="ts">
import { computed } from 'vue'
import type { RouteLocationRaw } from 'vue-router'
import AppIcon from '@/components/AppIcon.vue'
import { useDropdown } from '@/composables/useDropdown'
import type { IconName } from '@/utils/ionicons'

const props = withDefaults(
  defineProps<{
    icon?: IconName | null
    tone?: 'default' | 'danger'
    to?: RouteLocationRaw | null
    href?: string
    external?: boolean
    sub?: string
    checked?: boolean | null
    disabled?: boolean
    keepOpen?: boolean
    divided?: boolean
    submenu?: boolean
  }>(),
  {
    icon: null,
    tone: 'default',
    to: null,
    href: '',
    external: false,
    sub: '',
    checked: null,
    disabled: false,
    keepOpen: false,
    divided: false,
    submenu: false,
  },
)

const emit = defineEmits<{
  select: [event: MouseEvent]
}>()

const dropdown = useDropdown()

const isModal = computed(() => dropdown?.presentation.value === 'modal')
const tag = computed(() => (props.to ? 'RouterLink' : props.href ? 'a' : 'button'))
const attrs = computed(() => {
  if (props.to) {
    return { to: props.to }
  }
  if (props.href) {
    return props.external ? { href: props.href, target: '_blank', rel: 'noopener noreferrer' } : { href: props.href }
  }
  return props.checked === null
    ? { type: 'button', disabled: props.disabled }
    : { type: 'button', disabled: props.disabled, 'aria-checked': props.checked }
})

function onClick(event: MouseEvent) {
  if (props.disabled) {
    event.preventDefault()
    return
  }
  emit('select', event)
  if (!props.keepOpen) {
    dropdown?.close()
  }
}
</script>

<template>
  <div v-if="divided" role="separator" class="my-1.5 h-px bg-line" :class="isModal ? 'mx-4' : 'mx-3'" />
  <component
    :is="tag"
    v-bind="attrs"
    :role="checked === null ? 'menuitem' : 'menuitemcheckbox'"
    :aria-haspopup="submenu ? 'menu' : undefined"
    class="flex w-full shrink-0 items-center gap-3 text-left outline-none hover:bg-tile focus-visible:bg-tile disabled:opacity-40"
    :class="[
      isModal ? 'min-h-14 rounded-2xl px-4 text-[16px]' : 'min-h-12 rounded-xl px-3 text-[15px]',
      sub ? 'py-1.5' : '',
      tone === 'danger' ? 'font-semibold text-like' : '',
    ]"
    @click="onClick"
  >
    <AppIcon v-if="icon" :name="icon" :size="22" />
    <span v-if="sub" class="flex min-w-0 flex-1 flex-col leading-[1.3]">
      <span class="truncate"><slot /></span>
      <span class="truncate text-caption text-mute">{{ sub }}</span>
    </span>
    <span v-else class="min-w-0 flex-1 truncate">
      <slot />
    </span>
    <AppIcon v-if="checked" name="checkmark" :size="20" class="shrink-0" />
    <AppIcon v-if="submenu" name="chevron-forward" :size="18" class="shrink-0 text-mute" />
  </component>
</template>
