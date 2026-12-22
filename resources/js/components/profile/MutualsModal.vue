<script setup lang="ts">
import { useQuery } from '@tanstack/vue-query'
import { computed, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'
import { fetchMutuals } from '@/api/accounts'
import { keys } from '@/api/keys'
import AccountRow from '@/components/AccountRow.vue'
import FollowButton from '@/components/FollowButton.vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import type { Account } from '@/types/pixelfed'

const props = defineProps<{
  account: Account
}>()

const emit = defineEmits<{
  close: []
}>()

const { t } = useI18n()
const route = useRoute()

const query = useQuery({
  queryKey: computed(() => [...keys.account(props.account.id), 'mutuals']),
  queryFn: () => fetchMutuals(props.account.id),
  staleTime: 60_000,
})

const accounts = computed(() => query.data.value ?? [])

watch(
  () => route.fullPath,
  () => emit('close'),
)
</script>

<template>
  <ModalShell :label="t('webui.profile.mutuals.dialog_label')" panel="w-full max-w-[420px]" @close="emit('close')">
    <div class="flex max-h-[min(640px,100%)] w-full flex-col overflow-hidden rounded-tile bg-surface">
      <header class="flex h-14 shrink-0 items-center justify-between border-b border-line pr-2 pl-5">
        <h2 class="text-[16px] font-semibold">{{ t('webui.profile.mutuals.title') }}</h2>
        <IconButton icon="close" :label="t('webui.common.close')" @click="emit('close')" />
      </header>
      <p class="shrink-0 px-5 pt-3 text-caption text-mute">
        {{ t('webui.profile.mutuals.subtitle', { acct: account.acct }) }}
      </p>
      <div class="min-h-0 flex-1 overflow-y-auto px-5 py-2">
        <div
          v-if="query.isPending.value"
          role="status"
          :aria-label="t('webui.common.loading')"
          class="flex flex-col gap-3 py-2"
        >
          <div v-for="n in 3" :key="n" aria-hidden="true" class="flex items-center gap-3">
            <span class="size-9 animate-pulse rounded-full bg-tile motion-reduce:animate-none" />
            <span class="h-3 w-32 animate-pulse rounded-full bg-tile motion-reduce:animate-none" />
          </div>
        </div>
        <p v-else-if="query.isError.value" class="py-6 text-center text-mute">
          {{ t('webui.profile.mutuals.load_failed') }}
          <button type="button" class="font-semibold text-accent" @click="query.refetch()">
            {{ t('webui.common.try_again') }}
          </button>
        </p>
        <ul v-else class="flex flex-col">
          <li v-for="item in accounts" :key="item.id">
            <AccountRow
              :name="item.acct"
              :avatar="item.avatar"
              :sub="item.display_name"
              :emojis="item.emojis"
              :to="{ name: 'profile', params: { username: item.acct } }"
            >
              <FollowButton :account="item" />
            </AccountRow>
          </li>
        </ul>
      </div>
    </div>
  </ModalShell>
</template>
