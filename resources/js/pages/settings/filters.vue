<script setup lang="ts">
import { useMutation, useQuery, useQueryClient } from '@tanstack/vue-query'
import { computed, ref } from 'vue'
import { deleteFilter, fetchFilters } from '@/api/filters'
import { keys } from '@/api/keys'
import DropdownItem from '@/components/DropdownItem.vue'
import DropdownMenu from '@/components/DropdownMenu.vue'
import IconButton from '@/components/IconButton.vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import FilterModal from '@/components/Settings/FilterModal.vue'
import SettingsLoadError from '@/components/Settings/SettingsLoadError.vue'
import SettingsPage from '@/components/Settings/SettingsPage.vue'
import SettingsSkeleton from '@/components/Settings/SettingsSkeleton.vue'
import { useLayout } from '@/composables/useLayout'
import { getErrorMessage } from '@/lib/http'
import type { CustomFilter, FilterAction, FilterContext } from '@/types/settings'
import { formatDate } from '@/utils/format'
import { primaryBlockButton, primaryButton } from '@/utils/form'

const CONTEXT_LABELS: Record<FilterContext, string> = {
  home: 'Home',
  public: 'Public feeds',
  tags: 'Hashtags',
}

const ACTION_LABELS: Record<FilterAction, string> = {
  warn: 'Warn',
  blur: 'Blur',
  hide: 'Hide',
}

const { active } = useLayout()
const queryClient = useQueryClient()

const query = useQuery({
  queryKey: keys.settings('filters'),
  queryFn: fetchFilters,
})

const editing = ref<CustomFilter | null>(null)
const creating = ref(false)
const deleting = ref<CustomFilter | null>(null)

const remove = useMutation({
  mutationFn: (filter: CustomFilter) => deleteFilter(filter.id),
  onSuccess: (_result, filter) => {
    queryClient.setQueryData<CustomFilter[]>(keys.settings('filters'), (list) =>
      list?.filter((entry) => entry.id !== filter.id),
    )
    queryClient.invalidateQueries({ queryKey: keys.timelines() })
    deleting.value = null
  },
})

const isDock = computed(() => active.value === 'dock')
const filters = computed(() => query.data.value ?? [])

function summary(filter: CustomFilter): string {
  const parts = [
    ACTION_LABELS[filter.filter_action] ?? filter.filter_action,
    filter.context.map((context) => CONTEXT_LABELS[context] ?? context).join(', '),
  ]
  if (filter.expires_at) {
    parts.push(`Ends ${formatDate(filter.expires_at)}`)
  }
  return parts.filter(Boolean).join(' · ')
}

function askDelete(filter: CustomFilter) {
  remove.reset()
  deleting.value = filter
}

function confirmDelete() {
  if (deleting.value) {
    remove.mutate(deleting.value)
  }
}
</script>

<template>
  <SettingsPage
    page="Filters"
    title="Filters"
    description="Hide or warn about posts that contain words or phrases you choose."
  >
    <button type="button" :class="isDock ? primaryBlockButton : [primaryButton, 'self-start']" @click="creating = true">
      New filter
    </button>

    <SettingsSkeleton v-if="query.isPending.value" :rows="3" />
    <SettingsLoadError v-else-if="query.isError.value" @retry="query.refetch()" />
    <p v-else-if="filters.length === 0" class="py-4 text-mute">You don't have any filters yet.</p>

    <ul v-else class="flex flex-col divide-y divide-line border-y border-line">
      <li v-for="filter in filters" :key="filter.id" class="flex min-h-[72px] items-center gap-3 py-2">
        <button type="button" class="flex min-w-0 flex-1 flex-col gap-1 text-left" @click="editing = filter">
          <span class="truncate text-[15px] font-semibold">{{ filter.title }}</span>
          <span class="truncate text-caption text-mute">
            {{ filter.keywords.map((keyword) => keyword.keyword).join(', ') }}
          </span>
          <span class="truncate text-caption text-mute">{{ summary(filter) }}</span>
        </button>
        <DropdownMenu :label="`Options for ${filter.title}`" :title="filter.title">
          <template #trigger="{ toggle, expanded }">
            <IconButton
              icon="ellipsis-horizontal"
              :label="`Options for ${filter.title}`"
              :aria-expanded="expanded"
              aria-haspopup="menu"
              @click="toggle"
            />
          </template>
          <DropdownItem icon="create-outline" @select="editing = filter">Edit</DropdownItem>
          <DropdownItem icon="trash-outline" tone="danger" @select="askDelete(filter)">Delete</DropdownItem>
        </DropdownMenu>
      </li>
    </ul>
  </SettingsPage>

  <FilterModal v-if="creating" @close="creating = false" />
  <FilterModal v-if="editing" :filter="editing" @close="editing = null" />

  <ConfirmModal
    v-if="deleting"
    title="Delete filter"
    :body="`Posts matching “${deleting.title}” will show up normally again.`"
    confirm-label="Delete"
    pending-label="Deleting"
    tone="danger"
    :pending="remove.isPending.value"
    :error="remove.isError.value ? getErrorMessage(remove.error.value) : ''"
    @confirm="confirmDelete"
    @close="deleting = null"
  />
</template>
