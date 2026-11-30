<script setup lang="ts">
import { computed, ref } from 'vue'
import { useRouter } from 'vue-router'
import AppIcon from '@/components/AppIcon.vue'
import ConversationList from '@/components/ConversationList.vue'
import MessageThread from '@/components/MessageThread.vue'
import NewMessageModal from '@/components/NewMessageModal.vue'
import { useLayout } from '@/composables/useLayout'

const props = withDefaults(
  defineProps<{
    id?: string
  }>(),
  {
    id: '',
  },
)

const router = useRouter()
const { active, isCompact } = useLayout()

const composing = ref(false)

const isDock = computed(() => active.value === 'dock')
const showList = computed(() => !isCompact.value || !props.id)
const showThread = computed(() => !isCompact.value || !!props.id)

function onStarted(id: string) {
  composing.value = false
  router.push({ name: 'messages', params: { id } })
}
</script>

<template>
  <div class="flex min-h-0 w-full" :class="isDock && !isCompact ? 'gap-6' : ''">
    <ConversationList
      v-if="showList"
      :active-id="id"
      :variant="isDock ? 'dock' : 'rail'"
      :class="
        isCompact
          ? 'w-full'
          : isDock
            ? 'w-[340px] shrink-0'
            : 'w-[380px] shrink-0 border-r border-line max-lg:w-[320px]'
      "
      @compose="composing = true"
    />

    <template v-if="showThread">
      <MessageThread
        v-if="id"
        :key="id"
        :conversation-id="id"
        :variant="isDock && !isCompact ? 'dock' : 'rail'"
        :show-back="isCompact"
        class="flex-1"
        :class="isDock && !isCompact ? 'overflow-hidden rounded-tile bg-tile' : ''"
      />

      <section
        v-else
        class="flex min-w-0 flex-1 flex-col items-center justify-center gap-4 p-8 text-center"
        :class="isDock ? 'rounded-tile bg-tile' : ''"
      >
        <span class="flex size-20 items-center justify-center rounded-full border-2 border-ink">
          <AppIcon name="paper-plane-outline" :size="36" />
        </span>
        <div class="flex flex-col gap-1">
          <h2 class="font-display text-title">Your messages</h2>
          <p class="text-mute">Send a message to start a conversation.</p>
        </div>
        <button
          type="button"
          class="inline-flex h-touch items-center justify-center rounded-full bg-ink px-[18px] text-[15px] font-semibold text-bg"
          @click="composing = true"
        >
          New message
        </button>
      </section>
    </template>
  </div>

  <NewMessageModal v-if="composing" @close="composing = false" @started="onStarted" />
</template>
