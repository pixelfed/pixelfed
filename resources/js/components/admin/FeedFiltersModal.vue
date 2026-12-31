<script setup lang="ts">
import { computed, ref } from 'vue'
import { RouterLink } from 'vue-router'
import Avatar from '@/components/Avatar.vue'
import FormField from '@/components/FormField.vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import { useCreateFeedFilter, useDeleteFeedFilter, useFeedFilters } from '@/composables/useAdminTools'
import { getErrorMessage } from '@/lib/http'
import type { FeedFilter } from '@/types/admin'
import { inputClass, secondaryButton } from '@/utils/form'
import { timeAgo } from '@/utils/format'

const emit = defineEmits<{ close: [] }>()

const filters = useFeedFilters(true)
const create = useCreateFeedFilter()
const remove = useDeleteFeedFilter()

const account = ref('')
const note = ref('')
const error = ref('')
const notice = ref('')
const removing = ref<string | null>(null)

const rows = computed(() => filters.data.value?.data ?? [])

function add() {
  const value = account.value.trim()
  if (!value || create.isPending.value) {
    return
  }
  error.value = ''
  create.mutate(
    { account: value, note: note.value.trim() || null },
    {
      onSuccess: (filter) => {
        notice.value = `@${filter.acct} is quietly filtered from feeds.`
        account.value = ''
        note.value = ''
      },
      onError: (failure) => (error.value = getErrorMessage(failure, 'That account could not be filtered.')),
    },
  )
}

function unfilter(filter: FeedFilter) {
  removing.value = filter.id
  error.value = ''
  remove.mutate(filter.id, {
    onSuccess: () => (notice.value = `@${filter.acct} shows in feeds again.`),
    onError: (failure) => (error.value = getErrorMessage(failure, 'That did not work.')),
    onSettled: () => (removing.value = null),
  })
}
</script>

<template>
  <ModalShell label="Filtered from feeds" panel="w-full max-w-[640px]" @close="emit('close')">
    <div class="flex max-h-full w-full flex-col overflow-hidden rounded-tile bg-surface">
      <header class="flex h-16 shrink-0 items-center justify-between gap-3 border-b border-line pr-3 pl-7">
        <h2 class="truncate font-display text-title-sm">Filtered from feeds</h2>
        <IconButton icon="close" label="Close" @click="emit('close')" />
      </header>
      <div class="flex min-h-0 flex-col gap-4 overflow-y-auto px-7 py-5">
        <p class="m-0 text-small text-mute">
          Posts from these accounts stay public but don't show in the public and network feeds, trending or discover.
          The accounts are not told.
        </p>
        <form class="flex flex-col gap-3 rounded-[20px] bg-tile p-4" @submit.prevent="add">
          <FormField label="Account" for="ff-account">
            <input
              id="ff-account"
              v-model="account"
              type="text"
              autocomplete="off"
              autocapitalize="off"
              spellcheck="false"
              placeholder="@username or user@server"
              :class="inputClass"
              class="bg-surface"
            />
          </FormField>
          <FormField label="Note (only staff see this)" for="ff-note">
            <input id="ff-note" v-model="note" type="text" maxlength="500" :class="inputClass" class="bg-surface" />
          </FormField>
          <div class="flex flex-wrap items-center gap-3">
            <span v-if="error" class="flex-1 text-caption text-like" role="alert">{{ error }}</span>
            <button
              type="submit"
              class="ml-auto h-10 rounded-full bg-primary px-5 text-small font-semibold text-on-primary disabled:opacity-40"
              :disabled="!account.trim() || create.isPending.value"
            >
              {{ create.isPending.value ? 'Filtering' : 'Filter quietly' }}
            </button>
          </div>
        </form>
        <p v-if="notice" role="status" class="m-0 rounded-full bg-tile px-4 py-2 text-small font-semibold">
          {{ notice }}
        </p>
        <div v-if="filters.isPending.value" class="flex flex-col gap-2" aria-busy="true">
          <div v-for="n in 3" :key="n" class="h-[56px] rounded-[16px] bg-tile" />
        </div>
        <p v-else-if="!rows.length" class="m-0 text-body text-mute">No accounts are filtered.</p>
        <ul v-else class="m-0 flex list-none flex-col p-0" aria-label="Filtered accounts">
          <li v-for="filter in rows" :key="filter.id" class="flex items-center gap-3 border-b border-line py-3">
            <Avatar :src="filter.avatar" :name="filter.acct" :size="36" />
            <span class="flex min-w-0 flex-1 flex-col leading-tight">
              <RouterLink
                v-if="filter.user_id"
                :to="{ name: 'adminUser', params: { id: filter.user_id } }"
                class="truncate font-semibold"
              >
                @{{ filter.acct }}
              </RouterLink>
              <RouterLink
                v-else-if="!filter.local"
                :to="{ name: 'adminRemoteAccount', params: { id: filter.profile_id } }"
                class="truncate font-semibold"
              >
                @{{ filter.acct }}
              </RouterLink>
              <span v-else class="truncate font-semibold">@{{ filter.acct }}</span>
              <span class="truncate text-caption text-mute">
                {{ filter.local ? 'On this server' : 'Remote' }} · {{ timeAgo(filter.created_at) }}
                <template v-if="filter.note">· {{ filter.note }}</template>
              </span>
            </span>
            <button
              type="button"
              class="h-9 shrink-0 rounded-full px-3 text-caption font-semibold text-accent disabled:opacity-40"
              :aria-label="`Stop filtering @${filter.acct}`"
              :disabled="removing !== null"
              @click="unfilter(filter)"
            >
              Stop filtering
            </button>
          </li>
        </ul>
      </div>
      <footer class="flex shrink-0 justify-end border-t border-line px-7 py-3.5">
        <button type="button" :class="secondaryButton" @click="emit('close')">Done</button>
      </footer>
    </div>
  </ModalShell>
</template>
