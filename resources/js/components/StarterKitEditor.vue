<script setup lang="ts">
import { useQuery } from '@tanstack/vue-query'
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import { keys } from '@/api/keys'
import { fetchAccountSettings } from '@/api/settings'
import AppIcon from '@/components/AppIcon.vue'
import FormField from '@/components/FormField.vue'
import IconButton from '@/components/IconButton.vue'
import KitFaces from '@/components/KitFaces.vue'
import KitLayoutPicker from '@/components/KitLayoutPicker.vue'
import KitPickRow, { type PickRowState } from '@/components/KitPickRow.vue'
import ModalShell from '@/components/ModalShell.vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import SwitchRow from '@/components/SwitchRow.vue'
import { useLayout } from '@/composables/useLayout'
import {
  useDeleteStarterKit,
  useKitPeople,
  useKitSuggestions,
  useSaveStarterKit,
  type KitPick,
} from '@/composables/useStarterKits'
import { useToast } from '@/composables/useToast'
import { getErrorMessage } from '@/lib/http'
import type {
  Account,
  StarterKit,
  StarterKitCandidate,
  StarterKitDecision,
  StarterKitDetail,
  StarterKitLayout,
} from '@/types/pixelfed'
import { pluralize } from '@/utils/format'
import { inputClass, primaryButton, secondaryButton, selectClass, textareaClass } from '@/utils/form'
import {
  accountDomain,
  cantAddReason,
  KIT_DEFAULT_MAX_ITEMS,
  KIT_DESCRIPTION_LIMIT,
  KIT_NAME_LIMIT,
  languageCode,
  topicFrom,
  validTopic,
} from '@/utils/starterKits'

type Step = 'people' | 'details'

const props = withDefaults(
  defineProps<{
    kit?: StarterKitDetail | null
    maxItems?: number
    seed?: { account: Account; decision: StarterKitDecision | null } | null
  }>(),
  {
    kit: null,
    maxItems: KIT_DEFAULT_MAX_ITEMS,
    seed: null,
  },
)

const emit = defineEmits<{
  close: []
  saved: [kit: StarterKit]
  deleted: []
}>()

const { isCompact } = useLayout()
const toast = useToast()
const editing = !!props.kit
const kitId = computed(() => props.kit?.id ?? null)
const step = ref<Step>(editing ? 'details' : 'people')
const search = ref<HTMLInputElement | null>(null)

const initial: KitPick[] = (props.kit?.members ?? [])
  .filter((member) => member.state === 'accepted' || member.state === 'pending')
  .map((member) => ({ account: member.account, decision: null, itemId: member.item_id, state: member.state }))
const picks = ref<KitPick[]>(
  !editing && props.seed
    ? [{ account: props.seed.account, decision: props.seed.decision, itemId: null, state: null }]
    : [...initial],
)
const pickedIds = computed(() => new Set(picks.value.map((pick) => pick.account.id)))
const full = computed(() => picks.value.length >= props.maxItems)

const query = ref('')
const term = ref('')
let timer: ReturnType<typeof setTimeout> | undefined

watch(query, (value) => {
  clearTimeout(timer)
  timer = setTimeout(() => {
    term.value = value.trim()
  }, 250)
})

onBeforeUnmount(() => clearTimeout(timer))

const people = useKitPeople(term, kitId)
const suggestions = useKitSuggestions(
  kitId,
  computed(() => step.value === 'people'),
)
const searching = computed(() => term.value.length > 0)
const results = computed(() => people.data.value ?? [])
const suggested = computed(() => suggestions.data.value ?? [])

const settings = useQuery({
  queryKey: keys.settings('account'),
  queryFn: fetchAccountSettings,
  staleTime: 60_000,
})

const form = reactive({
  name: props.kit?.name ?? '',
  description: props.kit?.description ?? '',
  topic: props.kit?.tag?.name ?? '',
  language: props.kit?.language ?? '',
  discoverable: props.kit?.discoverable ?? true,
  sensitive: !!(props.kit?.sensitive || props.kit?.sensitive_by_staff),
  layout: (props.kit?.layout ?? 'cards') as StarterKitLayout,
})

watch(
  () => form.topic,
  (value) => {
    const clean = topicFrom(value)
    if (clean !== value) {
      form.topic = clean
    }
  },
)

