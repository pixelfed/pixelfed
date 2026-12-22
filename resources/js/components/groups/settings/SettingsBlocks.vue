<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import { useBlockAccount, useGroupBlocks, useUnblockAccount } from '@/composables/useGroupAdmin'
import { useInfiniteScroll } from '@/composables/useInfiniteScroll'
import { getErrorMessage } from '@/lib/http'
import type { Group, GroupBlock } from '@/types/groups'
import { formatDate } from '@/utils/format'
const { t } = useI18n()

const props = defineProps<{
  group: Group
}>()

const blocks = useGroupBlocks(() => props.group.id)
const block = useBlockAccount(() => props.group.id)
const unblock = useUnblockAccount(() => props.group.id)

const username = ref('')
const failure = ref('')
const acting = ref<string | null>(null)
const sentinel = ref<HTMLElement | null>(null)

const list = computed(() => blocks.data.value?.pages.flatMap((page) => page.data) ?? [])

function add() {
  const value = username.value.trim().replace(/^@/, '')
  if (!value || block.isPending.value) {
    return
  }
  failure.value = ''
  block.mutate(
    { username: value },
    {
      onSuccess: () => {
        username.value = ''
      },
      onError: (error) => {
        failure.value = getErrorMessage(error, t('webui.groups.settings_blocks.block_failed'))
      },
    },
  )
}

function remove(item: GroupBlock) {
  acting.value = item.id
  failure.value = ''
  unblock.mutate(item, {
    onError: (error) => {
      failure.value = getErrorMessage(error, t('webui.groups.settings_blocks.unblock_failed'))
    },
    onSettled: () => {
      acting.value = null
    },
  })
}

useInfiniteScroll(sentinel, () => {
  if (blocks.hasNextPage.value && !blocks.isFetchingNextPage.value) {
    blocks.fetchNextPage()
  }
})
</script>

<template>
  <div class="flex flex-col gap-5">
    <p class="text-[15px] text-pretty text-ink-soft">
      {{ t('webui.groups.settings_blocks.intro') }}
    </p>

    <form class="flex gap-2" @submit.prevent="add">
      <label
        class="flex h-11 min-w-0 flex-1 items-center gap-2 rounded-full bg-tile px-4 text-mute focus-within:text-ink"
      >
        <AppIcon name="ban-outline" :size="18" />
        <span class="sr-only">{{ t('webui.groups.settings_blocks.username_label') }}</span>
        <input
          v-model="username"
          type="text"
          autocomplete="off"
          autocapitalize="none"
          :placeholder="t('webui.groups.settings_blocks.username_placeholder')"
          class="min-w-0 flex-1 bg-transparent text-[15px] text-ink outline-none placeholder:text-mute"
        />
      </label>
      <button
        type="submit"
        class="inline-flex h-11 shrink-0 items-center rounded-full bg-ink px-5 text-[15px] font-semibold text-bg disabled:opacity-40"
        :disabled="!username.trim() || block.isPending.value"
      >
        {{ block.isPending.value ? t('webui.common.blocking') : t('webui.common.block') }}
      </button>
    </form>

    <p v-if="failure" class="text-small text-like" role="alert">{{ failure }}</p>

    <div v-if="blocks.isPending.value" class="flex flex-col gap-4" aria-busy="true">
      <div v-for="index in 3" :key="index" class="flex items-center gap-3">
        <span class="size-10 rounded-full bg-tile" />
        <span class="h-3.5 w-40 rounded-full bg-tile" />
      </div>
    </div>

    <p v-else-if="blocks.isError.value" class="py-6 text-mute">{{ t('webui.groups.settings_blocks.load_failed') }}</p>

    <p v-else-if="list.length === 0" class="rounded-tile bg-tile px-5 py-8 text-center text-mute">
      {{ t('webui.groups.settings_blocks.empty') }}
    </p>

    <ul v-else class="flex flex-col">
      <li v-for="item in list" :key="item.id" class="flex min-h-16 items-center gap-3 border-b border-line py-2">
        <Avatar :src="item.account.avatar" :name="item.account.username" :size="40" />
        <span class="flex min-w-0 flex-1 flex-col leading-[1.3]">
          <span class="truncate font-semibold">{{ item.account.acct }}</span>
          <span class="truncate text-small text-mute">
            {{
              item.reason ||
              (item.created_at
                ? t('webui.groups.settings_blocks.blocked_on', { date: formatDate(item.created_at) })
                : t('webui.common.blocked'))
            }}
          </span>
        </span>
        <button
          type="button"
          class="inline-flex h-9 shrink-0 items-center rounded-full border border-edge px-4 text-small font-semibold disabled:opacity-40"
          :disabled="acting === item.id"
          @click="remove(item)"
        >
          {{ t('webui.common.unblock') }}
        </button>
      </li>
    </ul>

    <div ref="sentinel" class="h-px" />
  </div>
</template>
