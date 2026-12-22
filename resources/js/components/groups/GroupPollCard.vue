<script setup lang="ts">
import { computed, ref, useId } from 'vue'
import { useI18n } from 'vue-i18n'
import AppIcon from '@/components/AppIcon.vue'
import GroupPollVotersModal from '@/components/groups/GroupPollVotersModal.vue'
import { useVoteGroupPoll } from '@/composables/useGroups'
import { useSession } from '@/composables/useSession'
import { getErrorMessage } from '@/lib/http'
import type { GroupPoll, GroupPost } from '@/types/groups'
import { formatCount, timeAgo } from '@/utils/format'
import { pollShares, pollTimeLeft } from '@/utils/groupPolls'

const props = withDefaults(
  defineProps<{
    post: GroupPost
    poll: GroupPoll
    canInteract?: boolean
  }>(),
  {
    canInteract: false,
  },
)

const { t } = useI18n()
const { user } = useSession()
const vote = useVoteGroupPoll()
const uid = useId()

const picked = ref<number[]>([])
const peeking = ref(false)
const showVoters = ref(false)
const error = ref('')

const isAuthor = computed(() => !!user.value && user.value.id === props.post.account.id)
const canVote = computed(() => props.canInteract && !props.poll.voted && !props.poll.expired && !isAuthor.value)
const showResults = computed(() => !canVote.value || peeking.value)
const shares = computed(() => pollShares(props.poll))
const top = computed(() => Math.max(0, ...props.poll.options.map((option) => option.votes_count)))
const people = computed(() =>
  t(
    'webui.groups.group_poll_card.people_voted',
    { count: formatCount(props.poll.voters_count) },
    props.poll.voters_count,
  ),
)
const status = computed(() => {
  if (props.poll.expired) {
    return props.poll.expires_at
      ? t('webui.groups.group_poll_card.ended_ago', { time: timeAgo(props.poll.expires_at) })
      : t('webui.groups.group_poll_card.ended')
  }
  return pollTimeLeft(props.poll)
})
const visibility = computed(() => {
  if (props.poll.voters === 'public') {
    return { icon: 'eye-outline' as const, label: t('webui.groups.group_poll_card.public_votes') }
  }
  if (props.poll.voters === 'author') {
    return {
      icon: 'person-outline' as const,
      label: isAuthor.value
        ? t('webui.groups.group_poll_card.author_own')
        : t('webui.groups.group_poll_card.author_other', { name: props.post.account.username }),
    }
  }
  return { icon: 'lock-closed-outline' as const, label: t('webui.groups.group_poll_card.private_votes') }
})

function toggle(index: number) {
  error.value = ''
  if (!props.poll.multiple) {
    picked.value = [index]
    return
  }
  picked.value = picked.value.includes(index)
    ? picked.value.filter((item) => item !== index)
    : [...picked.value, index].toSorted((a, b) => a - b)
}

function submit() {
  if (!picked.value.length || vote.isPending.value) {
    return
  }
  error.value = ''
  vote.mutate(
    { post: props.post, choices: picked.value },
    {
      onSuccess: () => {
        picked.value = []
        peeking.value = false
      },
      onError: (err) => {
        error.value = getErrorMessage(err, t('webui.groups.group_poll_card.vote_failed'))
      },
    },
  )
}
</script>

