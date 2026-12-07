<script setup lang="ts">
import { useMutation, useQueryClient } from '@tanstack/vue-query'
import { ref } from 'vue'
import { keys } from '@/api/keys'
import AccountRow from '@/components/AccountRow.vue'
import SettingsList from '@/components/Settings/SettingsList.vue'
import { useSettingsList } from '@/composables/useSettings'
import { getErrorMessage } from '@/lib/http'
import type { Paginated } from '@/lib/pagination'
import type { Account, Relationship } from '@/types/pixelfed'
import { secondaryButton } from '@/utils/form'

const props = defineProps<{
  listKey: string
  fetchPage: (pageUrl: string | null) => Promise<Paginated<Account>>
  action: (id: string) => Promise<Relationship>
  actionLabel: string
  empty: string
}>()

const queryClient = useQueryClient()
const list = useSettingsList(keys.settingsList('privacy', props.listKey), props.fetchPage)
const failure = ref('')

const mutation = useMutation({
  mutationFn: (account: Account) => props.action(account.id),
  onSuccess: (relationship, account) => {
    failure.value = ''
    list.removeWhere((item) => item.id === account.id)
    queryClient.setQueryData(keys.relationship(account.id), relationship)
  },
  onError: (error) => {
    failure.value = getErrorMessage(error)
  },
})
</script>

<template>
  <p v-if="failure" class="text-small text-like" role="alert">{{ failure }}</p>

  <SettingsList
    :pending="list.query.isPending.value"
    :error="list.query.isError.value"
    :count="list.items.value.length"
    :has-more="list.query.hasNextPage.value"
    :loading-more="list.query.isFetchingNextPage.value"
    :empty="empty"
    @more="list.query.fetchNextPage()"
    @retry="list.query.refetch()"
  >
    <AccountRow
      v-for="account in list.items.value"
      :key="account.id"
      :name="account.acct"
      :avatar="account.avatar"
      :sub="account.display_name"
      :emojis="account.emojis"
      :to="{ name: 'profile', params: { username: account.acct } }"
      :size="44"
      class="min-h-[68px]"
    >
      <button
        type="button"
        :class="secondaryButton"
        :disabled="mutation.isPending.value && mutation.variables.value?.id === account.id"
        @click="mutation.mutate(account)"
      >
        {{ actionLabel }}
      </button>
    </AccountRow>
  </SettingsList>
</template>
