<script setup lang="ts">
import { useMutation, useQuery, useQueryClient } from '@tanstack/vue-query'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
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

const { t } = useI18n()

const CONTEXT_LABELS = computed<Record<FilterContext, string>>(() => ({
  home: t('webui.common.home'),
  public: t('webui.settings.filters.context_public'),
  tags: t('webui.common.hashtags'),
}))

const ACTION_LABELS = computed<Record<FilterAction, string>>(() => ({
  warn: t('webui.settings.filters.action_warn'),
  blur: t('webui.settings.filters.action_blur'),
  hide: t('webui.common.hide'),
}))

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
    ACTION_LABELS.value[filter.filter_action] ?? filter.filter_action,
    filter.context.map((context) => CONTEXT_LABELS.value[context] ?? context).join(', '),
  ]
  if (filter.expires_at) {
    parts.push(t('webui.settings.filters.ends', { date: formatDate(filter.expires_at) }))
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
    :title="t('webui.settings.filters.title')"
    :description="t('webui.settings.filters.description')"
  >
    <button type="button" :class="isDock ? primaryBlockButton : [primaryButton, 'self-start']" @click="creating = true">
      {{ t('webui.settings.filters.new_filter') }}
    </button>

    <SettingsSkeleton v-if="query.isPending.value" :rows="3" />
    <SettingsLoadError v-else-if="query.isError.value" @retry="query.refetch()" />
    <p v-else-if="filters.length === 0" class="py-4 text-mute">{{ t('webui.settings.filters.empty') }}</p>

    <ul v-else class="flex flex-col divide-y divide-line border-y border-line">
      <li v-for="filter in filters" :key="filter.id" class="flex min-h-[72px] items-center gap-3 py-2">
        <button type="button" class="flex min-w-0 flex-1 flex-col gap-1 text-left" @click="editing = filter">
          <span class="truncate text-[15px] font-semibold">{{ filter.title }}</span>
          <span class="truncate text-caption text-mute">
            {{ filter.keywords.map((keyword) => keyword.keyword).join(', ') }}
          </span>
          <span class="truncate text-caption text-mute">{{ summary(filter) }}</span>
        </button>
        <DropdownMenu :label="t('webui.settings.filters.options_for', { title: filter.title })" :title="filter.title">
          <template #trigger="{ toggle, expanded }">
            <IconButton
              icon="ellipsis-horizontal"
              :label="t('webui.settings.filters.options_for', { title: filter.title })"
              :aria-expanded="expanded"
              aria-haspopup="menu"
              @click="toggle"
            />
          </template>
          <DropdownItem icon="create-outline" @select="editing = filter">{{ t('webui.common.edit') }}</DropdownItem>
          <DropdownItem icon="trash-outline" tone="danger" @select="askDelete(filter)">
            {{ t('webui.common.delete') }}
          </DropdownItem>
        </DropdownMenu>
      </li>
    </ul>
  </SettingsPage>

  <FilterModal v-if="creating" @close="creating = false" />
  <FilterModal v-if="editing" :filter="editing" @close="editing = null" />

  <ConfirmModal
    v-if="deleting"
    :title="t('webui.settings.filters.delete_title')"
    :body="t('webui.settings.filters.delete_body', { title: deleting.title })"
    :confirm-label="t('webui.common.delete')"
    :pending-label="t('webui.common.deleting')"
    tone="danger"
    :pending="remove.isPending.value"
    :error="remove.isError.value ? getErrorMessage(remove.error.value) : ''"
    @confirm="confirmDelete"
    @close="deleting = null"
  />
</template>