<template>
  <div class="flex flex-col gap-2.5" data-group-poll>
    <p
      v-if="canVote && !peeking && poll.voters === 'public'"
      class="flex items-start gap-2.5 rounded-2xl bg-accent/10 px-3.5 py-2.5 text-[13px] leading-[1.45]"
      data-poll-public-notice
    >
      <AppIcon name="eye-outline" :size="17" class="mt-px shrink-0" />
      <span>
        <strong class="font-semibold">{{ t('webui.groups.group_poll_card.public_notice_title') }}</strong>
        {{ t('webui.groups.group_poll_card.public_notice') }}
      </span>
    </p>

    <fieldset v-if="!showResults" class="flex flex-col gap-2" :aria-describedby="`${uid}-meta`">
      <legend class="sr-only">
        {{ poll.multiple ? t('webui.groups.group_poll_card.pick_many') : t('webui.groups.group_poll_card.pick_one') }}
      </legend>
      <label
        v-for="(option, index) in poll.options"
        :key="index"
        class="flex min-h-[46px] cursor-pointer items-center gap-3 rounded-2xl px-3.5 text-[15px] font-semibold ring-inset has-focus-visible:ring-2 has-focus-visible:ring-accent"
        :class="picked.includes(index) ? 'ring-2 ring-accent' : 'ring-1 ring-line hover:bg-tile'"
        data-poll-option
      >
        <input
          :type="poll.multiple ? 'checkbox' : 'radio'"
          :name="`${uid}-choice`"
          :checked="picked.includes(index)"
          class="size-5 shrink-0 accent-accent"
          @change="toggle(index)"
        />
        <span class="min-w-0 flex-1 break-words">{{ option.title }}</span>
      </label>
    </fieldset>

    <ul v-else class="flex flex-col gap-2" :aria-describedby="`${uid}-meta`" data-poll-results>
      <li
        v-for="(option, index) in poll.options"
        :key="index"
        class="relative flex min-h-[46px] items-center gap-2 overflow-hidden rounded-2xl bg-tile px-3.5 text-[15px]"
        data-poll-result
      >
        <span
          aria-hidden="true"
          class="absolute inset-y-0 left-0 motion-safe:transition-[width] motion-safe:duration-500"
          :class="poll.own_votes.includes(index) ? 'bg-accent/20' : 'bg-screen'"
          :style="{ width: `${shares[index]}%` }"
        />
        <span
          class="relative flex min-w-0 flex-1 items-center gap-1.5 break-words"
          :class="
            poll.own_votes.includes(index) || (poll.expired && option.votes_count === top && top > 0)
              ? 'font-bold'
              : 'font-semibold'
          "
        >
          {{ option.title }}
          <AppIcon
            v-if="poll.own_votes.includes(index)"
            name="checkmark-circle"
            :size="18"
            class="shrink-0 text-accent"
          />
          <AppIcon
            v-if="poll.expired && option.votes_count === top && top > 0"
            name="trophy-outline"
            :size="16"
            class="shrink-0"
          />
          <span v-if="poll.own_votes.includes(index)" class="sr-only">
            {{ t('webui.groups.group_poll_card.your_vote') }}
          </span>
        </span>
        <span class="relative text-[14px] font-bold tabular-nums">{{ shares[index] }}%</span>
        <span class="sr-only">
          {{
            t('webui.groups.group_poll_card.vote_count', { count: formatCount(option.votes_count) }, option.votes_count)
          }}
        </span>
      </li>
    </ul>

    <div v-if="canVote" class="flex items-center justify-between gap-3">
      <button
        type="button"
        class="min-h-touch text-[14px] font-semibold text-accent"
        :aria-pressed="peeking"
        data-poll-peek
        @click="peeking = !peeking"
      >
        {{ peeking ? t('webui.groups.group_poll_card.back_to_voting') : t('webui.groups.group_poll_card.see_results') }}
      </button>
      <button
        v-if="!peeking"
        type="button"
        class="h-10 rounded-full bg-accent px-6 text-[14px] font-semibold text-on-accent disabled:opacity-40"
        :disabled="!picked.length || vote.isPending.value"
        data-poll-vote
        @click="submit"
      >
        {{
          vote.isPending.value
            ? t('webui.groups.group_poll_card.voting')
            : poll.multiple && picked.length
              ? t('webui.groups.group_poll_card.vote_selected', { count: picked.length })
              : t('webui.groups.group_poll_card.vote')
        }}
      </button>
    </div>

    <p v-if="error" role="alert" class="text-small text-like">{{ error }}</p>

    <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1.5">
      <p :id="`${uid}-meta`" class="flex flex-wrap items-center gap-x-1.5 text-small text-mute" data-poll-meta>
        <span v-if="poll.expired">{{ t('webui.groups.group_poll_card.final_results') }} ·</span>
        <span>{{ people }}</span>
        <template v-if="status">
          <span aria-hidden="true">·</span>
          <span>{{ status }}</span>
        </template>
        <span aria-hidden="true">·</span>
        <span class="inline-flex items-center gap-1">
          <AppIcon :name="visibility.icon" :size="13" />
          {{ visibility.label }}
        </span>
      </p>
      <button
        v-if="poll.can_see_voters && poll.voters_count > 0"
        type="button"
        class="h-8 rounded-full bg-tile px-3.5 text-[13px] font-semibold hover:bg-screen"
        data-poll-see-voters
        @click="showVoters = true"
      >
        {{ t('webui.groups.group_poll_card.see_voters') }}
      </button>
    </div>

    <p
      v-if="poll.remote && canVote && !peeking"
      class="flex items-start gap-2.5 rounded-2xl bg-tile px-3.5 py-2.5 text-[13px] leading-[1.45]"
      data-poll-remote
    >
      <AppIcon name="information-circle-outline" :size="17" class="mt-px shrink-0" />
      <span>
        {{
          post.origin?.domain
            ? t('webui.groups.group_poll_card.remote_hint', { domain: post.origin.domain })
            : t('webui.groups.group_poll_card.remote_hint_unknown')
        }}
      </span>
    </p>
  </div>

  <GroupPollVotersModal v-if="showVoters" :post="post" :poll="poll" @close="showVoters = false" />
</template>
