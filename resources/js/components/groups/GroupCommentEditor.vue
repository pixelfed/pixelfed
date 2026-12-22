<script setup lang="ts">
import { computed, nextTick, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { fetchGroupMentions } from '@/api/groups'
import AppIcon from '@/components/AppIcon.vue'
import AutocompleteList from '@/components/AutocompleteList.vue'
import GroupDraftPreviewSheet from '@/components/groups/GroupDraftPreviewSheet.vue'
import { useAltRequired } from '@/composables/useAltRequired'
import { useAutocomplete } from '@/composables/useAutocomplete'
import { useGroupsConfig, useUpdateGroupComment } from '@/composables/useGroups'
import { getErrorMessage } from '@/lib/http'
import type { GroupComment } from '@/types/groups'
import { decodeEntities } from '@/utils/statuses'

const props = defineProps<{
  comment: GroupComment
  groupId: string
}>()

const emit = defineEmits<{
  done: []
}>()

const { t } = useI18n()
const config = useGroupsConfig()
const update = useUpdateGroupComment(() => props.groupId)

const photo = computed(() => props.comment.media_attachments?.[0] ?? null)
const startWarning = props.comment.spoiler_text?.trim() || (props.comment.sensitive ? '' : null)
const startAlt = decodeEntities(photo.value?.description)

const form = ref<HTMLFormElement | null>(null)
const field = ref<HTMLTextAreaElement | null>(null)
const text = ref(decodeEntities(props.comment.content_text))
const spoiler = ref<string | null>(startWarning)
const alt = ref(startAlt)
const editingAlt = ref(false)
const failure = ref('')
const previewing = ref(false)
const suggest = useAutocomplete(text, field, {
  accounts: (term) => fetchGroupMentions(props.groupId, term, props.comment.post_id),
})

const limits = computed(() => config.data.value?.limits)
const maxLength = computed(() => limits.value?.comment ?? 1500)
const maxWarning = computed(() => limits.value?.comment_warning ?? 140)
const maxAlt = computed(() => limits.value?.alt ?? 2000)
const remaining = computed(() => maxLength.value - [...text.value].length)
const dirty = computed(
  () =>
    text.value.trim() !== decodeEntities(props.comment.content_text).trim() ||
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
    !update.isPending.value &&
    remaining.value >= 0 &&
    [...(spoiler.value ?? '')].length <= maxWarning.value &&
    alt.value.length <= maxAlt.value &&
    (text.value.trim().length > 0 || !!photo.value),
)

onMounted(async () => {
  await nextTick()
  const el = field.value
  if (el) {
    el.focus()
    el.setSelectionRange(el.value.length, el.value.length)
  }
})

function toggleWarning() {
  spoiler.value = spoiler.value === null ? '' : null
}

function onKeydown(event: KeyboardEvent) {
  if (suggest.onKeydown(event)) {
    return
  }
  if (event.key === 'Escape') {
    event.preventDefault()
    emit('done')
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

function submit() {
  if (!canSave.value) {
    return
  }
  failure.value = ''
  update.mutate(
    {
      comment: props.comment,
      input: {
        content: text.value.trim(),
        sensitive: spoiler.value !== null,
        spoilerText: spoiler.value?.trim() ?? '',
        ...(photo.value ? { alt: alt.value.trim() } : {}),
      },
    },
    {
      onSuccess: () => emit('done'),
      onError: (error) => {
        failure.value = getErrorMessage(error, t('webui.groups.group_comment_editor.save_failed'))
      },
    },
  )
}

async function showIssue(start: number, end: number) {
  previewing.value = false
  await nextTick()
  field.value?.focus()
  field.value?.setSelectionRange(start, end)
}

const tool = 'flex size-9 items-center justify-center rounded-full hover:bg-hover'
</script>

<template>
  <form
    ref="form"
    class="flex w-full flex-col gap-1"
    :aria-label="t('webui.groups.group_comment_editor.form_label')"
    data-group-comment-editor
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
          :maxlength="maxWarning"
          :placeholder="t('webui.groups.group_comment_editor.warning_placeholder')"
          :aria-label="t('webui.groups.group_comment_editor.warning_label')"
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
          :aria-label="t('webui.common.comment')"
          :placeholder="t('webui.groups.group_comment_editor.write_placeholder')"
          class="block [field-sizing:content] max-h-60 min-h-10 w-full resize-none overflow-y-auto bg-transparent px-3.5 py-2 text-[15px] leading-[1.45] outline-none placeholder:text-mute"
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
            :aria-label="needsAlt ? t('webui.groups.group_comment_editor.alt_required_label') : undefined"
            class="absolute bottom-1 left-1 flex h-[18px] items-center rounded-[5px] px-1.5 text-[10px] font-bold tracking-[0.04em] text-white"
            :class="needsAlt ? 'bg-black/80 ring-2 ring-white' : 'bg-black/60'"
            @click="editingAlt = !editingAlt"
          >
            {{
              alt
                ? t('webui.groups.group_comment_editor.alt_badge')
                : t('webui.groups.group_comment_editor.alt_add_badge')
            }}
          </button>
        </div>
        <input
          v-if="editingAlt"
          v-model="alt"
          type="text"
          :maxlength="maxAlt"
          :placeholder="t('webui.groups.group_comment_editor.alt_placeholder')"
          :aria-label="t('webui.groups.group_comment_editor.alt_label')"
          :aria-required="needsAlt || undefined"
          class="h-9 rounded-[10px] border border-edge bg-surface px-3 text-[14px] outline-none focus:border-ink"
          @keydown.enter.prevent="editingAlt = false"
        />
        <p v-if="needsAlt" class="text-caption text-mute" data-group-comment-alt-hint>
          {{ t('webui.groups.group_comment_editor.alt_hint') }}
        </p>
      </div>

      <div class="flex items-center gap-0.5 px-1.5 pb-1.5">
        <button
          type="button"
          :aria-label="t('webui.groups.group_comment_editor.warning_label')"
          :aria-pressed="spoiler !== null"
          :class="[tool, spoiler !== null ? 'bg-hover text-ink' : 'text-mute hover:text-ink']"
          @click="toggleWarning"
        >
          <AppIcon name="warning-outline" :size="19" />
        </button>
        <button
          type="button"
          :aria-label="t('webui.common.preview')"
          :title="t('webui.common.preview')"
          :disabled="!text.trim()"
          :class="[tool, 'text-mute hover:text-ink disabled:opacity-40 disabled:hover:bg-transparent']"
          data-group-preview-open
          @click="previewing = true"
        >
          <AppIcon name="eye-outline" :size="19" />
        </button>
        <span class="flex-1" />
        <span
          class="mr-2 text-caption tabular-nums"
          :class="remaining < 0 ? 'font-semibold text-like' : remaining <= 100 ? 'text-ink-soft' : 'text-mute'"
          :aria-label="t('webui.groups.group_comment_editor.characters_left', { count: remaining })"
        >
          {{ remaining }}
        </span>
        <button
          type="button"
          class="h-8 rounded-full px-3 text-small font-semibold text-ink-soft hover:bg-hover"
          @click="emit('done')"
        >
          {{ t('webui.common.cancel') }}
        </button>
        <button
          type="submit"
          :disabled="!canSave"
          class="h-8 rounded-full px-4 text-small font-semibold"
          :class="canSave ? 'bg-accent text-on-accent' : 'bg-screen text-mute'"
        >
          {{ update.isPending.value ? t('webui.common.saving') : t('webui.common.save') }}
        </button>
      </div>
    </div>
    <p v-if="failure" class="pl-3 text-caption text-like" role="alert">{{ failure }}</p>
    <p v-else class="pl-3 text-caption text-mute">{{ t('webui.groups.group_comment_editor.keys_hint') }}</p>
    <GroupDraftPreviewSheet
      v-if="previewing"
      v-model:text="text"
      kind="comment"
      :group-id="groupId"
      :spoiler="spoiler"
      :photos="photo ? [{ url: photo.preview_url || photo.url, alt }] : []"
      :submit-label="t('webui.common.save')"
      :busy-label="t('webui.common.saving')"
      :can-submit="canSave"
      :busy="update.isPending.value"
      :failure="failure"
      @close="previewing = false"
      @submit="submit"
      @show="showIssue"
    />
  </form>
</template>
