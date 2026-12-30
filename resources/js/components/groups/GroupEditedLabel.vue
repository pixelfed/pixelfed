<script setup lang="ts">
import { ref } from 'vue'
import GroupEditHistoryModal from '@/components/groups/GroupEditHistoryModal.vue'
import type { GroupEditKind } from '@/types/groups'
import { formatDateTime } from '@/utils/format'

withDefaults(
  defineProps<{
    groupId: string
    kind: GroupEditKind
    itemId: string
    editedAt?: string | null
    separator?: boolean
  }>(),
  {
    editedAt: null,
    separator: true,
  },
)

const open = ref(false)
</script>

<template>
  <template v-if="editedAt">
    <span v-if="separator" aria-hidden="true">·</span>
    <button
      type="button"
      data-group-edited
      class="hover:text-ink hover:underline"
      :title="`Edited ${formatDateTime(editedAt)}`"
      aria-haspopup="dialog"
      @click="open = true"
    >
      Edited
    </button>
    <GroupEditHistoryModal v-if="open" :group-id="groupId" :kind="kind" :item-id="itemId" @close="open = false" />
  </template>
</template>
