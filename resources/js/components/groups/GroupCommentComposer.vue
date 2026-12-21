<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { fetchGroupMentions } from '@/api/groups'
import type { KlipyItem } from '@/api/klipy'
import AppIcon from '@/components/AppIcon.vue'
import AutocompleteList from '@/components/AutocompleteList.vue'
import Avatar from '@/components/Avatar.vue'
import EmojiButton from '@/components/emoji/EmojiButton.vue'
import GroupDraftPreviewSheet from '@/components/groups/GroupDraftPreviewSheet.vue'
import KlipyMark from '@/components/KlipyMark.vue'
import KlipyPicker from '@/components/KlipyPicker.vue'
import { useAltRequired } from '@/composables/useAltRequired'
import { useAutocomplete } from '@/composables/useAutocomplete'
import { onePhotoChoice, useDropTarget } from '@/composables/useFileDrop'
import { useCreateGroupComment, useGroupsConfig } from '@/composables/useGroups'
import { useSession } from '@/composables/useSession'
import { useSiteConfig } from '@/composables/useSiteConfig'
import { getErrorMessage } from '@/lib/http'
import type { GroupComment } from '@/types/groups'
import { GROUP_PHOTO_TYPES, groupPhotoTypesText } from '@/utils/groups'
import { takePastedImages } from '@/utils/paste'

const IMAGE_TYPES = GROUP_PHOTO_TYPES

const props = withDefaults(
  defineProps<{
    groupId: string
    postId: string
    replyTo?: GroupComment | null
    placement?: 'above' | 'below'
    size?: number
  }>(),
  {
    replyTo: null,
    placement: 'above',
    size: 32,
  },
)

const emit = defineEmits<{
  clearReply: []
  posted: [comment: GroupComment]
}>()

const { t } = useI18n()
const { user } = useSession()
const config = useGroupsConfig()
const site = useSiteConfig()
const create = useCreateGroupComment(
  () => props.groupId,
  () => props.postId,
)

const uid = `group-composer-${Math.random().toString(36).slice(2, 8)}`
const form = ref<HTMLFormElement | null>(null)
const field = ref<HTMLTextAreaElement | null>(null)
const emojiOpen = ref(false)
const picker = ref<HTMLInputElement | null>(null)
const text = ref('')
const spoiler = ref<string | null>(null)
const file = ref<File | null>(null)
const gif = ref<KlipyItem | null>(null)
const gifOpen = ref(false)
const preview = ref<string | null>(null)
const alt = ref('')
const editingAlt = ref(false)
const focused = ref(false)
const failure = ref('')
const previewing = ref(false)

const suggest = useAutocomplete(text, field, {
  accounts: (term) => fetchGroupMentions(props.groupId, term, props.postId),
})

const limits = computed(() => config.data.value?.limits)
const maxLength = computed(() => limits.value?.comment ?? 1500)
const maxWarning = computed(() => limits.value?.comment_warning ?? 140)
const maxPhotoKb = computed(() => limits.value?.photo ?? 15000)
const maxAlt = computed(() => limits.value?.alt ?? 2000)
const length = computed(() => [...text.value].length)
const remaining = computed(() => maxLength.value - length.value)
const gifs = computed(() => !!site.config.value?.features?.gifs)
const shown = computed(() => gif.value?.preview.url ?? preview.value)
const active = computed(
  () =>
    focused.value ||
    emojiOpen.value ||
    gifOpen.value ||
    !!text.value ||
    !!file.value ||
    !!gif.value ||
    spoiler.value !== null ||
    !!props.replyTo,
)
const altRequired = useAltRequired()
const needsAlt = computed(() => altRequired.value && !!file.value && !gif.value && !alt.value.trim())
const canSend = computed(
  () =>
    (text.value.trim().length > 0 || !!file.value || !!gif.value) &&
    remaining.value >= 0 &&
    !needsAlt.value &&
    [...(spoiler.value ?? '')].length <= maxWarning.value &&
    !create.isPending.value,
)
const placeholder = computed(() =>
  props.replyTo
    ? t('webui.groups.group_comment_composer.reply_placeholder', { name: props.replyTo.account.username })
    : t('webui.groups.group_comment_composer.write_placeholder'),
)

