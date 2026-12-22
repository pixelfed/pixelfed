<script setup lang="ts">
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'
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

const { t } = useI18n()
const open = ref(false)
</script>

<template>
  <template v-if="editedAt">
    <span v-if="separator" aria-hidden="true">·</span>
    <button
      type="button"
      data-group-edited
      class="hover:text-ink hover:underline"
      :title="t('webui.groups.group_edited_label.edited_on', { date: formatDateTime(editedAt) })"
      aria-haspopup="dialog"
      @click="open = true"
    >
      {{ t('webui.groups.group_edited_label.edited') }}
    </button>
    <GroupEditHistoryModal v-if="open" :group-id="groupId" :kind="kind" :item-id="itemId" @close="open = false" />
  </template>
</template>
