<script setup lang="ts">
import { computed, reactive, ref } from 'vue'
import FormField from '@/components/FormField.vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import ChoiceChips from '@/components/Settings/ChoiceChips.vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import SwitchRow from '@/components/SwitchRow.vue'
import { useDeleteCollection, useSaveCollection } from '@/composables/useCollections'
import { getErrorMessage, getValidationErrors } from '@/lib/http'
import type { Collection, CollectionSort, CollectionVisibility } from '@/types/pixelfed'
import { inputClass, primaryButton, secondaryButton, textareaClass } from '@/utils/form'

const TITLE_LIMIT = 50
const DESCRIPTION_LIMIT = 500

const VISIBILITY_OPTIONS: { key: CollectionVisibility; label: string }[] = [
  { key: 'public', label: 'Public' },
  { key: 'private', label: 'Followers' },
  { key: 'draft', label: 'Draft' },
]

const VISIBILITY_HINTS: Record<CollectionVisibility, string> = {
  public: 'Anyone can see this collection.',
  private: 'Only your followers can see this collection.',
  draft: 'Only you can see this collection until you publish it.',
}

const SORT_OPTIONS: { key: CollectionSort; label: string }[] = [
  { key: 'oldest', label: 'Oldest first' },
  { key: 'recent', label: 'Newest first' },
]

const props = withDefaults(
  defineProps<{
    collection?: Collection | null
    statusId?: string | null
  }>(),
  {
    collection: null,
    statusId: null,
  },
)

const emit = defineEmits<{
  close: []
  saved: [collection: Collection]
  deleted: [collection: Collection]
}>()

const save = useSaveCollection()
const remove = useDeleteCollection()

const form = reactive({
  title: props.collection?.title ?? '',
  description: props.collection?.description ?? '',
  visibility: (props.collection?.visibility ?? 'public') as CollectionVisibility,
  sort: (props.collection?.sort ?? 'oldest') as CollectionSort,
  sensitive: props.collection?.sensitive ?? false,
})
const confirmDelete = ref(false)

const editing = computed(() => !!props.collection)
const heading = computed(() => (editing.value ? 'Edit collection' : 'New collection'))
const errors = computed(() => getValidationErrors(save.error.value))
const failure = computed(() =>
  save.isError.value && !errors.value.title && !errors.value.description ? getErrorMessage(save.error.value) : '',
)
const canSave = computed(
  () =>
    form.title.trim().length > 0 &&
    form.title.length <= TITLE_LIMIT &&
    form.description.length <= DESCRIPTION_LIMIT &&
    !save.isPending.value,
)

function submit() {
  if (!canSave.value) {
    return
  }
  save.mutate(
    {
      id: props.collection?.id,
      input: {
        title: form.title.trim(),
        description: form.description.trim() || null,
        visibility: form.visibility,
        sort: form.sort,
        sensitive: form.sensitive,
        ...(!editing.value && props.statusId ? { status_ids: [props.statusId] } : {}),
      },
    },
    {
      onSuccess: (collection) => emit('saved', collection),
    },
  )
}

function openDelete() {
  remove.reset()
  confirmDelete.value = true
}

function onDelete() {
  const collection = props.collection
  if (!collection) {
    return
  }
  remove.mutate(collection, {
    onSuccess: () => {
      confirmDelete.value = false
      emit('deleted', collection)
    },
  })
}
</script>

<template>
  <ModalShell :label="heading" @close="emit('close')">
    <form class="flex max-h-full w-full flex-col overflow-hidden rounded-tile bg-surface" @submit.prevent="submit">
      <header class="flex h-16 shrink-0 items-center justify-between gap-3 border-b border-line pr-3 pl-7">
        <h2 class="truncate font-display text-title-sm">{{ heading }}</h2>
        <IconButton icon="close" label="Close" @click="emit('close')" />
      </header>

      <div class="flex min-h-0 flex-col gap-5 overflow-y-auto px-7 py-5">
        <FormField
          label="Title"
          for="collection-title"
          :error="errors.title?.[0]"
          :count="form.title.length"
          :max="TITLE_LIMIT"
        >
          <input
            id="collection-title"
            v-model="form.title"
            type="text"
            placeholder="Golden hour"
            autocomplete="off"
            :class="inputClass"
          />
        </FormField>

        <FormField
          label="Description"
          for="collection-description"
          :error="errors.description?.[0]"
          :count="form.description.length"
          :max="DESCRIPTION_LIMIT"
        >
          <textarea
            id="collection-description"
            v-model="form.description"
            rows="3"
            placeholder="What ties these posts together?"
            :class="textareaClass"
          />
        </FormField>

        <div class="flex flex-col gap-2">
          <span class="text-small font-semibold text-mute">Who can see it</span>
          <ChoiceChips v-model="form.visibility" :options="VISIBILITY_OPTIONS" label="Who can see it" />
          <p class="text-caption text-mute">{{ VISIBILITY_HINTS[form.visibility] }}</p>
        </div>

        <div class="flex flex-col gap-2">
          <span class="text-small font-semibold text-mute">Order</span>
          <ChoiceChips v-model="form.sort" :options="SORT_OPTIONS" label="Order" />
          <p class="text-caption text-mute">Sorted by when posts were added. Viewers can switch the order.</p>
        </div>

        <div class="flex flex-col border-y border-line py-1.5">
          <SwitchRow
            v-model="form.sensitive"
            label="Sensitive content"
            hint="Show a warning before people open this collection."
          />
        </div>
      </div>

      <footer class="flex shrink-0 flex-wrap items-center justify-end gap-3 border-t border-line px-7 py-3.5">
        <button
          v-if="editing"
          type="button"
          class="mr-auto min-h-touch text-small font-semibold text-like"
          @click="openDelete"
        >
          Delete
        </button>
        <span v-if="failure" class="mr-auto text-caption text-like" role="alert">{{ failure }}</span>
        <button type="button" :class="secondaryButton" @click="emit('close')">Cancel</button>
        <button type="submit" :class="primaryButton" :disabled="!canSave">
          {{ save.isPending.value ? 'Saving' : editing ? 'Save' : 'Create' }}
        </button>
      </footer>
    </form>
  </ModalShell>

  <ConfirmModal
    v-if="confirmDelete && collection"
    title="Delete collection"
    :body="`“${collection.title || 'Untitled'}” will be deleted. The posts in it stay on their profiles.`"
    confirm-label="Delete"
    pending-label="Deleting"
    tone="danger"
    :pending="remove.isPending.value"
    :error="remove.isError.value ? getErrorMessage(remove.error.value) : ''"
    @confirm="onDelete"
    @close="confirmDelete = false"
  />
</template>