watch(
  () => props.replyTo?.id,
  async (id) => {
    if (!id || !props.replyTo) {
      return
    }
    const mention = `@${props.replyTo.account.acct} `
    if (!text.value.startsWith(mention) && props.replyTo.account.id !== user.value?.id) {
      text.value = mention + text.value.replace(/^@\S+\s/, '')
    }
    await nextTick()
    const el = field.value
    if (el) {
      el.focus()
      el.setSelectionRange(text.value.length, text.value.length)
    }
  },
  { immediate: true },
)

function onKeydown(event: KeyboardEvent) {
  if (suggest.onKeydown(event)) {
    return
  }
  if (event.key === 'Enter' && (event.metaKey || event.ctrlKey)) {
    event.preventDefault()
    submit()
  }
  if (event.key === 'Escape' && props.replyTo) {
    event.preventDefault()
    cancelReply()
  }
}

function onFocusIn(event: FocusEvent) {
  if (event.target instanceof HTMLElement && event.target.hasAttribute('data-photo-shortcut')) {
    return
  }
  focused.value = true
}

function onFocusOut(event: FocusEvent) {
  const next = event.relatedTarget
  if (next instanceof Node && form.value?.contains(next)) {
    return
  }
  focused.value = false
  suggest.onBlur()
}

function clearPhoto() {
  if (preview.value) {
    URL.revokeObjectURL(preview.value)
  }
  file.value = null
  gif.value = null
  preview.value = null
  alt.value = ''
  editingAlt.value = false
}

function onGif(item: KlipyItem) {
  gifOpen.value = false
  failure.value = ''
  clearPhoto()
  gif.value = item
  alt.value = item.title
  field.value?.focus()
}

function onFile(event: Event) {
  const el = event.target as HTMLInputElement
  const picked = el.files?.[0] ?? null
  el.value = ''
  usePhoto(picked)
}

function onPaste(event: ClipboardEvent) {
  const files = takePastedImages(event)
  if (files.length > 0) {
    usePhoto(files[0])
  }
}

function usePhoto(picked: File | null) {
  failure.value = ''
  if (!picked) {
    return
  }
  if (!IMAGE_TYPES.includes(picked.type)) {
    failure.value = t('webui.groups.group_comment_composer.photo_type_failure', { types: groupPhotoTypesText() })
    return
  }
  if (picked.size > maxPhotoKb.value * 1024) {
    failure.value = t('webui.groups.group_comment_composer.photo_size_failure', {
      size: Math.round(maxPhotoKb.value / 1024),
    })
    return
  }
  clearPhoto()
  file.value = picked
  preview.value = URL.createObjectURL(picked)
  editingAlt.value = altRequired.value
  field.value?.focus()
}

useDropTarget(
  () => form.value,
  (files) => {
    const choice = onePhotoChoice(files, IMAGE_TYPES, t('webui.common.comments'), groupPhotoTypesText())
    return [
      {
        key: `group-comment-${props.postId}`,
        icon: 'chatbubble-outline',
        label: props.replyTo
          ? t('webui.groups.group_comment_composer.drop_reply', { name: props.replyTo.account.acct })
          : t('webui.groups.group_comment_composer.drop_comment'),
        detail: choice.blocked
          ? choice.detail
          : file.value || gif.value
            ? t('webui.groups.group_comment_composer.drop_replaces')
            : t('webui.groups.group_comment_composer.drop_detail'),
        blocked: choice.blocked || create.isPending.value,
        take: () => usePhoto(choice.file),
      },
    ]
  },
  () =>
    props.placement === 'above' ||
    !!text.value.trim() ||
    !!file.value ||
    !!form.value?.contains(document.activeElement),
)

function toggleWarning() {
  spoiler.value = spoiler.value === null ? '' : null
}

function cancelReply() {
  if (props.replyTo) {
    text.value = text.value.replace(`@${props.replyTo.account.acct} `, '')
  }
  emit('clearReply')
}

function reset() {
  text.value = ''
  spoiler.value = null
  previewing.value = false
  clearPhoto()
}

async function showIssue(start: number, end: number) {
  previewing.value = false
  await nextTick()
  field.value?.focus()
  field.value?.setSelectionRange(start, end)
}

function submit() {
  if (!canSend.value) {
    return
  }
  failure.value = ''
  create.mutate(
    {
      content: text.value.trim(),
      inReplyTo: props.replyTo?.id ?? null,
      sensitive: spoiler.value !== null,
      spoilerText: spoiler.value?.trim() || undefined,
      media: gif.value ? null : file.value,
      gif: gif.value,
      alt: alt.value.trim() || undefined,
    },
    {
      onSuccess: (comment) => {
        reset()
        emit('posted', comment)
        emit('clearReply')
      },
      onError: (error) => {
        failure.value = getErrorMessage(error, t('webui.groups.group_comment_composer.post_failed'))
      },
    },
  )
}

