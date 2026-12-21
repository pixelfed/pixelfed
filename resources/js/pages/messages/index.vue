<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import AppIcon from '@/components/AppIcon.vue'
import ConversationList from '@/components/ConversationList.vue'
import ConversationOpening from '@/components/ConversationOpening.vue'
import MessageThread from '@/components/MessageThread.vue'
import NewMessageModal from '@/components/NewMessageModal.vue'
import { useStartConversation } from '@/composables/useDirect'
import { useImmersive } from '@/composables/useImmersive'
import { useLayout } from '@/composables/useLayout'
import { getErrorMessage } from '@/lib/http'
import type { Inbox } from '@/types/direct'

const props = withDefaults(
  defineProps<{
    id?: string
  }>(),
  {
    id: '',
  },
)

const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const { active, isCompact } = useLayout()
const start = useStartConversation()

const composing = ref(false)

const target = computed(() => {
  const to = route.query.to
  return !props.id && typeof to === 'string' && /^\d+$/.test(to) ? to : ''
})
const inbox = computed<Inbox>(() =>
  route.query.inbox === 'requests' || route.query.inbox === 'hidden' ? route.query.inbox : 'primary',
)
const opening = computed(() => !!target.value)
const openError = computed(() => (start.isError.value ? getErrorMessage(start.error.value) : ''))
const isDock = computed(() => active.value === 'dock')
const emptyPane = computed(() =>
  inbox.value === 'hidden'
    ? {
        icon: 'eye-off-outline' as const,
        title: t('webui.messages.hidden_title'),
        body: t('webui.messages.hidden_body'),
      }
    : inbox.value === 'requests'
      ? {
          icon: 'person-add-outline' as const,
          title: t('webui.messages.requests_title'),
          body: t('webui.messages.requests_body'),
        }
      : null,
)
const showList = computed(() => !isCompact.value || (!props.id && !opening.value))
const showThread = computed(() => !isCompact.value || !!props.id || opening.value)

useImmersive(() => isCompact.value && !!props.id && !opening.value)

watch(
  target,
  (to) => {
    if (!to) {
      return
    }
    start.reset()
    start.mutate([to], {
      onSuccess: (conversation) => {
        if (target.value === to) {
          router.replace({ name: 'messages', params: { id: conversation.id } })
        }
      },
    })
  },
  { immediate: true },
)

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
      :inbox="inbox"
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
      <ConversationOpening
        v-if="opening"
        :key="target"
        :account-id="target"
        :error="openError"
        :variant="isDock && !isCompact ? 'dock' : 'rail'"
        @compose="composing = true"
      />

      <MessageThread
        v-else-if="id"
        :key="id"
        :conversation-id="id"
        :variant="isDock && !isCompact ? 'dock' : 'rail'"
        :show-back="isCompact"
        :compact="isCompact"
        class="flex-1"
        :class="isDock && !isCompact ? 'overflow-hidden rounded-tile bg-tile' : ''"
      />

      <section
        v-else
        class="flex min-w-0 flex-1 flex-col items-center justify-center gap-4 p-8 text-center"
        :class="isDock ? 'rounded-tile bg-tile' : ''"
      >
        <span class="flex size-20 items-center justify-center rounded-full border-2 border-ink">
          <AppIcon :name="emptyPane?.icon ?? 'paper-plane-outline'" :size="36" />
        </span>
        <div class="flex flex-col gap-1">
          <h2 class="font-display text-title">{{ emptyPane?.title ?? t('webui.messages.empty_title') }}</h2>
          <p class="text-mute">{{ emptyPane?.body ?? t('webui.messages.empty_body') }}</p>
        </div>
        <button
          v-if="!emptyPane"
          type="button"
          class="inline-flex h-touch items-center justify-center rounded-full bg-ink px-[18px] text-[15px] font-semibold text-bg"
          @click="composing = true"
        >
          {{ t('webui.messages.new_message') }}
        </button>
      </section>
    </template>
  </div>

  <NewMessageModal v-if="composing" @close="composing = false" @started="onStarted" />
</template>
