<script setup lang="ts">
import { isAxiosError } from 'axios'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AccountRow from '@/components/AccountRow.vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import { useGroupCommentLikes, useGroupPostLikes } from '@/composables/useGroups'
import { getErrorMessage } from '@/lib/http'

const props = withDefaults(
  defineProps<{
    groupId: string
    postId?: string | null
    commentId?: string | null
  }>(),
  {
    postId: null,
    commentId: null,
  },
)

const emit = defineEmits<{
  close: []
}>()

const { t } = useI18n()

const list = props.commentId
  ? useGroupCommentLikes(
      () => props.groupId,
      () => props.commentId ?? '',
    )
  : useGroupPostLikes(
      () => props.groupId,
      () => props.postId ?? '',
    )

const accounts = computed(() => list.data.value?.pages.flatMap((page) => page.data) ?? [])
const hidden = computed(() =>
  isAxiosError(list.error.value) && list.error.value.response?.status === 403
    ? getErrorMessage(list.error.value, t('webui.groups.group_likes_modal.members_private'))
    : '',
)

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
  <ModalShell :label="t('webui.groups.group_likes_modal.title')" panel="w-full max-w-[420px]" @close="emit('close')">
    <div class="flex h-[min(560px,calc(100dvh-3rem))] w-full flex-col overflow-hidden rounded-2xl bg-surface">
      <header class="relative flex h-14 shrink-0 items-center justify-center border-b border-line">
        <h2 class="text-[16px] font-semibold">{{ t('webui.groups.group_likes_modal.title') }}</h2>
        <span class="absolute top-1.5 right-1.5">
          <IconButton icon="close" :label="t('webui.common.close')" @click="emit('close')" />
        </span>
      </header>

      <div class="flex min-h-0 flex-1 flex-col overflow-y-auto px-4 py-2" @scroll.passive="onScroll">
        <div
          v-if="list.isPending.value"
          class="flex animate-pulse flex-col gap-4 py-3 motion-reduce:animate-none"
          aria-hidden="true"
        >
          <div v-for="n in 5" :key="n" class="flex items-center gap-3">
            <span class="size-11 rounded-full bg-tile" />
            <span class="h-3.5 flex-1 rounded-full bg-tile" />
          </div>
        </div>
        <p v-else-if="hidden" class="py-8 text-center text-pretty text-mute" data-likes-hidden>
          {{ hidden }}
        </p>
        <div v-else-if="list.isError.value" class="flex flex-col items-center gap-2 py-8 text-center text-mute">
          <p>{{ t('webui.groups.group_likes_modal.load_failed') }}</p>
          <button type="button" class="min-h-touch font-semibold text-accent" @click="list.refetch()">
            {{ t('webui.common.try_again') }}
          </button>
        </div>
        <p v-else-if="accounts.length === 0" class="py-8 text-center text-mute">
          {{ t('webui.groups.group_likes_modal.empty') }}
        </p>
        <ul v-else class="flex flex-col">
          <li v-for="account in accounts" :key="account.id">
            <AccountRow
              :name="account.acct"
              :avatar="account.avatar"
              :sub="account.display_name"
              :emojis="account.emojis"
              :to="{ name: 'profile', params: { username: account.acct } }"
              :size="44"
              class="min-h-[60px]"
            />
          </li>
        </ul>
        <p v-if="list.isFetchingNextPage.value" class="py-3 text-center text-small text-mute">
          {{ t('webui.common.loading_more') }}
        </p>
      </div>
    </div>
  </ModalShell>
</template>
