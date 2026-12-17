<script setup lang="ts">
import { computed, ref } from 'vue'
import { useRouter } from 'vue-router'
import { useDeleteGroup } from '@/composables/useGroupAdmin'
import { getErrorMessage } from '@/lib/http'
import type { Group } from '@/types/groups'
import { inputClass } from '@/utils/form'
import { pluralize } from '@/utils/format'

const props = defineProps<{
  group: Group
}>()

const router = useRouter()
const remove = useDeleteGroup()
const typed = ref('')

const matches = computed(() => typed.value.trim() === props.group.name)

function submit() {
  if (!matches.value || remove.isPending.value) {
    return
  }
  remove.mutate(
    { id: props.group.id, name: typed.value.trim() },
    {
      onSuccess: () => {
        router.replace({ name: 'groups' })
      },
    },
  )
}
</script>

<template>
  <form class="flex flex-col gap-5" @submit.prevent="submit">
    <div class="flex flex-col gap-2 rounded-tile border border-like/40 px-5 py-4">
      <p class="font-semibold">This cannot be undone</p>
      <p class="text-[15px] text-pretty text-ink-soft">
        {{ group.name }} and everything in it will be removed for all
        {{ pluralize(group.member_count, 'member', 'members') }}. Pending invites and requests are cancelled.
      </p>
    </div>

    <label class="flex flex-col gap-2">
      <span class="text-small font-semibold text-mute">
        Type
        <strong class="text-ink">{{ group.name }}</strong>
        to confirm
      </span>
      <input v-model="typed" type="text" autocomplete="off" :class="inputClass" />
    </label>

    <p v-if="remove.isError.value" class="text-small text-like" role="alert">
      {{ getErrorMessage(remove.error.value, 'The group was not deleted.') }}
    </p>

    <button
      type="submit"
      class="inline-flex h-touch items-center self-start rounded-full bg-like px-5 text-[15px] font-semibold text-white disabled:opacity-40"
      :disabled="!matches || remove.isPending.value"
    >
      {{ remove.isPending.value ? 'Deleting' : 'Delete group' }}
    </button>
  </form>
</template>
