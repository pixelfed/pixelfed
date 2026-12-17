<script setup lang="ts">
import { computed } from 'vue'
import type { RouteLocationRaw } from 'vue-router'
import AppIcon from '@/components/AppIcon.vue'
import type { IconName } from '@/utils/ionicons'

const props = withDefaults(
  defineProps<{
    label: string
    hint?: string
    value?: string
    icon?: IconName | null
    to?: RouteLocationRaw | null
    href?: string
    tone?: 'default' | 'danger'
    disabled?: boolean
  }>(),
  {
    hint: '',
    value: '',
    icon: null,
    to: null,
    href: '',
    tone: 'default',
    disabled: false,
  },
)

const tag = computed(() => (props.to ? 'RouterLink' : props.href ? 'a' : 'button'))
const attrs = computed(() => {
  if (props.to) {
    return { to: props.to }
  }
  if (props.href) {
    return { href: props.href, target: '_blank', rel: 'noopener noreferrer' }
  }
  return { type: 'button', disabled: props.disabled }
})
</script>

<template>
  <component
    :is="tag"
    v-bind="attrs"
    :data-setting="label"
    class="flex min-h-14 w-full items-center gap-3 py-2 text-left disabled:opacity-50"
    :class="tone === 'danger' ? 'text-like' : ''"
  >
    <AppIcon v-if="icon" :name="icon" :size="22" />
    <span class="flex min-w-0 flex-1 flex-col gap-0.5">
      <span class="text-[15px]" :class="tone === 'danger' ? 'font-semibold' : ''">{{ label }}</span>
      <span v-if="hint" class="text-caption text-pretty text-mute">{{ hint }}</span>
    </span>
    <span v-if="value" class="max-w-[45%] shrink-0 truncate text-small text-mute">{{ value }}</span>
    <AppIcon v-if="href" name="open-outline" :size="18" class="shrink-0 text-mute" />
    <AppIcon v-else-if="to" name="chevron-forward" :size="18" class="shrink-0 text-mute" />
  </component>
</template>
