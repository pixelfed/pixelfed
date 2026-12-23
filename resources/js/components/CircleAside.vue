<script setup lang="ts">
import { computed, ref } from 'vue'
import AccountRow from '@/components/AccountRow.vue'
import CircleAvatars from '@/components/CircleAvatars.vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import { useCircleActions, useCircleDialogs, useCircleList, useCircleRefresh } from '@/composables/useCircles'
import { useComposeModal } from '@/composables/useCompose'
import { useFeed } from '@/composables/useFeed'
import { getErrorMessage } from '@/lib/http'
import { circleAbout, ownerName, peopleLabel, pickCircle } from '@/utils/circles'

const { circle: stored } = useFeed()
const { circles } = useCircleList()
const { mute, leave } = useCircleActions()
const { openEditor } = useCircleDialogs()
const composer = useComposeModal()
const confirmLeave = ref(false)

const checking = useCircleRefresh(stored)
const circle = computed(() => (checking.value ? null : pickCircle(circles.value, stored.value)))
const owner = computed(() => (circle.value ? ownerName(circle.value) : ''))
const button =
  'flex h-touch min-w-0 flex-1 items-center justify-center rounded-full border border-edge bg-bg px-2 text-[13px] font-semibold whitespace-nowrap hover:bg-hover disabled:opacity-50'

function onLeave() {
  if (circle.value) {
    leave.mutate(circle.value, { onSuccess: () => (confirmLeave.value = false) })
  }
}
</script>

<template>
  <section
    v-if="circle"
    aria-label="About this circle"
    class="flex flex-col gap-3.5 rounded-tile bg-tile p-[22px]"
    data-circle-aside
  >
    <div class="flex min-w-0 flex-col gap-1">
      <span class="text-small text-mute">{{ circle.is_owner ? 'Your circle' : `${owner}'s circle` }}</span>
      <h2 class="font-display text-title wrap-anywhere">{{ circle.name }}</h2>
    </div>

    <AccountRow
      v-if="!circle.is_owner && circle.owner"
      :name="circle.owner.acct"
      :avatar="circle.owner.avatar"
      sub="Made this circle"
      :to="{ name: 'profile', params: { username: circle.owner.acct } }"
      :size="40"
    />
    <div v-else-if="circle.is_owner" class="flex items-center gap-2.5">
      <CircleAvatars :avatars="circle.avatars" :size="32" ring="border-tile" />
      <span class="text-small font-semibold">{{ peopleLabel(circle.members_count) }}</span>
    </div>

    <p class="text-[14px] leading-[1.45] text-ink-soft">{{ circleAbout(circle) }}</p>

    <div v-if="circle.is_owner" class="flex gap-2">
      <button type="button" :class="button" @click="openEditor(circle)">Edit circle</button>
      <button type="button" :class="button" @click="composer.openCircle(circle)">Share</button>
    </div>
    <div v-else class="flex gap-2">
      <button type="button" :class="button" :disabled="mute.isPending.value" @click="mute.mutate(circle)">
        {{ circle.muted ? 'Unmute' : 'Mute circle' }}
      </button>
      <button type="button" :class="button" @click="confirmLeave = true">Leave circle</button>
    </div>
  </section>

  <ConfirmModal
    v-if="confirmLeave && circle"
    :title="`Leave ${circle.name}?`"
    :body="`You won't see its posts anymore. ${owner} would have to add you again.`"
    confirm-label="Leave"
    pending-label="Leaving"
    tone="danger"
    :pending="leave.isPending.value"
    :error="leave.isError.value ? getErrorMessage(leave.error.value) : ''"
    @confirm="onLeave"
    @close="confirmLeave = false"
  />
</template>
