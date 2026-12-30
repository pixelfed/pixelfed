<script setup lang="ts">
import { useQuery } from '@tanstack/vue-query'
import { computed, ref, watch } from 'vue'
import { CIRCLE_MAX_MEMBERS, CIRCLE_NAME_MAX, fetchCircleEligibility } from '@/api/circles'
import { suggestAccounts } from '@/api/compose'
import { fetchRelationships } from '@/api/follows'
import { keys } from '@/api/keys'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import { useCircleActions, useCircleDialogs, useCircleMembers, useSaveCircle } from '@/composables/useCircles'
import { useDebounced } from '@/composables/useDebounced'
import { useSession } from '@/composables/useSession'
import { useToast } from '@/composables/useToast'
import { getErrorMessage } from '@/lib/http'
import type { Account } from '@/types/pixelfed'
import { candidateNote } from '@/utils/circles'
import { inputClass, primaryButton, secondaryButton } from '@/utils/form'

const { user } = useSession()
const { editor, closeEditor } = useCircleDialogs()
const save = useSaveCircle()
const { remove } = useCircleActions()
const toast = useToast()

const editing = computed(() => editor.value?.circle ?? null)
const existing = useCircleMembers(() => editing.value?.id ?? null)

const name = ref(editing.value?.name ?? '')
const people = ref<Account[]>([])
const original = ref<string[]>([])
const loaded = ref(!editing.value)
const query = ref('')
const debounced = useDebounced(query, 250)
const confirmDelete = ref(false)

watch(
  () => existing.data.value,
  (list) => {
    if (list && !loaded.value) {
      people.value = [...list]
      original.value = list.map((person) => person.id)
      loaded.value = true
    }
  },
  { immediate: true },
)

const term = computed(() => debounced.value.trim().replace(/^@/, ''))
const search = useQuery({
  queryKey: computed(() => [...keys.circles(), 'search', term.value] as const),
  queryFn: () => suggestAccounts(term.value),
  enabled: computed(() => term.value.length > 0),
  staleTime: 30_000,
})
const results = computed(() =>
  term.value ? (search.data.value ?? []).filter((account) => account.id !== user.value?.id) : [],
)
const resultIds = computed(() => results.value.map((account) => account.id))
const eligibility = useQuery({
  queryKey: computed(() => keys.circleEligibility(resultIds.value.join(','))),
  queryFn: () => fetchCircleEligibility(resultIds.value),
  enabled: computed(() => resultIds.value.length > 0),
  staleTime: 5 * 60_000,
})
const relationships = useQuery({
  queryKey: computed(() => [...keys.relationships(), 'circle-search', resultIds.value.join(',')] as const),
  queryFn: () => fetchRelationships(resultIds.value),
  enabled: computed(() => resultIds.value.length > 0),
  staleTime: 60_000,
})

const full = computed(() => people.value.length >= CIRCLE_MAX_MEMBERS)
const trimmed = computed(() => name.value.trim())
const added = computed(() => people.value.filter((person) => !original.value.includes(person.id)).map((p) => p.id))
const removed = computed(() => original.value.filter((id) => !people.value.some((person) => person.id === id)))
const changed = computed(
  () => !editing.value || trimmed.value !== editing.value.name || added.value.length > 0 || removed.value.length > 0,
)
const canSave = computed(
  () =>
    loaded.value &&
    changed.value &&
    trimmed.value.length > 0 &&
    trimmed.value.length <= CIRCLE_NAME_MAX &&
    !save.isPending.value,
)
const error = computed(() => (save.error.value ? getErrorMessage(save.error.value) : ''))
const title = computed(() => (editing.value ? 'Edit circle' : 'New circle'))

function eligible(account: Account): boolean | undefined {
  return eligibility.data.value?.[account.id]
}

function note(account: Account): string {
  const relation = relationships.data.value?.find((item) => String(item.id) === account.id)
  return candidateNote(account, eligible(account), relation?.followed_by)
}

function inCircle(account: Account): boolean {
  return people.value.some((person) => person.id === account.id)
}

function add(account: Account) {
  if (inCircle(account) || full.value || eligible(account) === false) {
    return
  }
  people.value = [...people.value, account]
  query.value = ''
}

function drop(account: Account) {
  people.value = people.value.filter((person) => person.id !== account.id)
}

function submit() {
  if (!canSave.value) {
    return
  }
  const onSaved = editor.value?.onSaved
  save.mutate(
    { circle: editing.value, name: trimmed.value, add: added.value, remove: removed.value },
    {
      onSuccess: ({ circle, skipped }) => {
        onSaved?.(circle)
        if (skipped.length) {
          const names = people.value.filter((person) => skipped.includes(person.id)).map((person) => person.acct)
          toast.show({ message: `Couldn't add ${names.join(', ') || 'some people'}. Everyone else is in.` })
        }
        closeEditor()
      },
    },
  )
}

function onDelete() {
  const circle = editing.value
  if (!circle) {
    return
  }
  remove.mutate(circle, {
    onSuccess: () => {
      confirmDelete.value = false
      closeEditor()
    },
  })
}
</script>

