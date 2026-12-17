<script setup lang="ts">
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import AutocompleteList from '@/components/AutocompleteList.vue'
import EmojiButton from '@/components/emoji/EmojiButton.vue'
import { useAltRequired } from '@/composables/useAltRequired'
import { useAutocomplete } from '@/composables/useAutocomplete'
import { useCommentEdit } from '@/composables/usePostEditor'
import { useSiteConfig } from '@/composables/useSiteConfig'
import { getErrorMessage } from '@/lib/http'
import type { Status } from '@/types/pixelfed'
import { decodeEntities, SPOILER_LIMIT } from '@/utils/statuses'

const MAX_HEIGHT = 240

const props = defineProps<{
  comment: Status
}>()

const emit = defineEmits<{
  done: []
}>()

const { limits } = useSiteConfig()
const save = useCommentEdit(() => props.comment)

const uid = `comment-edit-${Math.random().toString(36).slice(2, 8)}`
const photo = computed(() => props.comment.media_attachments?.[0] ?? null)
const startText = decodeEntities(props.comment.content_text)
const startWarning = decodeEntities(props.comment.spoiler_text).trim() || (props.comment.sensitive ? '' : null)
const startAlt = decodeEntities(photo.value?.description)

const form = ref<HTMLFormElement | null>(null)
const field = ref<HTMLTextAreaElement | null>(null)
const text = ref(startText)
const spoiler = ref<string | null>(startWarning)
const alt = ref(startAlt)
const editingAlt = ref(false)
const suggest = useAutocomplete(text, field)

const remaining = computed(() => limits.value.captionLength - text.value.length)
const dirty = computed(
  () =>
    text.value.trim() !== startText.trim() ||
    (spoiler.value === null) !== (startWarning === null) ||
    (spoiler.value ?? '').trim() !== (startWarning ?? '').trim() ||
    alt.value.trim() !== startAlt.trim(),
)
const altRequired = useAltRequired()
const needsAlt = computed(() => altRequired.value && photo.value?.type === 'image' && !alt.value.trim())
const canSave = computed(
  () =>
    dirty.value &&
    !needsAlt.value &&
    !save.isPending.value &&
    remaining.value >= 0 &&
    (spoiler.value ?? '').length <= SPOILER_LIMIT &&
    alt.value.length <= limits.value.altTextLength &&
    (text.value.trim().length > 0 || !!photo.value),
)
const failure = computed(() =>
  save.isError.value ? getErrorMessage(save.error.value, 'Your edit was not saved.') : '',
)

function resize() {
  const el = field.value
  if (!el) {
    return
  }
  el.style.height = 'auto'
  el.style.height = `${Math.min(el.scrollHeight, MAX_HEIGHT)}px`
}

watch(text, () => nextTick(resize))

onMounted(async () => {
  await nextTick()
  resize()
  const el = field.value
  if (el) {
    el.focus()
    el.setSelectionRange(el.value.length, el.value.length)
  }
})

function cancel() {
  if (!save.isPending.value) {
    emit('done')
  }
}

function onKeydown(event: KeyboardEvent) {
  if (suggest.onKeydown(event)) {
    return
  }
  if (event.key === 'Escape') {
    event.preventDefault()
    event.stopPropagation()
    cancel()
  } else if (event.key === 'Enter' && (event.metaKey || event.ctrlKey)) {
    event.preventDefault()
    submit()
  }
}

function onFocusOut(event: FocusEvent) {
  const next = event.relatedTarget
  if (next instanceof Node && form.value?.contains(next)) {
    return
  }
  suggest.onBlur()
}

function toggleWarning() {
  spoiler.value = spoiler.value === null ? '' : null
}

function submit() {
  if (!canSave.value) {
    return
  }
  const altChanged = !!photo.value && alt.value.trim() !== startAlt.trim()
  save.mutate(
    {
      text: text.value.trim(),
      spoiler: spoiler.value === null ? null : spoiler.value.trim(),
      alt: altChanged && photo.value ? { id: photo.value.id, description: alt.value.trim() } : null,
    },
    {
      onSuccess: () => emit('done'),
    },
  )
}

const tool = 'flex size-9 items-center justify-center rounded-full hover:bg-hover'
</script>

