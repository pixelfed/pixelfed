<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import { useCreateGroupComment } from '@/composables/useGroups'
import { useSession } from '@/composables/useSession'
import { getErrorMessage } from '@/lib/http'
import type { GroupComment } from '@/types/groups'

const MAX_LENGTH = 1500

const props = withDefaults(
  defineProps<{
    groupId: string
    postId: string
    replyTo?: GroupComment | null
  }>(),
  {
    replyTo: null,
  },
)

const emit = defineEmits<{
  clearReply: []
}>()

const { user } = useSession()
const create = useCreateGroupComment(
  () => props.groupId,
  () => props.postId,
)

const text = ref('')
const failure = ref('')
const field = ref<HTMLTextAreaElement | null>(null)

const length = computed(() => [...text.value].length)
const canSend = computed(() => text.value.trim().length > 0 && length.value <= MAX_LENGTH && !create.isPending.value)

watch(
  () => props.replyTo?.id,
  async (id) => {
    if (id) {
      await nextTick()
      field.value?.focus()
    }
  },
)

function submit() {
  if (!canSend.value) {
    return
  }
  failure.value = ''
  create.mutate(
    { content: text.value.trim(), inReplyTo: props.replyTo?.id ?? null },
    {
      onSuccess: () => {
        text.value = ''
        emit('clearReply')
      },
      onError: (error) => {
        failure.value = getErrorMessage(error, 'Your comment did not go through.')
      },
    },
  )
}

defineExpose({ focus: () => field.value?.focus() })
</script>

<template>
  <form class="flex flex-col gap-1.5" @submit.prevent="submit">
    <div v-if="replyTo" class="flex items-center gap-2 px-4 text-caption text-mute">
      <span class="min-w-0 truncate">
        Replying to
        <strong class="font-semibold text-ink">{{ replyTo.account.acct }}</strong>
      </span>
      <button
        type="button"
        class="flex size-7 items-center justify-center rounded-full hover:bg-tile"
        aria-label="Cancel reply"
        @click="emit('clearReply')"
      >
        <AppIcon name="close" :size="14" />
      </button>
    </div>
    <div class="flex items-end gap-2 rounded-[26px] border border-edge py-1.5 pr-1.5 pl-1.5 focus-within:border-ink">
      <Avatar :src="user?.avatar" :name="user?.username" :size="36" class="mb-0.5" />
      <label class="min-w-0 flex-1 self-center">
        <span class="sr-only">Add a comment</span>
        <textarea
          ref="field"
          v-model="text"
          rows="1"
          :placeholder="replyTo ? 'Write a reply' : 'Add a comment'"
          class="block [field-sizing:content] max-h-40 w-full resize-none bg-transparent py-1.5 text-[15px] leading-[1.4] outline-none placeholder:text-mute"
          @keydown.enter.exact.prevent="submit"
        />
      </label>
      <button
        type="submit"
        class="inline-flex h-10 shrink-0 items-center rounded-full bg-ink px-4 text-[14px] font-semibold text-bg disabled:opacity-40"
        :disabled="!canSend"
      >
        {{ create.isPending.value ? 'Posting' : 'Post' }}
      </button>
    </div>
    <p v-if="failure" class="px-4 text-caption text-like" role="alert">{{ failure }}</p>
    <p v-else-if="length > MAX_LENGTH" class="px-4 text-caption text-like" role="alert">
      Comments can be up to {{ MAX_LENGTH }} characters.
    </p>
  </form>
</template>
