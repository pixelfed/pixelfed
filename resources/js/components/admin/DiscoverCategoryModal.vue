<script setup lang="ts">
import { computed, ref } from 'vue'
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
    .map((t) => t.replace(/^#/, '').trim())
    .filter(Boolean)
  for (const value of values) {
    if (hashtags.value.length >= 20) {
      break
    }
    if (!hashtags.value.some((t) => t.toLowerCase() === value.toLowerCase())) {
      hashtags.value.push(value)
    }
  }
  tagInput.value = ''
}

function removeTag(tag: string) {
  hashtags.value = hashtags.value.filter((t) => t !== tag)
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
      onSuccess: (saved) => emit('saved', editing.value ? `${saved.name} is saved.` : `${saved.name} is added.`),
      onError: (failure) => {
        const errors = getValidationErrors(failure)
        fieldErrors.value = Object.fromEntries(
          Object.entries(errors).map(([key, value]) => [key.split('.')[0], value[0] ?? '']),
        )
        error.value = Object.keys(fieldErrors.value).length
          ? ''
          : getErrorMessage(failure, 'The category could not be saved.')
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
    onSuccess: () => emit('saved', `${category.name} is deleted.`),
    onError: (failure) => (error.value = getErrorMessage(failure, 'The category could not be deleted.')),
  })
}
</script>

<template>
  <ModalShell :label="editing ? 'Edit category' : 'New category'" panel="w-full max-w-[560px]" @close="emit('close')">
    <form class="flex max-h-full w-full flex-col overflow-hidden rounded-tile bg-surface" @submit.prevent="submit">
      <header class="flex h-16 shrink-0 items-center justify-between gap-3 border-b border-line pr-3 pl-7">
        <h2 class="truncate font-display text-title-sm">{{ editing ? 'Edit category' : 'New category' }}</h2>
        <IconButton icon="close" label="Close" @click="emit('close')" />
      </header>
      <div class="flex min-h-0 flex-col gap-4 overflow-y-auto px-7 py-5">
        <FormField label="Name" for="dc-name" :error="fieldErrors.name">
          <input
            id="dc-name"
            v-model="name"
            type="text"
            maxlength="40"
            placeholder="Film photography"
            :class="inputClass"
          />
        </FormField>
        <FormField :label="editing ? 'New cover (optional)' : 'Cover'" for="dc-cover" :error="fieldErrors.cover">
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
              placeholder="Link to a public post with a photo, or its ID"
              :class="inputClass"
            />
          </div>
        </FormField>
        <FormField label="Hashtags" for="dc-tags" :error="fieldErrors.hashtags">
          <div class="flex flex-col gap-2">
            <div v-if="hashtags.length" class="flex flex-wrap gap-1.5" aria-label="Hashtags in this category">
              <span
                v-for="tag in hashtags"
                :key="tag"
                class="inline-flex h-8 items-center gap-1 rounded-full bg-tile pr-1 pl-3 text-small font-semibold"
              >
                #{{ tag }}
                <IconButton icon="close" :label="`Remove #${tag}`" :size="14" class="size-7" @click="removeTag(tag)" />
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
                aria-label="Add hashtag"
                :disabled="!tagInput.trim()"
                @click="addTag"
              >
                Add
              </button>
            </div>
          </div>
        </FormField>
        <div class="flex flex-col">
          <AdminSwitchRow v-model="active" label="Show in discover" hint="Off keeps the category but hides it" />
        </div>
        <div v-if="editing" class="flex flex-wrap items-center gap-3 border-t border-line pt-3">
          <template v-if="confirmingDelete">
            <span class="flex-1 text-small text-ink-soft">Delete this category? Its hashtags stay.</span>
            <button type="button" :class="secondaryButton" @click="confirmingDelete = false">Keep</button>
            <button
              type="button"
              class="h-touch rounded-full bg-like px-6 text-[15px] font-semibold text-white disabled:opacity-40"
              :disabled="busy"
              @click="deleteIt"
            >
              {{ remove.isPending.value ? 'Deleting' : 'Delete' }}
            </button>
          </template>
          <button
            v-else
            type="button"
            class="inline-flex min-h-touch items-center text-small font-semibold text-like"
            @click="confirmingDelete = true"
          >
            Delete category
          </button>
        </div>
      </div>
      <footer class="flex shrink-0 flex-wrap items-center justify-end gap-3 border-t border-line px-7 py-3.5">
        <span v-if="error" class="mr-auto text-caption text-like" role="alert">{{ error }}</span>
        <button type="button" :class="secondaryButton" @click="emit('close')">Cancel</button>
        <button type="submit" :class="primaryButton" :disabled="!ready || busy">
          {{ save.isPending.value ? 'Saving' : editing ? 'Save' : 'Add' }}
        </button>
      </footer>
    </form>
  </ModalShell>
</template>
