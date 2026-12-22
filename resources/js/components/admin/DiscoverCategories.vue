<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import DiscoverCategoryModal from '@/components/admin/DiscoverCategoryModal.vue'
import IconButton from '@/components/IconButton.vue'
import { useDiscoverCategories, useOrderDiscoverCategories } from '@/composables/useAdminTools'
import { getErrorMessage } from '@/lib/http'
import type { DiscoverCategory } from '@/types/admin'
import { secondaryButton, textButton } from '@/utils/form'

const emit = defineEmits<{
  notice: [message: string]
  ready: []
}>()

const { t } = useI18n()
const categories = useDiscoverCategories()
const order = useOrderDiscoverCategories()

const editing = ref<DiscoverCategory | 'new' | null>(null)

const rows = computed(() => categories.data.value?.data ?? [])

watch(
  () => categories.isPending.value,
  (pending) => {
    if (!pending) {
      emit('ready')
    }
  },
  { immediate: true },
)

function move(index: number, by: -1 | 1) {
  const ids = rows.value.map((c) => c.id)
  const target = index + by
  if (target < 0 || target >= ids.length || order.isPending.value) {
    return
  }
  ;[ids[index], ids[target]] = [ids[target], ids[index]]
  order.mutate(ids, {
    onError: (failure) => emit('notice', getErrorMessage(failure, t('webui.admin.discover_categories.order_error'))),
  })
}

function saved(message: string) {
  editing.value = null
  emit('notice', message)
}
</script>

<template>
  <section aria-labelledby="discover-categories" class="flex scroll-mt-6 flex-col gap-3">
    <div class="flex flex-wrap items-center gap-3">
      <div class="flex min-w-0 flex-1 flex-col gap-0.5">
        <h2 id="discover-categories" class="text-title">{{ t('webui.admin.discover_categories.title') }}</h2>
        <p class="m-0 text-small text-mute">
          {{ t('webui.admin.discover_categories.intro') }}
        </p>
      </div>
      <button type="button" :class="secondaryButton" @click="editing = 'new'">
        {{ t('webui.admin.discover_categories.new') }}
      </button>
    </div>
    <div
      v-if="categories.isPending.value"
      class="grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-3"
      aria-busy="true"
    >
      <div v-for="n in 3" :key="n" class="h-[92px] rounded-[20px] bg-tile" />
    </div>
    <p v-else-if="categories.isError.value" class="m-0 text-body text-mute">
      {{ getErrorMessage(categories.error.value) }}
      <button type="button" :class="textButton" @click="categories.refetch()">{{ t('webui.common.try_again') }}</button>
    </p>
    <p v-else-if="!rows.length" class="m-0 rounded-[20px] bg-tile px-5 py-6 text-body text-mute">
      {{ t('webui.admin.discover_categories.empty') }}
    </p>
    <ul
      v-else
      class="m-0 grid list-none grid-cols-1 gap-2 p-0 sm:grid-cols-2 lg:grid-cols-3"
      :aria-label="t('webui.admin.discover_categories.list_label')"
    >
      <li
        v-for="(category, index) in rows"
        :key="category.id"
        class="flex min-w-0 items-center gap-3 rounded-[20px] bg-tile p-3"
        :class="category.active ? '' : 'opacity-60'"
      >
        <img
          v-if="category.cover"
          :src="category.cover"
          alt=""
          loading="lazy"
          class="size-16 shrink-0 rounded-[14px] bg-screen object-cover"
        />
        <span v-else class="size-16 shrink-0 rounded-[14px] bg-screen" aria-hidden="true" />
        <span class="flex min-w-0 flex-1 flex-col gap-0.5 leading-tight">
          <span class="flex items-center gap-2">
            <span class="truncate font-semibold">{{ category.name }}</span>
            <span
              v-if="!category.active"
              class="shrink-0 rounded-full bg-surface px-2 text-[11px] font-semibold text-mute"
            >
              {{ t('webui.common.off') }}
            </span>
          </span>
          <span class="truncate text-caption text-mute">
            {{
              category.hashtags.length
                ? category.hashtags.map((tag) => `#${tag}`).join(' ')
                : t('webui.admin.discover_categories.no_hashtags')
            }}
          </span>
        </span>
        <span class="flex shrink-0 flex-col">
          <IconButton
            icon="chevron-down"
            :label="t('webui.admin.discover_categories.move_earlier', { name: category.name })"
            :size="16"
            class="size-8 rotate-180"
            :disabled="index === 0 || order.isPending.value"
            @click="move(index, -1)"
          />
          <IconButton
            icon="chevron-down"
            :label="t('webui.admin.discover_categories.move_later', { name: category.name })"
            :size="16"
            class="size-8"
            :disabled="index === rows.length - 1 || order.isPending.value"
            @click="move(index, 1)"
          />
        </span>
        <button
          type="button"
          class="h-9 shrink-0 rounded-full bg-surface px-3.5 text-caption font-semibold"
          :aria-label="t('webui.admin.discover_categories.edit_name', { name: category.name })"
          @click="editing = category"
        >
          {{ t('webui.common.edit') }}
        </button>
      </li>
    </ul>
    <DiscoverCategoryModal
      v-if="editing"
      :category="editing === 'new' ? null : editing"
      @close="editing = null"
      @saved="saved"
    />
  </section>
</template>
