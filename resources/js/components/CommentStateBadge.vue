<script setup lang="ts">
import { computed, watch } from 'vue'
import { useRoute } from 'vue-router'
import AppIcon from '@/components/AppIcon.vue'
import CommentStateCard from '@/components/CommentStateCard.vue'
import ModalShell from '@/components/ModalShell.vue'
import { useCommentProtection } from '@/composables/useCommentPostOwner'
import { useHoverCard } from '@/composables/useHoverCard'
import type { Status } from '@/types/pixelfed'
import { commentState } from '@/utils/protectedComments'

const props = defineProps<{
  comment: Status
}>()

const route = useRoute()
const protection = useCommentProtection()
const owner = computed(() => protection.value?.account ?? null)
const info = computed(() =>
  commentState(props.comment.comment_state, protection.value?.owner ?? null, props.comment.comment_state_at),
)

const { anchor, card, open, popped, sheet, cardStyle, close, toggle, keepOpen, scheduleClose, onEnter, onLeave } =
  useHoverCard({ width: 300, height: 160 }, () => false)

watch(
  () => route.fullPath,
  () => close(),
)
</script>

<template>
  <template v-if="info">
    <button
      ref="anchor"
      type="button"
      class="relative inline-flex h-[22px] items-center gap-1 rounded-full px-2 font-semibold transition-colors before:absolute before:inset-x-0 before:-inset-y-[11px] before:content-['']"
      :class="open ? 'bg-screen text-ink' : 'bg-tile text-ink-soft hover:bg-screen hover:text-ink'"
      :aria-label="info.summary"
      :aria-expanded="open"
      :data-comment-state="comment.comment_state"
      @click="toggle"
      @pointerenter="onEnter"
      @pointerleave="onLeave"
    >
      <AppIcon :name="info.icon" :size="12" />
      {{ info.word }}
    </button>

    <Teleport v-if="popped" to="body">
      <div
        ref="card"
        role="dialog"
        :aria-label="info.summary"
        class="fixed z-[70]"
        :style="cardStyle"
        @pointerenter="keepOpen"
        @pointerleave="scheduleClose"
      >
        <CommentStateCard :info="info" :account="owner" />
      </div>
    </Teleport>

    <ModalShell v-if="sheet" :label="info.summary" padding="p-0" panel="w-full self-end" @close="close">
      <div class="w-full rounded-t-[28px] bg-surface px-5 pt-3 pb-8">
        <span aria-hidden="true" class="mx-auto mb-4 block h-[5px] w-10 rounded-full bg-edge" />
        <CommentStateCard :info="info" :account="owner" sheet />
      </div>
    </ModalShell>
  </template>
</template>
