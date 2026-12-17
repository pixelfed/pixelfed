<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import GroupResultRow from '@/components/groups/GroupResultRow.vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import { useDebounced } from '@/composables/useDebounced'
import { useGroupMembership, useGroupSearch } from '@/composables/useGroups'
import { getErrorMessage } from '@/lib/http'
import { inputClass, primaryButton, secondaryButton } from '@/utils/form'
import { groupRoute } from '@/utils/groups'

const emit = defineEmits<{
  close: []
}>()

const router = useRouter()
const membership = useGroupMembership()
const handle = ref('')
const input = ref<HTMLInputElement | null>(null)
const debounced = useDebounced(handle, 400)
const search = useGroupSearch(debounced, true)

const term = computed(() => debounced.value.trim())
const settled = computed(() => term.value === handle.value.trim() && !search.isFetching.value)
const group = computed(() => search.data.value?.remote ?? null)
const missing = computed(() => term.value.length >= 2 && settled.value && !group.value)
const joined = computed(() => !!group.value?.self?.is_member || !!group.value?.self?.requested)

function open() {
  if (group.value) {
    emit('close')
    router.push(groupRoute(group.value.id))
  }
}

function join() {
  const target = group.value
  if (!target || membership.isPending.value) {
    return
  }
  if (joined.value) {
    open()
    return
  }
  membership.mutate(
    { group: target, action: 'join' },
    {
      onSuccess: (updated) => {
        emit('close')
        router.push(groupRoute(updated.id))
      },
    },
  )
}

onMounted(() => input.value?.focus())
</script>

<template>
  <ModalShell label="Join a group on another server" @close="emit('close')">
    <form class="flex w-full flex-col gap-4 rounded-tile bg-surface p-6" data-group-remote-join @submit.prevent="join">
      <div class="flex items-center gap-3">
        <h2 class="flex-1 font-display text-title-sm">Join a group on another server</h2>
        <IconButton icon="close" label="Close" @click="emit('close')" />
      </div>
      <p class="text-small text-pretty text-mute">
        Works with Lemmy, PieFed, Smithereen, Friendica, Hubzilla, NodeBB and groups on other Pixelfed servers.
      </p>
      <label class="flex flex-col gap-1.5">
        <span class="sr-only">Group handle or link</span>
        <input
          ref="input"
          v-model="handle"
          type="text"
          autocomplete="off"
          autocapitalize="off"
          spellcheck="false"
          placeholder="!film@lemmy.world"
          :class="inputClass"
        />
      </label>

      <p v-if="term.length >= 2 && !settled" class="text-small text-mute">Looking up the group</p>
      <div v-else-if="group" class="rounded-[18px] bg-tile p-3">
        <GroupResultRow :group="group" :link="false" />
      </div>
      <p v-else-if="missing" class="text-small text-like" role="alert">
        We could not find a group there. Check the handle, or paste a link to the group.
      </p>

      <p v-if="membership.isError.value" class="text-small text-like" role="alert">
        {{ getErrorMessage(membership.error.value, 'You cannot join this group right now.') }}
      </p>

      <div class="flex justify-end gap-2.5">
        <button type="button" :class="secondaryButton" @click="emit('close')">Cancel</button>
        <button type="submit" :class="primaryButton" :disabled="!group || membership.isPending.value">
          {{ joined ? 'Open group' : membership.isPending.value ? 'Joining' : 'Join group' }}
        </button>
      </div>
    </form>
  </ModalShell>
</template>
