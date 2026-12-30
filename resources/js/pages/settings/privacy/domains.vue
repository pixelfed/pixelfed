<script setup lang="ts">
import { useMutation, useQueryClient } from '@tanstack/vue-query'
import { computed, ref } from 'vue'
import { keys } from '@/api/keys'
import { blockDomain, fetchDomainBlocks, unblockDomain } from '@/api/relationships'
import AppIcon from '@/components/AppIcon.vue'
import FormField from '@/components/FormField.vue'
import SettingsList from '@/components/Settings/SettingsList.vue'
import SettingsPage from '@/components/Settings/SettingsPage.vue'
import { useSettingsList } from '@/composables/useSettings'
import { getErrorMessage } from '@/lib/http'
import { inputClass, primaryButton, secondaryButton } from '@/utils/form'

const queryClient = useQueryClient()
const listKey = keys.settingsList('privacy', 'domains')
const list = useSettingsList(listKey, fetchDomainBlocks)

const domain = ref('')
const failure = ref('')

const block = useMutation({
  mutationFn: blockDomain,
  onSuccess: () => {
    domain.value = ''
    queryClient.invalidateQueries({ queryKey: listKey })
    queryClient.invalidateQueries({ queryKey: keys.suggestions() })
  },
})

const unblock = useMutation({
  mutationFn: unblockDomain,
  onSuccess: (_result, value) => {
    failure.value = ''
    list.removeWhere((item) => item === value)
    queryClient.invalidateQueries({ queryKey: keys.suggestions() })
  },
  onError: (error) => {
    failure.value = getErrorMessage(error)
  },
})

const blockError = computed(() => (block.isError.value ? getErrorMessage(block.error.value) : ''))
const canBlock = computed(() => domain.value.trim().includes('.') && !block.isPending.value)

function submit() {
  if (canBlock.value) {
    block.mutate(domain.value)
  }
}
</script>

<template>
  <SettingsPage
    page="Blocked servers"
    title="Blocked servers"
    description="Block a whole server to hide its posts and notifications and stop its accounts from following you."
  >
    <form aria-label="Block a server" @submit.prevent="submit">
      <FormField label="Server" for="block-domain" :error="blockError">
        <div class="flex items-center gap-3">
          <input
            id="block-domain"
            v-model="domain"
            type="text"
            inputmode="url"
            autocapitalize="off"
            autocomplete="off"
            spellcheck="false"
            placeholder="example.social"
            :class="[inputClass, 'min-w-0 flex-1']"
          />
          <button type="submit" :class="primaryButton" :disabled="!canBlock">
            {{ block.isPending.value ? 'Blocking' : 'Block' }}
          </button>
        </div>
      </FormField>
    </form>

    <p v-if="failure" class="text-small text-like" role="alert">{{ failure }}</p>

    <SettingsList
      :pending="list.query.isPending.value"
      :error="list.query.isError.value"
      :count="list.items.value.length"
      :has-more="list.query.hasNextPage.value"
      :loading-more="list.query.isFetchingNextPage.value"
      :avatars="false"
      empty="You haven't blocked any servers."
      @more="list.query.fetchNextPage()"
      @retry="list.query.refetch()"
    >
      <div v-for="item in list.items.value" :key="item" class="flex min-h-[60px] items-center gap-3">
        <AppIcon name="earth-outline" :size="22" class="shrink-0 text-mute" />
        <span class="min-w-0 flex-1 truncate text-[15px] font-semibold">{{ item }}</span>
        <button
          type="button"
          :class="secondaryButton"
          :disabled="unblock.isPending.value && unblock.variables.value === item"
          @click="unblock.mutate(item)"
        >
          Unblock
        </button>
      </div>
    </SettingsList>
  </SettingsPage>
</template>