onBeforeUnmount(clearPhoto)

defineExpose({ focus: () => field.value?.focus() })

const tool = 'flex size-9 items-center justify-center rounded-full hover:bg-hover'
</script>

<template>
  <form
    ref="form"
    class="flex flex-col gap-1.5"
    :aria-label="
      replyTo
        ? t('webui.groups.group_comment_composer.reply_label', { name: replyTo.account.acct })
        : t('webui.groups.group_comment_composer.write_label')
    "
    @submit.prevent="submit"
    @focusin="onFocusIn"
    @focusout="onFocusOut"
    @paste="onPaste"
  >
    <p
      v-if="replyTo"
      class="flex items-center gap-1.5 text-caption text-mute"
      :style="{ paddingLeft: `${size + 8}px` }"
    >
      {{ t('webui.groups.group_comment_composer.replying_to') }}
      <strong class="font-semibold text-ink">{{ replyTo.account.acct }}</strong>
      <span aria-hidden="true">·</span>
      <button type="button" class="font-semibold hover:text-ink" @click="cancelReply">
        {{ t('webui.common.cancel') }}
      </button>
    </p>

    <div class="flex items-start gap-2">
      <Avatar v-if="user" :src="user.avatar" :name="user.username" :size="size" class="mt-0.5" />
      <div class="relative min-w-0 flex-1 rounded-[20px] bg-tile" :class="active ? 'ring-1 ring-edge' : ''">
        <label v-if="spoiler !== null" class="flex h-10 items-center gap-2 border-b border-line px-3.5">
          <span class="shrink-0 text-mute">
            <AppIcon name="warning-outline" :size="15" />
          </span>
          <input
            v-model="spoiler"
            type="text"
            :maxlength="maxWarning"
            :placeholder="t('webui.groups.group_comment_composer.warning_placeholder')"
            :aria-label="t('webui.groups.group_comment_composer.warning_label')"
            class="min-w-0 flex-1 bg-transparent text-[14px] font-semibold outline-none placeholder:font-normal placeholder:text-mute"
          />
        </label>

        <div class="flex items-end">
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
            :aria-label="placeholder"
            :placeholder="placeholder"
            class="block [field-sizing:content] max-h-60 min-h-10 w-full flex-1 resize-none overflow-y-auto bg-transparent px-3.5 py-2 text-[15px] leading-[1.45] outline-none placeholder:text-mute"
            @input="suggest.detect"
            @click="suggest.detect"
            @keyup="suggest.onKeyup"
            @keydown="onKeydown"
          />
          <button
            v-if="!active"
            type="button"
            data-photo-shortcut
            :aria-label="t('webui.groups.group_comment_composer.add_photo')"
            class="mr-1 mb-0.5 shrink-0 text-mute hover:text-ink"
            :class="tool"
            @click="picker?.click()"
          >
            <AppIcon name="image-outline" :size="19" />
          </button>
          <button
            v-if="!active && gifs"
            type="button"
            data-photo-shortcut
            data-gif-button
            :aria-label="t('webui.groups.group_comment_composer.add_gif')"
            aria-haspopup="dialog"
            class="mr-1 mb-0.5 -ml-1 shrink-0 text-mute hover:text-ink"
            :class="tool"
            @click="gifOpen = true"
          >
            <AppIcon name="gif-outline" :size="21" />
          </button>
        </div>
        <span :id="`${uid}-keys`" class="sr-only">{{ t('webui.groups.group_comment_composer.keys_hint') }}</span>

        <div v-if="shown" class="flex flex-col gap-2 px-3.5 pb-2">
          <div class="relative size-[88px] overflow-hidden rounded-[12px] bg-screen">
            <img
              :src="shown"
              :alt="alt"
              referrerpolicy="no-referrer"
              class="size-full"
              :class="gif?.type === 'stickers' ? 'object-contain p-1' : 'object-cover'"
            />
            <KlipyMark v-if="gif" small />
            <button
              type="button"
              :aria-label="gif ? t('webui.groups.group_comment_composer.remove_gif') : t('webui.common.remove_photo')"
              class="absolute top-1 right-1 flex size-[22px] items-center justify-center rounded-full bg-black/60 text-white"
              @click="clearPhoto"
            >
              <AppIcon name="close" :size="13" />
            </button>
            <button
              type="button"
              :aria-expanded="editingAlt"
              :aria-label="needsAlt ? t('webui.groups.group_comment_composer.alt_required_label') : undefined"
              class="absolute bottom-1 flex h-[18px] items-center rounded-[5px] px-1.5 text-[10px] font-bold tracking-[0.04em] text-white"
              :class="[gif ? 'right-1' : 'left-1', needsAlt ? 'bg-black/80 ring-2 ring-white' : 'bg-black/60']"
              data-group-comment-alt
              @click="editingAlt = !editingAlt"
            >
              {{
                alt
                  ? t('webui.groups.group_comment_composer.alt_badge')
                  : t('webui.groups.group_comment_composer.alt_add_badge')
              }}
            </button>
          </div>
          <input
            v-if="editingAlt"
            v-model="alt"
            type="text"
            :maxlength="maxAlt"
            :placeholder="
              gif
                ? t('webui.groups.group_comment_composer.alt_placeholder_gif')
                : t('webui.groups.group_comment_composer.alt_placeholder_photo')
            "
            :aria-label="t('webui.groups.group_comment_composer.alt_label')"
            :aria-required="needsAlt || undefined"
            class="h-9 rounded-[10px] border border-edge bg-surface px-3 text-[14px] outline-none focus:border-ink"
            @keydown.enter.prevent="editingAlt = false"
          />
          <p v-if="needsAlt" class="text-caption text-mute" data-group-comment-alt-hint>
            {{ t('webui.groups.group_comment_composer.alt_hint') }}
          </p>
        </div>

        <div v-if="active" class="flex items-center gap-0.5 px-1.5 pb-1.5">
          <button
            type="button"
            :aria-label="t('webui.groups.group_comment_composer.add_photo')"
            :class="[tool, file ? 'bg-hover text-ink' : 'text-mute hover:text-ink']"
            @click="picker?.click()"
          >
            <AppIcon name="image-outline" :size="19" />
          </button>
          <button
            v-if="gifs"
            type="button"
            :aria-label="t('webui.groups.group_comment_composer.add_gif')"
            aria-haspopup="dialog"
            data-gif-button
            :class="[tool, gif ? 'bg-hover text-ink' : 'text-mute hover:text-ink']"
            @click="gifOpen = true"
          >
            <AppIcon name="gif-outline" :size="21" />
          </button>
          <button
            type="button"
            :aria-label="t('webui.groups.group_comment_composer.warning_label')"
            :aria-pressed="spoiler !== null"
            :class="[tool, spoiler !== null ? 'bg-hover text-ink' : 'text-mute hover:text-ink']"
            @click="toggleWarning"
          >
            <AppIcon name="warning-outline" :size="19" />
          </button>
          <EmojiButton
            :field="field"
            quick
            :size="19"
            idle-class="text-mute hover:bg-hover hover:text-ink"
            @open="emojiOpen = true"
            @close="emojiOpen = false"
          />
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
            :aria-label="t('webui.groups.group_comment_composer.characters_left', { count: remaining })"
          >
            {{ remaining }}
          </span>
          <button
            type="submit"
            :disabled="!canSend"
            class="h-8 rounded-full px-4 text-small font-semibold"
            :class="canSend ? 'bg-accent text-on-accent' : 'bg-screen text-mute'"
          >
            {{
              create.isPending.value
                ? t('webui.groups.group_comment_composer.posting')
                : t('webui.groups.group_comment_composer.post')
            }}
          </button>
        </div>

        <AutocompleteList :autocomplete="suggest" :placement="placement" />
      </div>
    </div>

    <p v-if="failure" role="alert" class="text-caption text-like" :style="{ paddingLeft: `${size + 8}px` }">
      {{ failure }}
    </p>

    <input
      ref="picker"
      type="file"
      class="hidden"
      :accept="IMAGE_TYPES.join(',')"
      tabindex="-1"
      aria-hidden="true"
      @change="onFile"
    />
    <KlipyPicker v-if="gifOpen" @pick="onGif" @close="gifOpen = false" />
    <GroupDraftPreviewSheet
      v-if="previewing"
      v-model:text="text"
      kind="comment"
      :group-id="groupId"
      :spoiler="spoiler"
      :photos="shown ? [{ url: shown, alt }] : []"
      :can-submit="canSend"
      :busy="create.isPending.value"
      :failure="failure"
      @close="previewing = false"
      @submit="submit"
      @show="showIssue"
    />
  </form>
</template>
