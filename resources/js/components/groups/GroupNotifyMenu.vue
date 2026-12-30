<script setup lang="ts">
import { computed, ref } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import DropdownItem from '@/components/DropdownItem.vue'
import DropdownMenu from '@/components/DropdownMenu.vue'
import GroupNotifyTypesModal from '@/components/groups/GroupNotifyTypesModal.vue'
import { useUpdateGroupNotify } from '@/composables/useGroupNotifications'
import type { GroupNotifyLevel } from '@/types/groups'
import { NOTIFY_LEVELS, notifyLevelIcon, notifyLevelLabel } from '@/utils/groupNotifications'

const props = withDefaults(
  defineProps<{
    group: { id: string; name: string }
    level: GroupNotifyLevel
    variant?: 'icon' | 'pill'
  }>(),
  {
    variant: 'icon',
  },
)

const update = useUpdateGroupNotify()
const choosing = ref(false)

const icon = computed(() => notifyLevelIcon(props.level))
const label = computed(() => `Notifications for ${props.group.name}: ${notifyLevelLabel(props.level)}`)

function pick(level: GroupNotifyLevel) {
  if (level !== props.level) {
    update.mutate({ id: props.group.id, level })
  }
}
</script>

<template>
  <DropdownMenu :label="`Notifications for ${group.name}`" :title="group.name" :width="320">
    <template #trigger="{ toggle, expanded }">
      <button
        v-if="variant === 'pill'"
        type="button"
        data-group-notify-trigger
        class="inline-flex h-9 shrink-0 items-center gap-1.5 rounded-full border-[1.5px] border-edge px-3.5 text-small font-semibold"
        :aria-label="label"
        aria-haspopup="menu"
        :aria-expanded="expanded"
        @click="toggle"
      >
        <AppIcon :name="icon" :size="16" />
        {{ notifyLevelLabel(level) }}
        <AppIcon name="chevron-down" :size="14" />
      </button>
      <button
        v-else
        type="button"
        data-group-notify-trigger
        class="flex size-touch shrink-0 items-center justify-center rounded-full bg-tile hover:bg-hover"
        :aria-label="label"
        aria-haspopup="menu"
        :aria-expanded="expanded"
        @click="toggle"
      >
        <AppIcon :name="icon" :size="20" />
      </button>
    </template>
    <DropdownItem
      v-for="option in NOTIFY_LEVELS"
      :key="option.key"
      :sub="option.hint"
      :checked="level === option.key"
      @select="pick(option.key)"
    >
      {{ option.label }}
    </DropdownItem>
    <DropdownItem
      icon="settings-outline"
      divided
      :sub="level === 'custom' ? 'Custom for this group' : ''"
      :checked="level === 'custom'"
      @select="choosing = true"
    >
      Choose types for this group
    </DropdownItem>
  </DropdownMenu>

  <GroupNotifyTypesModal v-if="choosing" :group="group" @close="choosing = false" />
</template>
