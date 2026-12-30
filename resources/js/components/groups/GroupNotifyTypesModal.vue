<script setup lang="ts">
import { reactive, ref, watch } from 'vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import SwitchRow from '@/components/SwitchRow.vue'
import { useGroupNotify, useUpdateGroupNotify } from '@/composables/useGroupNotifications'
import type { GroupNotifyGroupType } from '@/types/groups'
import { primaryButton } from '@/utils/form'
import { NOTIFY_GROUP_TYPES } from '@/utils/groupNotifications'

const props = defineProps<{
  group: { id: string; name: string }
}>()

const emit = defineEmits<{
  close: []
}>()

const state = useGroupNotify(() => props.group.id)
const update = useUpdateGroupNotify()
const types = reactive<Record<GroupNotifyGroupType, boolean>>({
  likes: true,
  comments: true,
  replies: true,
  mentions: true,
  threads: true,
  busy: true,
  pins: true,
  posts: false,
})
const failed = ref(false)

watch(
  () => state.data.value,
  (value) => {
    if (value) {
      Object.assign(types, value.types)
    }
  },
  { immediate: true },
)

function save() {
  failed.value = false
  update.mutate(
    { id: props.group.id, level: 'custom', types: { ...types } },
    {
      onSuccess: () => emit('close'),
      onError: () => {
        failed.value = true
      },
    },
  )
}

function reset() {
  failed.value = false
  update.mutate(
    { id: props.group.id, level: 'default' },
    {
      onSuccess: () => emit('close'),
      onError: () => {
        failed.value = true
      },
    },
  )
}
</script>

<template>
  <ModalShell label="Choose types" @close="emit('close')">
    <div class="flex max-h-full w-full flex-col overflow-hidden rounded-tile bg-surface" data-group-notify-types>
      <header class="flex h-16 shrink-0 items-center justify-between gap-3 border-b border-line pr-3 pl-7">
        <div class="flex min-w-0 flex-col">
          <h2 class="truncate font-display text-title-sm">Choose types</h2>
        </div>
        <IconButton icon="close" label="Close" @click="emit('close')" />
      </header>

      <div class="flex min-h-0 flex-col overflow-y-auto px-7 py-3">
        <p class="pb-2 text-small text-pretty text-mute">
          What you hear about from
          <span class="font-semibold text-ink">{{ group.name }}</span>
          . Requests, reports and approvals always come through.
        </p>
        <div v-if="state.isPending.value" class="flex flex-col gap-3 py-2" aria-busy="true">
          <span v-for="index in 4" :key="index" class="h-12 rounded-xl bg-tile" />
        </div>
        <div v-else class="flex flex-col divide-y divide-line">
          <SwitchRow
            v-for="type in NOTIFY_GROUP_TYPES"
            :key="type.key"
            v-model="types[type.key]"
            :label="type.label"
            :hint="type.hint"
          />
        </div>
        <p v-if="failed" class="pt-2 text-small text-like" role="alert">That didn't save. Try again.</p>
      </div>

      <footer class="flex shrink-0 items-center justify-between gap-3 border-t border-line px-7 py-4">
        <button
          type="button"
          class="min-h-touch text-small font-semibold text-accent disabled:opacity-40"
          :disabled="update.isPending.value"
          @click="reset"
        >
          Reset to Default
        </button>
        <button
          type="button"
          :class="primaryButton"
          :disabled="update.isPending.value || state.isPending.value"
          @click="save"
        >
          Save
        </button>
      </footer>
    </div>
  </ModalShell>
</template>
