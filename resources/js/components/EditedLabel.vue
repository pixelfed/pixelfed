<script setup lang="ts">
import { ref } from 'vue'
import EditHistoryModal from '@/components/EditHistoryModal.vue'
import { useSession } from '@/composables/useSession'
import type { Status } from '@/types/pixelfed'
import { formatDateTime } from '@/utils/format'

withDefaults(
  defineProps<{
    status: Status
    separator?: boolean
  }>(),
  {
    separator: true,
  },
)

const { user } = useSession()
const open = ref(false)
</script>

<template>
  <span v-if="status.edited_at" class="inline-flex items-center gap-1.5">
    <span v-if="separator" aria-hidden="true">·</span>
    <button
      v-if="user"
      type="button"
      class="[text-transform:inherit] hover:text-ink"
      :title="`Edited ${formatDateTime(status.edited_at)}`"
      aria-haspopup="dialog"
      @click="open = true"
    >
      Edited
    </button>
    <span v-else :title="`Edited ${formatDateTime(status.edited_at)}`">Edited</span>
    <EditHistoryModal v-if="open" :status="status" @close="open = false" />
  </span>
</template>