<template>
  <ModalShell :label="title" panel="w-full max-w-[560px]" @close="closeEditor">
    <form
      class="flex max-h-full w-full flex-col overflow-hidden rounded-tile bg-surface"
      data-circle-editor
      @submit.prevent="submit"
    >
      <header class="flex h-16 shrink-0 items-center justify-between gap-3 pr-3 pl-6">
        <h2 class="truncate font-display text-title">{{ title }}</h2>
        <IconButton icon="close" label="Close" @click="closeEditor" />
      </header>

      <div class="flex min-h-0 flex-col gap-5 overflow-y-auto px-6 pb-2">
        <div class="flex flex-col gap-2">
          <label for="circle-name" class="text-small font-semibold">Name</label>
          <input
            id="circle-name"
            v-model="name"
            type="text"
            autocomplete="off"
            :maxlength="CIRCLE_NAME_MAX"
            placeholder="Close friends"
            :class="inputClass"
          />
        </div>

        <div class="flex flex-col gap-2">
          <div class="flex items-baseline justify-between">
            <label for="circle-people" class="text-small font-semibold">People</label>
            <span class="text-small text-mute" data-circle-count>{{ people.length }} of {{ CIRCLE_MAX_MEMBERS }}</span>
          </div>
          <div class="relative">
            <span class="pointer-events-none absolute top-1/2 left-3.5 -translate-y-1/2 text-mute">
              <AppIcon name="search-outline" :size="18" />
            </span>
            <input
              id="circle-people"
              v-model="query"
              type="search"
              autocomplete="off"
              :disabled="full"
              :placeholder="full ? 'This circle is full' : 'Add people'"
              :class="inputClass"
              class="pl-11"
            />
          </div>

          <ul
            v-if="results.length"
            aria-label="Search results"
            class="flex flex-col rounded-2xl border border-line p-1.5"
            data-circle-results
          >
            <li v-for="account in results" :key="account.id" class="flex min-h-14 items-center gap-3 px-2">
              <Avatar :src="account.avatar" :name="account.username" :size="36" />
              <span class="flex min-w-0 flex-1 flex-col gap-0.5">
                <span
                  class="truncate text-[14px] font-semibold"
                  :class="eligible(account) === false ? 'text-mute' : ''"
                >
                  {{ account.username }}
                </span>
                <span class="truncate text-caption text-mute">
                  @{{ account.acct }}
                  <template v-if="note(account)">· {{ note(account) }}</template>
                </span>
              </span>
              <span v-if="inCircle(account)" class="px-2 text-small font-semibold text-mute">Added</span>
              <button
                v-else
                type="button"
                :disabled="eligible(account) !== true || full"
                :aria-label="eligible(account) === false ? `Can't add ${account.acct}` : `Add ${account.acct}`"
                class="inline-flex h-9 shrink-0 items-center rounded-full border border-edge px-4 text-small font-semibold hover:bg-tile disabled:bg-tile disabled:text-mute"
                @click="add(account)"
              >
                Add
              </button>
            </li>
          </ul>
          <p v-else-if="term && search.isFetched.value && !search.isFetching.value" class="px-1 text-caption text-mute">
            Nobody found.
          </p>

          <p v-if="!loaded" class="py-2 text-caption text-mute">Loading people</p>
          <ul
            v-else-if="people.length"
            aria-label="In this circle"
            class="mt-1 flex flex-wrap gap-2"
            data-circle-people
          >
            <li
              v-for="person in people"
              :key="person.id"
              class="flex h-9 max-w-full items-center gap-2 rounded-full bg-tile pr-1 pl-1.5 text-small font-semibold"
            >
              <Avatar :src="person.avatar" :name="person.username" :size="24" />
              <span class="truncate">{{ person.acct }}</span>
              <button
                type="button"
                :aria-label="`Remove ${person.acct}`"
                class="flex size-7 shrink-0 items-center justify-center rounded-full text-ink-soft hover:bg-hover"
                @click="drop(person)"
              >
                <AppIcon name="close" :size="14" />
              </button>
            </li>
          </ul>
        </div>

        <p class="rounded-2xl bg-tile px-4 py-3.5 text-small leading-[1.45] text-ink-soft">
          People you add see this circle's name and that you made it. They don't need to follow you. Nobody else can see
          who's in it.
        </p>
      </div>

      <footer class="flex shrink-0 flex-wrap items-center justify-end gap-2 px-6 pt-3 pb-6">
        <button
          v-if="editing"
          type="button"
          class="mr-auto min-h-touch text-small font-semibold text-like"
          @click="confirmDelete = true"
        >
          Delete circle
        </button>
        <span v-if="error" class="w-full text-caption text-like" role="alert">{{ error }}</span>
        <button type="button" :class="secondaryButton" @click="closeEditor">Cancel</button>
        <button type="submit" :class="primaryButton" :disabled="!canSave">
          {{ save.isPending.value ? 'Saving' : editing ? 'Save' : 'Create circle' }}
        </button>
      </footer>
    </form>
  </ModalShell>

  <ConfirmModal
    v-if="confirmDelete && editing"
    :title="`Delete ${editing.name}?`"
    body="Only you will see the posts you shared with it. The people in it aren't notified."
    confirm-label="Delete"
    pending-label="Deleting"
    tone="danger"
    :pending="remove.isPending.value"
    :error="remove.isError.value ? getErrorMessage(remove.error.value) : ''"
    @confirm="onDelete"
    @close="confirmDelete = false"
  />
</template>
