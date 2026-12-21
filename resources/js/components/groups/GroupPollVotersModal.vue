<script setup lang="ts">
import { computed, ref, useId } from 'vue'
import { useI18n } from 'vue-i18n'
import AccountRow from '@/components/AccountRow.vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import { useGroupPollVoters } from '@/composables/useGroups'
import type { GroupPoll, GroupPost } from '@/types/groups'
import { formatCount } from '@/utils/format'

const props = defineProps<{
  post: GroupPost
  poll: GroupPoll
}>()

const emit = defineEmits<{
  close: []
}>()

const { t } = useI18n()
const uid = useId()
const initial = props.poll.own_votes[0] ?? props.poll.options.findIndex((option) => option.votes_count > 0)
const choice = ref(Math.max(0, initial))
const list = useGroupPollVoters(
  () => props.post,
  () => choice.value,
)

const voters = computed(() => list.data.value?.pages.flatMap((page) => page.data) ?? [])
const hidden = computed(() => list.data.value?.pages[0]?.meta.hidden ?? 0)

function onTabKey(event: KeyboardEvent) {
  const total = props.poll.options.length
  const step = event.key === 'ArrowRight' ? 1 : event.key === 'ArrowLeft' ? -1 : 0
  if (!step) {
    return
  }
  event.preventDefault()
  choice.value = (choice.value + step + total) % total
  document.getElementById(`${uid}-tab-${choice.value}`)?.focus()
}

function onScroll(event: Event) {
  const el = event.target as HTMLElement
  if (
    el.scrollTop + el.clientHeight >= el.scrollHeight - 200 &&
    list.hasNextPage.value &&
    !list.isFetchingNextPage.value
  ) {
    list.fetchNextPage()
  }
}
</script>

<template>
  <ModalShell
    :label="t('webui.groups.group_poll_voters_modal.title')"
    panel="w-full max-w-[440px]"
    @close="emit('close')"
  >
    <div class="flex h-[min(600px,calc(100dvh-3rem))] w-full flex-col overflow-hidden rounded-2xl bg-surface">
      <header class="relative flex h-14 shrink-0 items-center justify-center border-b border-line">
        <h2 class="text-[16px] font-semibold">{{ t('webui.groups.group_poll_voters_modal.title') }}</h2>
        <span class="absolute top-1.5 right-1.5">
          <IconButton icon="close" :label="t('webui.common.close')" @click="emit('close')" />
        </span>
      </header>

      <div
        role="tablist"
        :aria-label="t('webui.groups.group_poll_voters_modal.answers_label')"
        class="flex shrink-0 gap-1.5 overflow-x-auto border-b border-line px-4 py-3"
        @keydown="onTabKey"
      >
        <button
          v-for="(option, index) in poll.options"
          :id="`${uid}-tab-${index}`"
          :key="index"
          type="button"
          role="tab"
          :aria-selected="choice === index"
          :aria-controls="`${uid}-panel`"
          :tabindex="choice === index ? 0 : -1"
          class="flex h-8 shrink-0 items-center gap-1.5 rounded-full px-3 text-[13px] font-semibold whitespace-nowrap"
          :class="choice === index ? 'bg-ink text-bg' : 'bg-tile hover:bg-screen'"
          data-poll-voters-tab
          @click="choice = index"
        >
          {{ option.title }}
          <span :class="choice === index ? 'opacity-70' : 'text-mute'">{{ formatCount(option.votes_count) }}</span>
        </button>
      </div>

      <div
        :id="`${uid}-panel`"
        role="tabpanel"
        :aria-labelledby="`${uid}-tab-${choice}`"
        class="flex min-h-0 flex-1 flex-col overflow-y-auto px-4 py-2"
        @scroll.passive="onScroll"
      >
        <div
          v-if="list.isPending.value"
          class="flex animate-pulse flex-col gap-4 py-3 motion-reduce:animate-none"
          aria-hidden="true"
        >
          <div v-for="n in 4" :key="n" class="flex items-center gap-3">
            <span class="size-11 rounded-full bg-tile" />
            <span class="h-3.5 flex-1 rounded-full bg-tile" />
          </div>
        </div>
        <div v-else-if="list.isError.value" class="flex flex-col items-center gap-2 py-8 text-center text-mute">
          <p>{{ t('webui.groups.group_poll_voters_modal.load_failed') }}</p>
          <button type="button" class="min-h-touch font-semibold text-accent" @click="list.refetch()">
            {{ t('webui.common.try_again') }}
          </button>
        </div>
        <template v-else>
          <p v-if="voters.length === 0 && hidden === 0" class="py-8 text-center text-mute">
            {{ t('webui.groups.group_poll_voters_modal.empty') }}
          </p>
          <ul v-else class="flex flex-col" data-poll-voters-list>
            <li v-for="voter in voters" :key="voter.id">
              <AccountRow
                :name="voter.account.acct"
                :avatar="voter.account.avatar"
                :sub="voter.account.display_name"
                :emojis="voter.account.emojis"
                :to="{ name: 'profile', params: { username: voter.account.acct } }"
                :size="44"
                class="min-h-[60px]"
              />
            </li>
          </ul>
          <p v-if="hidden" class="py-3 text-small leading-[1.45] text-pretty text-mute" data-poll-voters-hidden>
            {{ t('webui.groups.group_poll_voters_modal.hidden_votes', { count: formatCount(hidden) }, hidden) }}
          </p>
        </template>
        <p v-if="list.isFetchingNextPage.value" class="py-3 text-center text-small text-mute">
          {{ t('webui.common.loading_more') }}
        </p>
      </div>
    </div>
  </ModalShell>
</template>
