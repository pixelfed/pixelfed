<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import AdminSwitchRow from '@/components/admin/AdminSwitchRow.vue'
import FormField from '@/components/FormField.vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import { useDeleteDiscoverCategory, useSaveDiscoverCategory } from '@/composables/useAdminTools'
import { getErrorMessage, getValidationErrors } from '@/lib/http'
import type { DiscoverCategory } from '@/types/admin'
import { inputClass, primaryButton, secondaryButton } from '@/utils/form'

const props = withDefaults(defineProps<{ category?: DiscoverCategory | null }>(), { category: null })

const emit = defineEmits<{
  close: []
  saved: [message: string]
}>()

const { t } = useI18n()
const save = useSaveDiscoverCategory()
const remove = useDeleteDiscoverCategory()

const name = ref(props.category?.name ?? '')
const cover = ref('')
const active = ref(props.category?.active ?? true)
const hashtags = ref<string[]>([...(props.category?.hashtags ?? [])])
const tagInput = ref('')
const error = ref('')
const fieldErrors = ref<Record<string, string>>({})
const confirmingDelete = ref(false)

const editing = computed(() => !!props.category)
const busy = computed(() => save.isPending.value || remove.isPending.value)
const ready = computed(() => name.value.trim().length > 0 && (editing.value || cover.value.trim().length > 0))

