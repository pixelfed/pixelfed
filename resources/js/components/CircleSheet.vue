<script setup lang="ts">
import { computed, ref } from 'vue'
import { useRouter } from 'vue-router'
import AccountRow from '@/components/AccountRow.vue'
import CircleAvatars from '@/components/CircleAvatars.vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import ReportModal from '@/components/ReportModal.vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import SwitchRow from '@/components/SwitchRow.vue'
import {
  useCircleActions,
  useCircleDialogs,
  useCircleList,
  useCircleMembers,
  useCircleRefresh,
} from '@/composables/useCircles'
import { useComposeModal } from '@/composables/useCompose'
import { useFeed } from '@/composables/useFeed'
import { useLayout } from '@/composables/useLayout'
import { getErrorMessage } from '@/lib/http'
import { peopleLabel, ownerName } from '@/utils/circles'
import { primaryBlockButton, secondaryButton } from '@/utils/form'

const MEMBER_PREVIEW = 5

const router = useRouter()
const { sheet, closeSheet, openEditor } = useCircleDialogs()
const { circles } = useCircleList()
const { mute, leave } = useCircleActions()
const { setFeed } = useFeed()
const composer = useComposeModal()
const { isCompact } = useLayout()

const target = computed(() => sheet.value)
const checking = useCircleRefresh(() => target.value?.id ?? null)
const circle = computed(() => circles.value.find((item) => item.id === target.value?.id) ?? null)
const members = useCircleMembers(() => circle.value?.id ?? null)
const confirmLeave = ref(false)
const reporting = ref(false)
const allMembers = ref(false)
const shownMembers = computed(() => {
  const list = members.data.value ?? []
  return allMembers.value ? list : list.slice(0, MEMBER_PREVIEW)
})
const hiddenMembers = computed(() => (members.data.value?.length ?? 0) - shownMembers.value.length)

const owner = computed(() => circle.value?.owner ?? target.value?.owner ?? null)
const name = computed(() => circle.value?.name ?? target.value?.name ?? '')
const ownerLabel = computed(() => (owner.value ? ownerName({ owner: owner.value }) : 'Someone'))
const byline = computed(() => {
  const value = circle.value
  if (!value) {
    return `${ownerLabel.value}'s circle`
  }
  return `${value.is_owner ? 'Your circle' : `${ownerLabel.value}'s circle`} · ${peopleLabel(value.members_count)}`
})
const about = computed(() => {
  const value = circle.value
  if (!value) {
    return 'Only people in this circle can like and comment on its posts.'
  }
  if (value.is_owner) {
    return 'People you add see its name and that you made it. Nobody else can see who is in it.'
  }
  return `You'll see ${ownerLabel.value}'s circle posts in your Circles feed. Only people in this circle can like and comment on them.`
})
const muted = computed({
  get: () => !!circle.value?.muted,
  set: () => {
    if (circle.value) {
      mute.mutate(circle.value)
    }
  },
})
const error = computed(() => {
  const failure = mute.error.value ?? leave.error.value
  return failure ? getErrorMessage(failure) : ''
})

function seePosts() {
  if (!circle.value) {
    return
  }
  setFeed('circles', circle.value.id)
  closeSheet()
  router.push({ name: 'home' })
  window.scrollTo({ top: 0 })
}

function onPeopleClick(event: MouseEvent) {
  if ((event.target as HTMLElement | null)?.closest('a')) {
    closeSheet()
  }
}

function edit() {
  const value = circle.value
  closeSheet()
  if (value) {
    openEditor(value)
  }
}

function share() {
  const value = circle.value
  closeSheet()
  if (value) {
    composer.openCircle(value)
  }
}

function onLeave() {
  if (!circle.value) {
    return
  }
  leave.mutate(circle.value, {
    onSuccess: () => {
      confirmLeave.value = false
      closeSheet()
    },
  })
}
</script>