const languages = computed(() => {
  const list: { code: string; name: string }[] = []
  for (const option of settings.data.value?.languages ?? []) {
    const code = languageCode(option.code)
    if (code && !list.some((entry) => entry.code === code)) {
      list.push({ code, name: option.name })
    }
  }
  if (form.language && !list.some((entry) => entry.code === form.language)) {
    list.unshift({ code: form.language, name: form.language })
  }
  return list
})

let languagePicked = editing

function pickLanguage() {
  languagePicked = true
}

watch(
  () => settings.data.value?.language,
  (language) => {
    const code = languageCode(language)
    if (!languagePicked && !form.language && code) {
      form.language = code
    }
  },
  { immediate: true },
)

const save = useSaveStarterKit()
const remove = useDeleteStarterKit()
const confirmDelete = ref(false)

const topicError = computed(() => (validTopic(form.topic) ? '' : 'Use letters, numbers and underscores.'))
const failure = computed(() => (save.isError.value ? getErrorMessage(save.error.value) : ''))
const canSave = computed(
  () =>
    form.name.trim().length > 0 &&
    form.name.length <= KIT_NAME_LIMIT &&
    form.description.length <= KIT_DESCRIPTION_LIMIT &&
    !topicError.value &&
    (editing || picks.value.length > 0) &&
    !save.isPending.value,
)
const canNext = computed(() => editing || picks.value.length > 0)

const heading = computed(() => {
  if (step.value === 'people') {
    return editing ? 'Edit people' : 'Pick people'
  }
  return editing ? 'Edit starter kit' : 'Name it'
})
const primaryLabel = computed(() => {
  if (step.value === 'people') {
    return editing ? 'Done' : 'Next'
  }
  if (save.isPending.value) {
    return 'Saving'
  }
  return editing ? 'Save' : 'Create'
})
const primaryDisabled = computed(() => (step.value === 'people' ? !canNext.value : !canSave.value))
const visibilityHint = computed(() =>
  form.discoverable ? 'Shown on your profile.' : 'Not shown on your profile. Anyone with the link can open it.',
)
const pickFaces = computed(() =>
  picks.value
    .slice(0, 5)
    .map((pick) => ({ id: pick.account.id, avatar: pick.account.avatar, acct: pick.account.acct })),
)

function previous(id: string): KitPick | undefined {
  return initial.find((pick) => pick.account.id === id)
}

function rowState(candidate: StarterKitCandidate): PickRowState {
  if (pickedIds.value.has(candidate.account.id)) {
    return 'added'
  }
  if (previous(candidate.account.id)) {
    return 'add'
  }
  return cantAddReason(candidate) ? 'no' : 'add'
}

function rowSub(candidate: StarterKitCandidate): string {
  if (rowState(candidate) === 'no') {
    return cantAddReason(candidate) ?? ''
  }
  return ''
}

function pickState(pick: KitPick): PickRowState {
  return pick.state === 'pending' ? 'waiting' : 'in'
}

function pickSub(pick: KitPick): string {
  const domain = accountDomain(pick.account)
  if (pick.state === 'pending') {
    return domain ? `Waiting for ${domain} to confirm` : 'Waiting to confirm'
  }
  if (!pick.state && pick.decision === 'manual') {
    return domain ? `${domain} will confirm` : 'They will confirm'
  }
  return ''
}

function add(candidate: StarterKitCandidate) {
  if (full.value || pickedIds.value.has(candidate.account.id)) {
    return
  }
  picks.value = [
    ...picks.value,
    previous(candidate.account.id) ?? {
      account: candidate.account,
      decision: candidate.decision,
      itemId: null,
      state: null,
    },
  ]
}

function drop(id: string) {
  picks.value = picks.value.filter((pick) => pick.account.id !== id)
}

function go(next: Step) {
  step.value = next
  save.reset()
  if (next === 'people' && !isCompact.value) {
    nextTick(() => search.value?.focus())
  }
}

function submit() {
  if (!canSave.value) {
    return
  }
  save.mutate(
    {
      id: kitId.value,
      input: {
        name: form.name.trim(),
        description: form.description.trim() || null,
        tag_name: form.topic || null,
        language: form.language || null,
        discoverable: form.discoverable,
        sensitive: form.sensitive,
        layout: form.layout,
      },
      picks: picks.value,
      initial,
    },
    {
      onSuccess: (result) => {
        if (result.failed.length) {
          toast.show({
            message: `Saved, but ${pluralize(result.failed.length, 'person', 'people')} couldn't be updated.`,
          })
        }
        emit('saved', result.kit)
      },
    },
  )
}

