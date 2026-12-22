<script setup lang="ts">
import { computed, nextTick, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import FormField from '@/components/FormField.vue'
import GroupDraftPreviewSheet from '@/components/groups/GroupDraftPreviewSheet.vue'
import GroupFormatBar from '@/components/groups/GroupFormatBar.vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import PostEditMedia from '@/components/PostEditMedia.vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import { altHint, missingAlt, useAltRequired } from '@/composables/useAltRequired'
import { useGroup, useGroupHistory } from '@/composables/useGroups'
import { GROUP_MAX_MEDIA, GROUP_TITLE_MAX, useGroupPostEditor } from '@/composables/useGroupPostEditor'
import { useSiteConfig } from '@/composables/useSiteConfig'
import { getErrorMessage } from '@/lib/http'
import type { GroupPost } from '@/types/groups'
import { primaryButton, secondaryButton, textareaClass } from '@/utils/form'
import { GROUP_PHOTO_TYPES, groupPhotoTypesText, groupTakesTitles } from '@/utils/groups'
import { takePastedImages } from '@/utils/paste'
import { MAX_EDITS } from '@/utils/statuses'

const props = defineProps<{
  post: GroupPost
}>()

const emit = defineEmits<{
  close: []
}>()

const { t } = useI18n()
const editor = useGroupPostEditor(props.post)
const postGroup = useGroup(() => props.post.group_id)
const titles = computed(() => groupTakesTitles(postGroup.data.value))
const {
  caption,
  title,
  titleOpen,
  media,
  selected,
  selectedIndex,
  dirty,
  hasMedia,
  canAdd,
  optimizing,
  addError,
  addNotice,
  update,
} = editor
const { limits } = useSiteConfig()
const history = useGroupHistory(
  () => props.post.group_id,
  'post',
  () => props.post.id,
  () => !!props.post.edited_at,
)

const picker = ref<HTMLInputElement | null>(null)
const titleInput = ref<HTMLInputElement | null>(null)
const captionInput = ref<HTMLTextAreaElement | null>(null)
const confirmDiscard = ref(false)
const previewing = ref(false)

const editsLeft = computed(() => {
  const rows = history.data.value?.length ?? 0
  return rows === 0 ? MAX_EDITS - 1 : Math.max(0, MAX_EDITS - rows)
})
const captionLength = computed(() => [...caption.value].length)
const captionTooLong = computed(() => captionLength.value > limits.value.captionLength)
const altTooLong = computed(() => media.value.some((item) => item.description.length > limits.value.altTextLength))
const altRequired = useAltRequired()
const photoCount = computed(() => media.value.filter((item) => item.kind === 'image').length)
const altMissing = computed(() =>
  missingAlt(
    altRequired.value,
    media.value.map((item) => ({ alt: item.description, photo: item.kind === 'image' })),
  ),
)
const empty = computed(
  () => media.value.length === 0 && !caption.value.trim() && !(titleOpen.value && title.value.trim()),
)
const canSave = computed(
  () =>
    dirty.value &&
    !(props.post.poll && !title.value.trim()) &&
    editsLeft.value > 0 &&
    !captionTooLong.value &&
    !altTooLong.value &&
    altMissing.value === 0 &&
    !empty.value &&
    !optimizing.value &&
    !update.isPending.value,
)
const previewTitle = computed(() => (titleOpen.value ? title.value.trim() : ''))
const previewPhotos = computed(() =>
  media.value.filter((item) => item.kind === 'image').map((item) => ({ url: item.previewUrl, alt: item.description })),
)
const canPreview = computed(() => !empty.value)
const failure = computed(() => (update.isError.value ? getErrorMessage(update.error.value) : addError.value))
const hint = computed(() => {
  if (editsLeft.value <= 0) {
    return t('webui.groups.group_post_edit_modal.no_edits_left')
  }
  if (empty.value) {
    return t('webui.groups.group_post_edit_modal.empty_hint')
  }
  if (altTooLong.value) {
    return t('webui.groups.group_post_edit_modal.alt_too_long')
  }
  if (altMissing.value) {
    return altHint(altMissing.value, photoCount.value, 'save')
  }
  if (optimizing.value) {
    return t('webui.groups.group_post_edit_modal.optimizing')
  }
  if (addNotice.value) {
    return addNotice.value
  }
  if (editsLeft.value <= 3) {
    return t('webui.groups.group_post_edit_modal.edits_left', { count: editsLeft.value }, editsLeft.value)
  }
  return ''
})

async function openTitle() {
  titleOpen.value = true
  await nextTick()
  titleInput.value?.focus()
}

function removeTitle() {
  title.value = ''
  titleOpen.value = false
}

function pick() {
  picker.value?.click()
}

function onFiles(event: Event) {
  const input = event.target as HTMLInputElement
  if (input.files) {
    editor.add(input.files)
  }
  input.value = ''
}

function onPaste(event: ClipboardEvent) {
  const files = takePastedImages(event)
  if (files.length > 0) {
    editor.add(files)
  }
}

function requestClose() {
  if (update.isPending.value) {
    return
  }
  if (dirty.value) {
    confirmDiscard.value = true
    return
  }
  emit('close')
}

function submit() {
  if (canSave.value) {
    editor.save(() => emit('close'))
  }
}

async function showIssue(start: number, end: number) {
  previewing.value = false
  await nextTick()
  captionInput.value?.focus()
  captionInput.value?.setSelectionRange(start, end)
}
</script>

<template>
  <ModalShell
    :label="t('webui.common.edit_post')"
    :panel="hasMedia ? 'w-full max-w-[1040px]' : 'w-full max-w-[600px]'"
    @close="requestClose"
  >
    <form
      data-group-post-editor
      class="flex max-h-full w-full flex-col overflow-hidden rounded-tile bg-surface"
      @submit.prevent="submit"
      @paste="onPaste"
    >
      <header class="flex h-16 shrink-0 items-center justify-between gap-3 border-b border-line pr-3 pl-7">
        <h2 class="truncate font-display text-title-sm">{{ t('webui.common.edit_post') }}</h2>
        <IconButton icon="close" :label="t('webui.common.close')" @click="requestClose" />
      </header>

      <div class="flex min-h-0 flex-wrap overflow-y-auto">
        <div v-if="hasMedia" class="flex min-w-0 flex-[1_1_480px] flex-col p-5">
          <PostEditMedia :editor="editor.list" :minimum="caption.trim() ? 0 : 1">
            <button
              v-if="canAdd"
              type="button"
              :aria-label="t('webui.groups.group_post_edit_modal.add_photos')"
              class="flex size-[68px] items-center justify-center rounded-[10px] border-[1.5px] border-dashed border-edge text-mute hover:border-ink hover:text-ink"
              @click="pick"
            >
              <AppIcon name="add" :size="22" />
            </button>
          </PostEditMedia>
        </div>

        <div
          class="flex min-w-0 flex-[1_1_360px] flex-col px-7 pt-5 pb-2"
          :class="hasMedia ? 'border-line lg:border-l' : ''"
        >
          <div class="flex flex-col gap-1.5 pb-4">
            <div class="flex min-h-touch items-center gap-2.5">
              <Avatar :src="post.account.avatar" :name="post.account.username" :size="32" />
              <span class="truncate text-[15px] font-semibold">{{ post.account.username }}</span>
            </div>
            <div v-if="titleOpen" class="flex items-center gap-1 border-b border-line" data-group-title-field>
              <label for="group-edit-title" class="sr-only">{{ t('webui.common.title') }}</label>
              <input
                id="group-edit-title"
                ref="titleInput"
                v-model="title"
                type="text"
                :maxlength="GROUP_TITLE_MAX"
                :placeholder="post.poll ? t('webui.groups.group_post_edit_modal.question') : t('webui.common.title')"
                class="h-11 min-w-0 flex-1 bg-transparent text-[17px] font-semibold outline-none placeholder:font-normal placeholder:text-mute"
              />
              <IconButton
                v-if="!post.poll"
                icon="close"
                :label="t('webui.groups.group_post_edit_modal.remove_title')"
                :size="18"
                @click="removeTitle"
              />
            </div>
            <GroupFormatBar v-model="caption" :textarea="captionInput" />
            <label for="group-edit-text" class="sr-only">
              {{ t('webui.groups.group_post_edit_modal.text_label') }}
            </label>
            <textarea
              id="group-edit-text"
              ref="captionInput"
              v-model="caption"
              rows="5"
              :placeholder="t('webui.groups.group_post_edit_modal.text_placeholder')"
              class="block w-full resize-none bg-transparent text-[16px] leading-[1.45] outline-none placeholder:text-mute"
            />
            <span class="self-end text-caption" :class="captionTooLong ? 'text-like' : 'text-mute'">
              {{ captionLength }} / {{ limits.captionLength }}
            </span>
          </div>

          <div v-if="selected" class="border-t border-line py-4">
            <FormField
              :label="
                altRequired && selected.kind === 'image'
                  ? t('webui.groups.group_post_edit_modal.alt_label_required', { number: selectedIndex + 1 })
                  : t('webui.groups.group_post_edit_modal.alt_label', { number: selectedIndex + 1 })
              "
              for="group-edit-alt"
              :count="selected.description.length"
              :max="limits.altTextLength"
            >
              <textarea
                id="group-edit-alt"
                v-model="selected.description"
                :aria-required="altRequired && selected.kind === 'image'"
                rows="2"
                :placeholder="t('webui.groups.group_post_edit_modal.alt_placeholder')"
                :class="textareaClass"
              />
            </FormField>
          </div>

          <div v-if="!titleOpen && titles" class="border-t border-line">
            <button
              type="button"
              class="flex min-h-14 w-full items-center gap-3 text-left font-semibold"
              data-group-title-toggle
              @click="openTitle"
            >
              <AppIcon name="text-outline" :size="22" />
              <span class="flex flex-col">
                {{ t('webui.groups.group_post_edit_modal.add_title') }}
                <span class="text-caption font-normal text-mute">
                  {{ t('webui.groups.group_post_edit_modal.add_title_hint') }}
                </span>
              </span>
            </button>
          </div>

          <div v-if="!hasMedia && !post.poll" class="border-t border-line">
            <button type="button" class="flex min-h-14 w-full items-center gap-3 text-left font-semibold" @click="pick">
              <AppIcon name="image-outline" :size="22" />
              <span class="flex flex-col">
                {{ t('webui.groups.group_post_edit_modal.add_photos') }}
                <span class="text-caption font-normal text-mute">
                  {{
                    t('webui.groups.group_post_edit_modal.add_photos_hint', {
                      count: GROUP_MAX_MEDIA,
                      types: groupPhotoTypesText(),
                    })
                  }}
                </span>
              </span>
            </button>
          </div>

          <input
            ref="picker"
            type="file"
            :accept="GROUP_PHOTO_TYPES.join(',')"
            multiple
            class="sr-only"
            tabindex="-1"
            aria-hidden="true"
            @change="onFiles"
          />
        </div>
      </div>

      <footer class="flex shrink-0 flex-wrap items-center justify-end gap-3 border-t border-line px-7 py-3.5">
        <span
          v-if="failure || hint"
          class="mr-auto text-caption"
          :class="failure ? 'text-like' : 'text-mute'"
          :role="failure ? 'alert' : 'status'"
        >
          {{ failure || hint }}
        </span>
        <button type="button" :class="secondaryButton" :disabled="update.isPending.value" @click="requestClose">
          {{ t('webui.common.cancel') }}
        </button>
        <button
          type="button"
          :class="[secondaryButton, 'gap-1.5']"
          :disabled="!canPreview"
          data-group-preview-open
          @click="previewing = true"
        >
          <AppIcon name="eye-outline" :size="17" />
          {{ t('webui.common.preview') }}
        </button>
        <button type="submit" :class="primaryButton" :disabled="!canSave">
          {{ update.isPending.value ? t('webui.common.saving') : t('webui.common.save') }}
        </button>
      </footer>
    </form>
  </ModalShell>

  <GroupDraftPreviewSheet
    v-if="previewing"
    v-model:text="caption"
    :group-id="post.group_id"
    :title="previewTitle"
    :photos="previewPhotos"
    :poll-options="post.poll?.options.map((option) => option.title) ?? []"
    :submit-label="t('webui.common.save')"
    :busy-label="t('webui.common.saving')"
    :can-submit="canSave"
    :busy="update.isPending.value"
    :failure="update.isError.value ? failure : ''"
    @close="previewing = false"
    @submit="submit"
    @show="showIssue"
  />

  <ConfirmModal
    v-if="confirmDiscard"
    :title="t('webui.groups.group_post_edit_modal.discard_title')"
    :body="t('webui.groups.group_post_edit_modal.discard_body')"
    :confirm-label="t('webui.common.discard')"
    tone="danger"
    @confirm="emit('close')"
    @close="confirmDiscard = false"
  />
</template>