<template>
  <ModalShell
    v-if="target"
    :label="name"
    :padding="isCompact ? 'p-0' : 'p-6'"
    :panel="isCompact ? 'w-full self-end' : 'w-full max-w-[420px]'"
    @close="closeSheet"
  >
    <section
      class="flex max-h-[85dvh] w-full flex-col gap-4 overflow-y-auto bg-surface px-6 pb-7"
      :class="isCompact ? 'rounded-t-[28px] pt-3' : 'rounded-tile pt-2'"
      data-circle-sheet
    >
      <span v-if="isCompact" aria-hidden="true" class="h-[5px] w-10 shrink-0 self-center rounded-full bg-line" />
      <header class="flex items-start gap-3" :class="isCompact ? '' : '-mr-3 pt-2'">
        <div class="flex min-w-0 flex-1 flex-col gap-2.5 pt-2">
          <CircleAvatars
            :avatars="circle?.avatars ?? (owner?.avatar ? [owner.avatar] : [])"
            :size="40"
            ring="border-surface"
          />
          <div class="flex min-w-0 flex-col gap-0.5">
            <h2 class="truncate font-display text-title">{{ name }}</h2>
            <p class="truncate text-small text-mute">{{ byline }}</p>
          </div>
        </div>
        <IconButton v-if="!isCompact" icon="close" label="Close" @click="closeSheet" />
      </header>

      <p v-if="checking" role="status" class="text-[15px] text-mute">Loading</p>
      <p v-else class="text-[15px] leading-[1.45] text-ink-soft">{{ about }}</p>

      <template v-if="circle">
        <div class="flex flex-col gap-2">
          <button type="button" :class="primaryBlockButton" @click="seePosts">See circle posts</button>
          <div v-if="circle.is_owner" class="flex gap-2">
            <button type="button" :class="secondaryButton" class="flex-1" @click="edit">Edit circle</button>
            <button type="button" :class="secondaryButton" class="flex-1" @click="share">Share with it</button>
          </div>
        </div>

        <div v-if="!circle.is_owner" class="flex flex-col">
          <SwitchRow
            v-model="muted"
            label="Mute this circle"
            hint="No new post dot for it, and it moves to the end of your circles."
            :disabled="mute.isPending.value"
          />
          <button
            type="button"
            class="flex min-h-touch items-center text-left text-[15px] font-semibold text-like"
            @click="confirmLeave = true"
          >
            Leave circle
          </button>
          <button
            v-if="owner"
            type="button"
            class="flex min-h-touch items-center text-left text-[15px]"
            @click="reporting = true"
          >
            Report
          </button>
        </div>

        <p v-if="error" role="alert" class="text-caption text-like">{{ error }}</p>

        <section class="flex flex-col border-t border-line pt-3" aria-labelledby="circle-sheet-people">
          <h3 id="circle-sheet-people" class="pb-1 text-small font-semibold text-mute">People in it</h3>
          <p v-if="members.isPending.value" class="py-2 text-caption text-mute">Loading</p>
          <p v-else-if="members.isError.value" class="py-2 text-caption text-mute">People didn't load.</p>
          <p v-else-if="!members.data.value?.length" class="py-2 text-caption text-mute">Nobody yet.</p>
          <ul v-else class="flex flex-col" @click="onPeopleClick">
            <li v-for="person in shownMembers" :key="person.id">
              <AccountRow
                :name="person.acct"
                :avatar="person.avatar"
                :sub="person.display_name && person.display_name !== person.username ? person.display_name : ''"
                :to="{ name: 'profile', params: { username: person.acct } }"
                :size="36"
              />
            </li>
          </ul>
          <button
            v-if="hiddenMembers > 0"
            type="button"
            class="flex min-h-touch items-center self-start text-small font-semibold text-accent"
            @click="allMembers = true"
          >
            Show {{ hiddenMembers }} more
          </button>
        </section>
      </template>
    </section>
  </ModalShell>

  <ConfirmModal
    v-if="confirmLeave && circle"
    :title="`Leave ${circle.name}?`"
    :body="`You won't see its posts anymore. ${ownerLabel} would have to add you again.`"
    confirm-label="Leave"
    pending-label="Leaving"
    tone="danger"
    :pending="leave.isPending.value"
    :error="leave.isError.value ? getErrorMessage(leave.error.value) : ''"
    @confirm="onLeave"
    @close="confirmLeave = false"
  />

  <ReportModal
    v-if="reporting && owner"
    object-type="user"
    :object-id="owner.id"
    :name="owner.acct"
    noun="circle"
    @close="reporting = false"
  />
</template>