<template>
  <form
    ref="form"
    class="flex w-full flex-col gap-1"
    aria-label="Edit comment"
    data-comment-editor
    @submit.prevent="submit"
    @focusout="onFocusOut"
  >
    <div class="min-w-0 rounded-[20px] bg-tile ring-1 ring-edge">
      <label v-if="spoiler !== null" class="flex h-10 items-center gap-2 border-b border-line px-3.5">
        <span class="shrink-0 text-mute">
          <AppIcon name="warning-outline" :size="15" />
        </span>
        <input
          v-model="spoiler"
          type="text"
          :maxlength="SPOILER_LIMIT"
          placeholder="Content warning, what is this about?"
          aria-label="Content warning"
          class="min-w-0 flex-1 bg-transparent text-[14px] font-semibold outline-none placeholder:font-normal placeholder:text-mute"
          @keydown="onKeydown"
        />
      </label>

      <div class="relative">
        <textarea
          ref="field"
          v-model="text"
          rows="1"
          role="combobox"
          aria-multiline="true"
          aria-autocomplete="list"
          :aria-expanded="suggest.open.value"
          :aria-controls="`${suggest.uid}-list`"
          :aria-activedescendant="suggest.activeId.value"
          :aria-describedby="`${uid}-keys`"
          aria-label="Comment"
          placeholder="Write a comment"
          class="block max-h-60 min-h-10 w-full resize-none overflow-y-auto bg-transparent px-3.5 py-2 text-[15px] leading-[1.45] outline-none placeholder:text-mute"
          @input="suggest.detect"
          @click="suggest.detect"
          @keyup="suggest.onKeyup"
          @keydown="onKeydown"
        />
        <AutocompleteList :autocomplete="suggest" placement="below" />
      </div>

      <div v-if="photo" class="flex flex-col gap-2 px-3.5 pb-2">
        <div class="relative size-[88px] overflow-hidden rounded-[12px] bg-screen">
          <img :src="photo.preview_url || photo.url" :alt="alt" class="size-full object-cover" />
          <button
            type="button"
            :aria-expanded="editingAlt"
            :aria-label="needsAlt ? 'Add alt text, required' : 'Alt text'"
            class="absolute bottom-1 left-1 flex h-[18px] items-center rounded-[5px] px-1.5 text-[10px] font-bold tracking-[0.04em] text-white"
            :class="needsAlt ? 'bg-black/80 ring-2 ring-white' : 'bg-black/60'"
            @click="editingAlt = !editingAlt"
          >
            {{ alt ? 'ALT' : '+ ALT' }}
          </button>
        </div>
        <input
          v-if="editingAlt"
          v-model="alt"
          type="text"
          :maxlength="limits.altTextLength"
          placeholder="Describe this photo for people who can't see it"
          aria-label="Alt text"
          :aria-required="needsAlt || undefined"
          class="h-9 rounded-[10px] border border-edge bg-surface px-3 text-[14px] outline-none focus:border-ink"
          @keydown.enter.prevent="editingAlt = false"
        />
        <p v-if="needsAlt" class="text-caption text-mute">Add alt text to save this photo.</p>
      </div>

      <div class="flex items-center gap-0.5 px-1.5 pb-1.5">
        <button
          type="button"
          aria-label="Content warning"
          :aria-pressed="spoiler !== null"
          :class="[tool, spoiler !== null ? 'bg-hover text-ink' : 'text-mute hover:text-ink']"
          @click="toggleWarning"
        >
          <AppIcon name="warning-outline" :size="19" />
        </button>
        <EmojiButton :field="field" quick :size="19" />
        <span class="flex-1" />
        <span
          class="mr-2 text-caption tabular-nums"
          :class="remaining < 0 ? 'font-semibold text-like' : remaining <= 100 ? 'text-ink-soft' : 'text-mute'"
          :aria-label="`${remaining} characters left`"
        >
          {{ remaining }}
        </span>
        <button
          type="button"
          class="h-8 rounded-full px-3 text-small font-semibold text-ink-soft hover:bg-hover"
          :disabled="save.isPending.value"
          @click="cancel"
        >
          Cancel
        </button>
        <button
          type="submit"
          :disabled="!canSave"
          class="h-8 rounded-full px-4 text-small font-semibold"
          :class="canSave ? 'bg-accent text-on-accent' : 'bg-screen text-mute'"
        >
          {{ save.isPending.value ? 'Saving' : 'Save' }}
        </button>
      </div>
    </div>
    <p v-if="failure" class="pl-3 text-caption text-like" role="alert">{{ failure }}</p>
    <p :id="`${uid}-keys`" class="pl-3 text-caption text-mute">Escape to cancel. Control or Command and Enter saves.</p>
  </form>
</template>
