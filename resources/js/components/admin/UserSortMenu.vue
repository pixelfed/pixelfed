<script setup lang="ts">
import { computed } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import DropdownItem from '@/components/DropdownItem.vue'
import DropdownMenu from '@/components/DropdownMenu.vue'
import type { UserSort } from '@/types/admin'
import { USER_SORTS } from '@/utils/admin'

const props = defineProps<{
  modelValue: UserSort
}>()

const emit = defineEmits<{
  'update:modelValue': [value: UserSort]
}>()

const current = computed(() => USER_SORTS.find((sort) => sort.key === props.modelValue)?.label ?? 'Newest')
</script>

<template>
  <DropdownMenu label="Sort by" title="Sort by" :width="240">
    <template #trigger="{ toggle, expanded }">
      <button
        type="button"
        class="inline-flex h-9 shrink-0 items-center gap-1.5 rounded-full border border-edge pr-3 pl-3.5 text-small font-semibold hover:bg-tile"
        :class="expanded ? 'bg-tile' : ''"
        aria-haspopup="menu"
        :aria-expanded="expanded"
        :aria-label="`Sort by ${current.toLowerCase()}`"
        @click="toggle"
      >
        <AppIcon name="swap-vertical-outline" :size="16" />
        {{ current }}
        <AppIcon name="chevron-down" :size="14" />
      </button>
    </template>
    <DropdownItem
      v-for="sort in USER_SORTS"
      :key="sort.key"
      :checked="modelValue === sort.key"
      :divided="sort.divided"
      @select="emit('update:modelValue', sort.key)"
    >
      {{ sort.label }}
    </DropdownItem>
  </DropdownMenu>
</template>