function primary() {
  if (step.value === 'people') {
    if (canNext.value) {
      go('details')
    }
    return
  }
  submit()
}

function back() {
  if (step.value === 'details' && !editing) {
    go('people')
    return
  }
  if (step.value === 'people' && editing) {
    go('details')
    return
  }
  emit('close')
}

function openDelete() {
  remove.reset()
  confirmDelete.value = true
}

function onDelete() {
  const id = kitId.value
  if (!id) {
    return
  }
  remove.mutate(id, {
    onSuccess: () => {
      confirmDelete.value = false
      emit('deleted')
    },
  })
}

onMounted(() => {
  if (step.value === 'people' && !isCompact.value) {
    nextTick(() => search.value?.focus())
  }
})

const sectionLabel = 'flex items-center justify-between gap-3 pt-2 text-caption font-semibold text-mute'
</script>

<template>
  <ModalShell
    :label="heading"
    :padding="isCompact ? 'p-0' : 'p-6'"
    :panel="isCompact ? 'size-full' : 'w-full max-w-[560px]'"
    @close="emit('close')"
  >
    <form
      class="flex max-h-full w-full flex-col overflow-hidden bg-surface"
      :class="isCompact ? 'h-full' : 'rounded-tile'"
      data-kit-editor
      :data-step="step"
      @submit.prevent="primary"
    >
      <header
        v-if="isCompact"
        class="grid h-14 shrink-0 grid-cols-[minmax(88px,auto)_1fr_minmax(88px,auto)] items-center border-b border-line px-1.5"
      >
        <span class="flex">
          <IconButton
            :icon="(step === 'details' && !editing) || (step === 'people' && editing) ? 'chevron-back' : 'close'"
            :label="(step === 'details' && !editing) || (step === 'people' && editing) ? 'Back' : 'Close'"
            @click="back"
          />
        </span>
        <h2 class="truncate text-center font-display text-[17px] font-bold tracking-[-0.02em]">{{ heading }}</h2>
        <span class="flex justify-end">
          <button
            type="submit"
            class="min-h-touch px-3 text-[15px] font-bold text-accent disabled:opacity-40"
            :disabled="primaryDisabled"
          >
            {{ primaryLabel }}
          </button>
        </span>
      </header>
      <header v-else class="flex h-16 shrink-0 items-center justify-between gap-3 border-b border-line pr-3 pl-7">
        <h2 class="truncate font-display text-title-sm">{{ heading }}</h2>
        <IconButton icon="close" label="Close" @click="emit('close')" />
      </header>

      <div class="flex min-h-0 flex-1 flex-col gap-5 overflow-y-auto py-5" :class="isCompact ? 'px-4' : 'px-7'">
        <p v-if="isCompact && failure" class="text-small text-like" role="alert">{{ failure }}</p>

        <template v-if="step === 'people'">
          <div class="flex flex-col gap-1.5">
            <label for="kit-search" class="text-small font-semibold text-mute">People</label>
            <div class="relative">
              <AppIcon
                name="search-outline"
                :size="18"
                class="pointer-events-none absolute top-1/2 left-3.5 -translate-y-1/2 text-mute"
              />
              <input
                id="kit-search"
                ref="search"
                v-model="query"
                type="search"
                autocomplete="off"
                autocapitalize="none"
                spellcheck="false"
                placeholder="Search people to add"
                :class="[inputClass, 'pr-12 pl-10 [&::-webkit-search-cancel-button]:hidden']"
                @keydown.enter.prevent
              />
              <button
                v-if="query"
                type="button"
                aria-label="Clear search"
                class="absolute top-1/2 right-1 flex size-10 -translate-y-1/2 items-center justify-center rounded-full text-mute hover:bg-tile hover:text-ink"
                @click="query = ''"
              >
                <AppIcon name="close" :size="16" />
              </button>
            </div>
          </div>

          <section v-if="searching" aria-labelledby="kit-results" class="flex flex-col" data-kit-results>
            <h3 id="kit-results" :class="sectionLabel">Results</h3>
            <p v-if="people.isPending.value" class="py-4 text-small text-mute" role="status">Searching</p>
            <p v-else-if="people.isError.value" class="py-4 text-small text-mute" role="alert">
              Search didn't work. Try again.
            </p>
            <p v-else-if="results.length === 0" class="py-4 text-small text-pretty text-mute">
              No one found. For someone on another server, try their full handle, like @name@server.
            </p>
            <ul v-else>
              <li v-for="candidate in results" :key="candidate.account.id">
                <KitPickRow
                  :account="candidate.account"
                  :state="rowState(candidate)"
                  :sub="rowSub(candidate)"
                  :disabled="full"
                  @add="add(candidate)"
                  @remove="drop(candidate.account.id)"
                />
              </li>
            </ul>
          </section>

          <section
            v-else-if="suggested.length"
            aria-labelledby="kit-suggested"
            class="flex flex-col"
            data-kit-suggested
          >
            <h3 id="kit-suggested" :class="sectionLabel">Suggested from who you follow</h3>
            <ul>
              <li v-for="candidate in suggested" :key="candidate.account.id">
                <KitPickRow
                  :account="candidate.account"
                  :state="rowState(candidate)"
                  :sub="rowSub(candidate)"
                  :disabled="full"
                  @add="add(candidate)"
                  @remove="drop(candidate.account.id)"
                />
              </li>
            </ul>
          </section>

          <section v-if="picks.length" aria-labelledby="kit-picked" class="flex flex-col" data-kit-picked>
            <h3 id="kit-picked" :class="sectionLabel">
              In this kit
              <span class="font-normal">{{ picks.length }} of {{ maxItems }}</span>
            </h3>
            <ul>
              <li v-for="pick in picks" :key="pick.account.id">
                <KitPickRow
                  :account="pick.account"
                  :state="pickState(pick)"
                  :sub="pickSub(pick)"
                  @remove="drop(pick.account.id)"
                />
              </li>
            </ul>
          </section>

          <p v-if="full" class="text-caption text-like" role="status">
            Starter kits can have up to {{ maxItems }} people.
          </p>
          <p class="text-caption text-pretty text-mute">
            People on other servers are added once their server confirms. Some accounts don't allow starter kits.
          </p>
        </template>

        <template v-else>
          <FormField label="Name" for="kit-name" :count="form.name.length" :max="KIT_NAME_LIMIT">
            <input
              id="kit-name"
              v-model="form.name"
              type="text"
              autocomplete="off"
              placeholder="Film shooters worth following"
              :class="inputClass"
            />
          </FormField>

          <FormField
            label="Description"
            for="kit-description"
            :count="form.description.length"
            :max="KIT_DESCRIPTION_LIMIT"
          >
            <textarea
              id="kit-description"
              v-model="form.description"
              rows="3"
              placeholder="Who's in it, and why they're worth following"
              :class="textareaClass"
            />
          </FormField>

          <div class="grid grid-cols-2 gap-2.5">
            <FormField label="Topic" for="kit-topic" :error="topicError">
              <div class="relative">
                <AppIcon
                  name="pricetag-outline"
                  :size="18"
                  class="pointer-events-none absolute top-1/2 left-3.5 -translate-y-1/2 text-mute"
                />
                <input
                  id="kit-topic"
                  v-model="form.topic"
                  type="text"
                  autocomplete="off"
                  autocapitalize="none"
                  maxlength="100"
                  placeholder="hashtag"
                  :class="[inputClass, 'pl-10']"
                />
              </div>
            </FormField>
            <FormField label="Language" for="kit-language">
              <div class="relative">
                <select id="kit-language" v-model="form.language" :class="selectClass" @change="pickLanguage">
                  <option value="">Not set</option>
                  <option v-for="option in languages" :key="option.code" :value="option.code">
                    {{ option.name }}
                  </option>
                </select>
                <AppIcon
                  name="chevron-down"
                  :size="16"
                  class="pointer-events-none absolute top-1/2 right-3.5 -translate-y-1/2 text-mute"
                />
              </div>
            </FormField>
          </div>

          <div class="flex flex-col gap-2">
            <span id="kit-visibility" class="text-small font-semibold text-mute">Who can find it</span>
            <div
              role="radiogroup"
              aria-labelledby="kit-visibility"
              class="inline-flex self-start rounded-full bg-tile p-[3px]"
            >
              <button
                type="button"
                role="radio"
                :aria-checked="form.discoverable"
                class="inline-flex h-9 items-center gap-1.5 rounded-full px-3.5 text-small font-semibold"
                :class="form.discoverable ? 'bg-surface shadow-[0_1px_2px_rgb(0_0_0/0.12)]' : 'text-mute'"
                @click="form.discoverable = true"
              >
                <AppIcon name="globe-outline" :size="15" />
                Public
              </button>
              <button
                type="button"
                role="radio"
                :aria-checked="!form.discoverable"
                class="inline-flex h-9 items-center gap-1.5 rounded-full px-3.5 text-small font-semibold"
                :class="!form.discoverable ? 'bg-surface shadow-[0_1px_2px_rgb(0_0_0/0.12)]' : 'text-mute'"
                @click="form.discoverable = false"
              >
                <AppIcon name="link-outline" :size="15" />
                Unlisted
              </button>
            </div>
            <p class="text-caption text-mute">{{ visibilityHint }}</p>
          </div>

          <div class="flex flex-col border-y border-line py-1">
            <SwitchRow
              v-model="form.sensitive"
              label="Sensitive"
              :disabled="!!kit?.sensitive_by_staff"
              :hint="
                kit?.sensitive_by_staff
                  ? 'Marked sensitive by staff, so it stays on.'
                  : 'Photos on the kit\'s page stay hidden until someone chooses to see them.'
              "
            />
          </div>

          <div class="flex flex-col gap-2">
            <span class="text-small font-semibold text-mute">Page layout</span>
            <KitLayoutPicker v-model="form.layout" />
          </div>

          <div class="flex min-h-14 items-center gap-2.5 rounded-[14px] bg-tile px-3 py-2.5" data-kit-people-summary>
            <KitFaces v-if="picks.length" :faces="pickFaces" :size="32" :extra="picks.length - pickFaces.length" />
            <span class="text-[14px] font-semibold">{{ pluralize(picks.length, 'person', 'people') }}</span>
            <span class="flex-1" />
            <button type="button" class="min-h-touch px-1 text-small font-semibold text-accent" @click="go('people')">
              Edit
            </button>
          </div>

          <button
            v-if="isCompact && editing"
            type="button"
            class="min-h-touch self-start text-small font-semibold text-like"
            @click="openDelete"
          >
            Delete starter kit
          </button>
        </template>
      </div>

      <footer
        v-if="!isCompact"
        class="flex shrink-0 flex-wrap items-center justify-end gap-3 border-t border-line px-7 py-3.5"
      >
        <template v-if="step === 'people'">
          <span class="mr-auto flex min-w-0 items-center gap-3">
            <span v-if="!editing" class="flex gap-1.5" aria-hidden="true">
              <span class="h-1.5 w-[18px] rounded-full bg-ink" />
              <span class="size-1.5 rounded-full bg-line" />
            </span>
            <KitFaces v-if="picks.length" :faces="pickFaces.slice(0, 3)" :size="26" />
            <span class="text-small text-mute" data-kit-count>{{ picks.length }} of {{ maxItems }}</span>
          </span>
          <button type="submit" :class="primaryButton" :disabled="primaryDisabled">{{ primaryLabel }}</button>
        </template>
        <template v-else>
          <button
            v-if="editing"
            type="button"
            class="mr-auto min-h-touch text-small font-semibold text-like"
            @click="openDelete"
          >
            Delete
          </button>
          <span v-else class="mr-auto flex gap-1.5" aria-hidden="true">
            <span class="size-1.5 rounded-full bg-line" />
            <span class="h-1.5 w-[18px] rounded-full bg-ink" />
          </span>
          <span v-if="failure" class="text-caption text-like" role="alert">{{ failure }}</span>
          <button type="button" :class="secondaryButton" @click="editing ? emit('close') : go('people')">
            {{ editing ? 'Cancel' : 'Back' }}
          </button>
          <button type="submit" :class="primaryButton" :disabled="primaryDisabled">{{ primaryLabel }}</button>
        </template>
      </footer>
    </form>
  </ModalShell>

  <ConfirmModal
    v-if="confirmDelete && kit"
    title="Delete starter kit"
    :body="`“${kit.name}” will be deleted. The people in it aren't affected.`"
    confirm-label="Delete"
    pending-label="Deleting"
    tone="danger"
    :pending="remove.isPending.value"
    :error="remove.isError.value ? getErrorMessage(remove.error.value) : ''"
    @confirm="onDelete"
    @close="confirmDelete = false"
  />
</template>
