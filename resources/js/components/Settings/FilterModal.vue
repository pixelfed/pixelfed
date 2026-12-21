<script setup lang="ts">
import { useMutation, useQueryClient } from '@tanstack/vue-query'
import { computed, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { createFilter, updateFilter } from '@/api/filters'
import { keys } from '@/api/keys'
import AppIcon from '@/components/AppIcon.vue'
import FormField from '@/components/FormField.vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import ChoiceChips from '@/components/Settings/ChoiceChips.vue'
import SelectInput from '@/components/Settings/SelectInput.vue'
import { getErrorMessage, getValidationErrors } from '@/lib/http'
import type { CustomFilter, FilterAction, FilterContext, FilterKeywordInput } from '@/types/settings'
import { formatDate } from '@/utils/format'
import { inputClass, primaryButton, secondaryButton } from '@/utils/form'

const props = withDefaults(
  defineProps<{
    filter?: CustomFilter | null
  }>(),
  {
    filter: null,
  },
)

const emit = defineEmits<{
  close: []
}>()

const { t } = useI18n()
const CONTEXTS = computed<{ key: FilterContext; label: string; hint: string }[]>(() => [
  { key: 'home', label: t('webui.common.home'), hint: t('webui.settings.filter_modal.context_home_hint') },
  {
    key: 'public',
    label: t('webui.settings.filter_modal.context_public'),
    hint: t('webui.settings.filter_modal.context_public_hint'),
  },
  { key: 'tags', label: t('webui.common.hashtags'), hint: t('webui.settings.filter_modal.context_tags_hint') },
])
const ACTIONS = computed<{ key: FilterAction; label: string }[]>(() => [
  { key: 'warn', label: t('webui.settings.filter_modal.action_warn') },
  { key: 'blur', label: t('webui.settings.filter_modal.action_blur') },
  { key: 'hide', label: t('webui.common.hide') },
])
const ACTION_HINTS = computed<Record<FilterAction, string>>(() => ({
  warn: t('webui.settings.filter_modal.action_warn_hint'),
  blur: t('webui.settings.filter_modal.action_blur_hint'),
  hide: t('webui.settings.filter_modal.action_hide_hint'),
}))
const queryClient = useQueryClient()
const editing = computed(() => !!props.filter)

const form = reactive({
  title: props.filter?.title ?? '',
  context: [...(props.filter?.context ?? ['home', 'public', 'tags'])] as FilterContext[],
  filter_action: (props.filter?.filter_action ?? 'warn') as FilterAction,
  expires: props.filter ? '' : '0',
})
const keywords = ref<FilterKeywordInput[]>(
  (props.filter?.keywords ?? []).map((keyword) => ({
    id: keyword.id,
    keyword: keyword.keyword,
    whole_word: keyword.whole_word,
  })),
)
const draft = ref('')

const expiryOptions = computed(() => [
  ...(editing.value
    ? [
        {
          value: '',
          label: props.filter?.expires_at
            ? t('webui.settings.filter_modal.keep_current_ends', { date: formatDate(props.filter.expires_at) })
            : t('webui.settings.filter_modal.keep_current_never'),
        },
      ]
    : []),
  { value: '0', label: t('webui.common.never') },
  { value: '1800', label: t('webui.settings.filter_modal.expires_30_minutes') },
  { value: '3600', label: t('webui.settings.filter_modal.expires_1_hour') },
  { value: '21600', label: t('webui.settings.filter_modal.expires_6_hours') },
  { value: '43200', label: t('webui.settings.filter_modal.expires_12_hours') },
  { value: '86400', label: t('webui.settings.filter_modal.expires_1_day') },
  { value: '604800', label: t('webui.settings.filter_modal.expires_1_week') },
])

const visibleKeywords = computed(() => keywords.value.filter((keyword) => !keyword._destroy))

const save = useMutation({
  mutationFn: () => {
    const input = {
      title: form.title.trim(),
      context: form.context,
      filter_action: form.filter_action,
      expires_in: form.expires === '' ? null : Number(form.expires),
      keywords_attributes: keywords.value.map((keyword) =>
        keyword._destroy
          ? { id: keyword.id, _destroy: true, keyword: keyword.keyword, whole_word: keyword.whole_word }
          : keyword,
      ),
    }
    return props.filter ? updateFilter(props.filter.id, input) : createFilter(input)
  },
  onSuccess: () => {
    queryClient.invalidateQueries({ queryKey: keys.settings('filters') })
    queryClient.invalidateQueries({ queryKey: keys.timelines() })
    emit('close')
  },
})

const errors = computed(() => getValidationErrors(save.error.value))
const failure = computed(() => {
  if (!save.isError.value) {
    return ''
  }
  const keywordError = Object.entries(errors.value).find(([key]) => key.startsWith('keywords_attributes'))?.[1]?.[0]
  return keywordError ?? (errors.value.title || errors.value.context ? '' : getErrorMessage(save.error.value))
})
const canSave = computed(
  () =>
    form.title.trim().length > 0 &&
    form.context.length > 0 &&
    visibleKeywords.value.length > 0 &&
    !save.isPending.value,
)

function addKeyword() {
  const value = draft.value.trim()
  if (!value) {
    return
  }
  const existing = keywords.value.find((keyword) => keyword.keyword.toLowerCase() === value.toLowerCase())
  if (existing) {
    existing._destroy = false
  } else {
    keywords.value.push({ keyword: value, whole_word: true })
  }
  draft.value = ''
}

function removeKeyword(keyword: FilterKeywordInput) {
  if (keyword.id != null) {
    keyword._destroy = true
  } else {
    keywords.value = keywords.value.filter((entry) => entry !== keyword)
  }
}

function toggleContext(key: FilterContext) {
  form.context = form.context.includes(key) ? form.context.filter((entry) => entry !== key) : [...form.context, key]
}
</script>

<template>
  <ModalShell
    :label="editing ? t('webui.settings.filter_modal.edit_title') : t('webui.settings.filter_modal.new_title')"
    @close="emit('close')"
  >
    <form
      class="flex max-h-full w-full flex-col overflow-hidden rounded-tile bg-surface"
      @submit.prevent="save.mutate()"
    >
      <header class="flex h-16 shrink-0 items-center justify-between gap-3 border-b border-line pr-3 pl-7">
        <h2 class="truncate font-display text-title-sm">
          {{ editing ? t('webui.settings.filter_modal.edit_title') : t('webui.settings.filter_modal.new_title') }}
        </h2>
        <IconButton icon="close" :label="t('webui.common.close')" @click="emit('close')" />
      </header>

      <div class="flex min-h-0 flex-col gap-5 overflow-y-auto px-7 py-5">
        <FormField :label="t('webui.common.name')" for="filter-title" :error="errors.title?.[0]">
          <input
            id="filter-title"
            v-model="form.title"
            type="text"
            maxlength="100"
            :placeholder="t('webui.settings.filter_modal.name_placeholder')"
            :class="inputClass"
          />
        </FormField>

        <div class="flex flex-col gap-2">
          <label for="filter-keyword" class="text-small font-semibold text-mute">
            {{ t('webui.settings.filter_modal.words_label') }}
          </label>
          <div class="flex items-center gap-2">
            <input
              id="filter-keyword"
              v-model="draft"
              type="text"
              :placeholder="t('webui.settings.filter_modal.word_placeholder')"
              :class="[inputClass, 'min-w-0 flex-1']"
              @keydown.enter.prevent="addKeyword"
            />
            <IconButton
              icon="add"
              :label="t('webui.settings.filter_modal.add_word')"
              :disabled="!draft.trim()"
              @click="addKeyword"
            />
          </div>
          <ul v-if="visibleKeywords.length" class="flex flex-col divide-y divide-line border-y border-line">
            <li
              v-for="keyword in visibleKeywords"
              :key="`${keyword.id ?? 'new'}-${keyword.keyword}`"
              class="flex min-h-12 items-center gap-3"
            >
              <span class="min-w-0 flex-1 truncate text-[15px]">{{ keyword.keyword }}</span>
              <label class="flex shrink-0 cursor-pointer items-center gap-2 text-caption text-mute">
                <input v-model="keyword.whole_word" type="checkbox" class="size-4 accent-[var(--color-ink)]" />
                {{ t('webui.settings.filter_modal.whole_word') }}
              </label>
              <button
                type="button"
                :aria-label="t('webui.settings.filter_modal.remove_keyword', { keyword: keyword.keyword })"
                class="flex size-9 shrink-0 items-center justify-center rounded-full hover:bg-tile"
                @click="removeKeyword(keyword)"
              >
                <AppIcon name="close" :size="18" />
              </button>
            </li>
          </ul>
          <p v-else class="text-caption text-mute">{{ t('webui.settings.filter_modal.words_required') }}</p>
        </div>

        <fieldset class="flex flex-col gap-1">
          <legend class="pb-1 text-small font-semibold text-mute">
            {{ t('webui.settings.filter_modal.filter_in') }}
          </legend>
          <label
            v-for="option in CONTEXTS"
            :key="option.key"
            class="-mx-3 flex min-h-12 cursor-pointer items-center gap-3 rounded-xl px-3 hover:bg-tile has-[:focus-visible]:bg-tile"
          >
            <input
              type="checkbox"
              class="peer sr-only"
              :checked="form.context.includes(option.key)"
              @change="toggleContext(option.key)"
            />
            <span class="flex min-w-0 flex-1 flex-col">
              <span class="text-[15px]">{{ option.label }}</span>
              <span class="text-caption text-mute">{{ option.hint }}</span>
            </span>
            <span
              aria-hidden="true"
              class="flex size-[22px] shrink-0 items-center justify-center rounded-md border-[1.5px] border-edge peer-checked:border-ink peer-checked:bg-ink peer-checked:text-bg"
            >
              <AppIcon v-if="form.context.includes(option.key)" name="checkmark" :size="14" />
            </span>
          </label>
          <p v-if="errors.context" class="text-caption text-like" role="alert">{{ errors.context[0] }}</p>
        </fieldset>

        <div class="flex flex-col gap-2">
          <span class="text-small font-semibold text-mute">{{ t('webui.settings.filter_modal.when_matches') }}</span>
          <ChoiceChips
            v-model="form.filter_action"
            :options="ACTIONS"
            :label="t('webui.settings.filter_modal.when_matches')"
          />
          <p class="text-caption text-mute">{{ ACTION_HINTS[form.filter_action] }}</p>
        </div>

        <FormField :label="t('webui.settings.filter_modal.expires')" for="filter-expires">
          <SelectInput id="filter-expires" v-model="form.expires" :options="expiryOptions" />
        </FormField>
      </div>

      <footer class="flex shrink-0 flex-wrap items-center justify-end gap-3 border-t border-line px-7 py-3.5">
        <span v-if="failure" class="mr-auto text-caption text-like" role="alert">{{ failure }}</span>
        <button type="button" :class="secondaryButton" @click="emit('close')">{{ t('webui.common.cancel') }}</button>
        <button type="submit" :class="primaryButton" :disabled="!canSave">
          {{ save.isPending.value ? t('webui.common.saving') : t('webui.common.save') }}
        </button>
      </footer>
    </form>
  </ModalShell>
</template>
