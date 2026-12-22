<script setup lang="ts">
import { computed, ref, useId, watch } from 'vue'
import { useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import AppIcon from '@/components/AppIcon.vue'
import { searchSettings } from '@/lib/settingsNav'
import type { AccountSettings } from '@/types/settings'

const props = defineProps<{
  settings: AccountSettings | undefined
  large?: boolean
}>()

const { t } = useI18n()
const query = defineModel<string>({ default: '' })

const router = useRouter()
const listId = useId()
const input = ref<HTMLInputElement | null>(null)
const active = ref(0)

const results = computed(() => searchSettings(query.value, props.settings))
const searching = computed(() => query.value.trim() !== '')
const activeId = computed(() => (results.value.length ? `${listId}-${active.value}` : undefined))

watch(results, () => {
  active.value = 0
})

function move(step: number) {
  const count = results.value.length
  if (!count) {
    return
  }
  active.value = (active.value + step + count) % count
  document.getElementById(`${listId}-${active.value}`)?.scrollIntoView({ block: 'nearest' })
}

function onKeydown(event: KeyboardEvent) {
  if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
    event.preventDefault()
    move(event.key === 'ArrowDown' ? 1 : -1)
    return
  }
  if (event.key === 'Enter') {
    const result = results.value[active.value]
    if (result) {
      event.preventDefault()
      router.push(result.to)
    }
    return
  }
  if (event.key === 'Escape' && query.value) {
    event.preventDefault()
    query.value = ''
  }
}

function clear() {
  query.value = ''
  input.value?.focus()
}
</script>

<template>
  <div class="flex flex-col gap-3">
    <label class="flex min-w-0 items-center gap-2.5 rounded-full bg-tile px-4" :class="large ? 'h-[52px]' : 'h-touch'">
      <span class="text-mute">
        <AppIcon name="search-outline" :size="large ? 20 : 18" />
      </span>
      <input
        ref="input"
        v-model="query"
        type="search"
        role="combobox"
        :aria-label="t('webui.settings.settings_search.label')"
        aria-autocomplete="list"
        :aria-expanded="searching"
        :aria-controls="listId"
        :aria-activedescendant="activeId"
        :placeholder="t('webui.settings.settings_search.label')"
        autocomplete="off"
        enterkeyhint="go"
        class="min-w-0 flex-1 bg-transparent outline-none placeholder:text-mute [&::-webkit-search-cancel-button]:hidden"
        :class="large ? 'text-[16px]' : 'text-[15px]'"
        @keydown="onKeydown"
      />
      <button
        v-if="query"
        type="button"
        :aria-label="t('webui.common.clear_search')"
        class="-mr-2 flex size-9 shrink-0 items-center justify-center rounded-full text-mute hover:text-ink"
        @click="clear"
      >
        <AppIcon name="close" :size="18" />
      </button>
    </label>

    <div v-if="searching" class="flex flex-col gap-2">
      <p class="px-1 text-small font-semibold text-mute" role="status">
        {{
          results.length === 0
            ? t('webui.settings.settings_search.no_match', { query: query.trim() })
            : t('webui.settings.settings_search.count', { count: results.length }, results.length)
        }}
      </p>
      <div
        v-show="results.length"
        :id="listId"
        role="listbox"
        :aria-label="t('webui.settings.settings_search.results_label')"
        class="flex flex-col divide-y divide-line overflow-hidden rounded-2xl border border-line"
      >
        <RouterLink
          v-for="(result, index) in results"
          :id="`${listId}-${index}`"
          :key="result.id"
          :to="result.to"
          role="option"
          tabindex="-1"
          :aria-selected="index === active"
          data-settings-result
          class="flex min-h-14 flex-col justify-center gap-0.5 px-4 py-2 hover:bg-tile"
          :class="index === active ? 'bg-tile' : ''"
          @mousemove="active = index"
        >
          <span class="text-[15px]">{{ result.label }}</span>
          <span class="truncate text-caption text-mute">{{ result.trail }}</span>
        </RouterLink>
      </div>
    </div>
  </div>
</template>