function addTag() {
  const values = tagInput.value
    .split(/[\s,]+/)
    .map((part) => part.replace(/^#/, '').trim())
    .filter(Boolean)
  for (const value of values) {
    if (hashtags.value.length >= 20) {
      break
    }
    if (!hashtags.value.some((existing) => existing.toLowerCase() === value.toLowerCase())) {
      hashtags.value.push(value)
    }
  }
  tagInput.value = ''
}

function removeTag(tag: string) {
  hashtags.value = hashtags.value.filter((existing) => existing !== tag)
}

function submit() {
  if (tagInput.value.trim()) {
    addTag()
  }
  if (!ready.value || busy.value) {
    return
  }
  error.value = ''
  fieldErrors.value = {}
  save.mutate(
    {
      id: props.category?.id ?? null,
      input: {
        name: name.value.trim(),
        active: active.value,
        cover: cover.value.trim() || null,
        hashtags: hashtags.value,
      },
    },
    {
      onSuccess: (saved) =>
        emit(
          'saved',
          t(editing.value ? 'webui.admin.discover_category_modal.saved' : 'webui.admin.discover_category_modal.added', {
            name: saved.name,
          }),
        ),
      onError: (failure) => {
        const errors = getValidationErrors(failure)
        fieldErrors.value = Object.fromEntries(
          Object.entries(errors).map(([key, value]) => [key.split('.')[0], value[0] ?? '']),
        )
        error.value = Object.keys(fieldErrors.value).length
          ? ''
          : getErrorMessage(failure, t('webui.admin.discover_category_modal.save_error'))
      },
    },
  )
}

function deleteIt() {
  const category = props.category
  if (!category || busy.value) {
    return
  }
  remove.mutate(category.id, {
    onSuccess: () => emit('saved', t('webui.admin.discover_category_modal.deleted', { name: category.name })),
    onError: (failure) =>
      (error.value = getErrorMessage(failure, t('webui.admin.discover_category_modal.delete_error'))),
  })
}
</script>

<template>
  <ModalShell
    :label="
      editing ? t('webui.admin.discover_category_modal.edit_title') : t('webui.admin.discover_category_modal.new_title')
    "
    panel="w-full max-w-[560px]"
    @close="emit('close')"
  >
    <form class="flex max-h-full w-full flex-col overflow-hidden rounded-tile bg-surface" @submit.prevent="submit">
      <header class="flex h-16 shrink-0 items-center justify-between gap-3 border-b border-line pr-3 pl-7">
        <h2 class="truncate font-display text-title-sm">
          {{
            editing
              ? t('webui.admin.discover_category_modal.edit_title')
              : t('webui.admin.discover_category_modal.new_title')
          }}
        </h2>
        <IconButton icon="close" :label="t('webui.common.close')" @click="emit('close')" />
      </header>
      <div class="flex min-h-0 flex-col gap-4 overflow-y-auto px-7 py-5">
        <FormField :label="t('webui.common.name')" for="dc-name" :error="fieldErrors.name">
          <input
            id="dc-name"
            v-model="name"
            type="text"
            maxlength="40"
            :placeholder="t('webui.admin.discover_category_modal.name_placeholder')"
            :class="inputClass"
          />
        </FormField>
        <FormField
          :label="
            editing
              ? t('webui.admin.discover_category_modal.cover_new')
              : t('webui.admin.discover_category_modal.cover')
          "
          for="dc-cover"
          :error="fieldErrors.cover"
        >
          <div class="flex items-center gap-3">
            <img
              v-if="category?.cover && !cover"
              :src="category.cover"
              alt=""
              class="size-12 shrink-0 rounded-[12px] bg-tile object-cover"
            />
            <input
              id="dc-cover"
              v-model="cover"
              type="text"
              :placeholder="t('webui.admin.discover_category_modal.cover_placeholder')"
              :class="inputClass"
            />
          </div>
        </FormField>
        <FormField :label="t('webui.common.hashtags')" for="dc-tags" :error="fieldErrors.hashtags">
          <div class="flex flex-col gap-2">
            <div
              v-if="hashtags.length"
              class="flex flex-wrap gap-1.5"
              :aria-label="t('webui.admin.discover_category_modal.tags_label')"
            >
              <span
                v-for="tag in hashtags"
                :key="tag"
                class="inline-flex h-8 items-center gap-1 rounded-full bg-tile pr-1 pl-3 text-small font-semibold"
              >
                #{{ tag }}
                <IconButton
                  icon="close"
                  :label="t('webui.admin.discover_category_modal.remove_tag', { tag })"
                  :size="14"
                  class="size-7"
                  @click="removeTag(tag)"
                />
              </span>
            </div>
            <div class="flex gap-2">
              <input
                id="dc-tags"
                v-model="tagInput"
                type="text"
                autocomplete="off"
                autocapitalize="off"
                spellcheck="false"
                placeholder="#filmisnotdead"
                :class="inputClass"
                @keydown.enter.prevent="addTag"
              />
              <button
                type="button"
                :class="secondaryButton"
                :aria-label="t('webui.admin.discover_category_modal.add_tag')"
                :disabled="!tagInput.trim()"
                @click="addTag"
              >
                {{ t('webui.common.add') }}
              </button>
            </div>
          </div>
        </FormField>
        <div class="flex flex-col">
          <AdminSwitchRow
            v-model="active"
            :label="t('webui.admin.discover_category_modal.show_label')"
            :hint="t('webui.admin.discover_category_modal.show_hint')"
          />
        </div>
        <div v-if="editing" class="flex flex-wrap items-center gap-3 border-t border-line pt-3">
          <template v-if="confirmingDelete">
            <span class="flex-1 text-small text-ink-soft">
              {{ t('webui.admin.discover_category_modal.delete_prompt') }}
            </span>
            <button type="button" :class="secondaryButton" @click="confirmingDelete = false">
              {{ t('webui.admin.discover_category_modal.keep') }}
            </button>
            <button
              type="button"
              class="h-touch rounded-full bg-like px-6 text-[15px] font-semibold text-white disabled:opacity-40"
              :disabled="busy"
              @click="deleteIt"
            >
              {{ remove.isPending.value ? t('webui.common.deleting') : t('webui.common.delete') }}
            </button>
          </template>
          <button
            v-else
            type="button"
            class="inline-flex min-h-touch items-center text-small font-semibold text-like"
            @click="confirmingDelete = true"
          >
            {{ t('webui.admin.discover_category_modal.delete_category') }}
          </button>
        </div>
      </div>
      <footer class="flex shrink-0 flex-wrap items-center justify-end gap-3 border-t border-line px-7 py-3.5">
        <span v-if="error" class="mr-auto text-caption text-like" role="alert">{{ error }}</span>
        <button type="button" :class="secondaryButton" @click="emit('close')">{{ t('webui.common.cancel') }}</button>
        <button type="submit" :class="primaryButton" :disabled="!ready || busy">
          {{
            save.isPending.value ? t('webui.common.saving') : editing ? t('webui.common.save') : t('webui.common.add')
          }}
        </button>
      </footer>
    </form>
  </ModalShell>
</template>
