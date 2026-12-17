<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue'
import type { Visibility } from '@/api/compose'
import type { KlipyItem } from '@/api/klipy'
import AppIcon from '@/components/AppIcon.vue'
import AutocompleteList from '@/components/AutocompleteList.vue'
import Avatar from '@/components/Avatar.vue'
import DropdownMenu from '@/components/DropdownMenu.vue'
import EmojiButton from '@/components/emoji/EmojiButton.vue'
import KlipyMark from '@/components/KlipyMark.vue'
import KlipyPicker from '@/components/KlipyPicker.vue'
import { useAutocomplete } from '@/composables/useAutocomplete'
import { onePhotoChoice, useDropTarget } from '@/composables/useFileDrop'
import type { ReplyForm } from '@/composables/useReplyForm'
import { useSession } from '@/composables/useSession'
import { useSiteConfig } from '@/composables/useSiteConfig'
import type { IconName } from '@/utils/ionicons'
import { pastedImages } from '@/utils/paste'

const MAX_HEIGHT = 140

const props = withDefaults(
  defineProps<{
    form: ReplyForm
    placeholder?: string
  }>(),
  {
    placeholder: 'Add a comment',
  },
)

const { user } = useSession()
const { config, limits } = useSiteConfig()
const {
  text,
  target,
  input,
  error,
  pending,
  spoiler,
  visibility,
  options,
  attachment,
  uploading,
  remaining,
  altRequired,
  needsAlt,
  canSubmit,
  submit,
  toggleWarning,
  attach,
  attachGif,
  removeAttachment,
  setAlt,
} = props.form

const VISIBILITY: Record<Visibility, { label: string; short: string; hint: string; icon: IconName }> = {
  public: { label: 'Public', short: 'Public', hint: 'Anyone, in public feeds too', icon: 'earth-outline' },
  unlisted: {
    label: 'Unlisted',
    short: 'Unlisted',
    hint: 'Anyone, but kept out of public feeds',
    icon: 'link-outline',
  },
  private: {
    label: 'Followers only',
    short: 'Followers',
    hint: 'Only people who follow you',
    icon: 'lock-closed-outline',
  },
}

const uid = `composer-${Math.random().toString(36).slice(2, 8)}`
const formEl = ref<HTMLFormElement | null>(null)
const picker = ref<HTMLInputElement | null>(null)
const focused = ref(false)
const menuOpen = ref(false)
const emojiOpen = ref(false)
const editingAlt = ref(false)
const gifOpen = ref(false)
const suggest = useAutocomplete(text, input)

const gifs = computed(() => !!config.value?.features?.gifs)
const altPlaceholder = computed(
  () => `Describe this ${attachment.value?.gif ? 'GIF' : 'photo'} for people who can't see it`,
)
const active = computed(
  () =>
    focused.value ||
    menuOpen.value ||
    emojiOpen.value ||
    gifOpen.value ||
    !!text.value ||
    !!attachment.value ||
    spoiler.value !== null,
)
const imageTypes = computed(() => limits.value.mimeTypes.filter((type) => type.startsWith('image/')))
const altText = computed({
  get: () => attachment.value?.alt ?? '',
  set: (value: string) => setAlt(value),
})

function resize() {
  const el = input.value
  if (!el) {
    return
  }
  el.style.height = 'auto'
  el.style.height = `${Math.min(el.scrollHeight, MAX_HEIGHT)}px`
}

watch(text, () => nextTick(resize))

function onKeydown(event: KeyboardEvent) {
  if (suggest.onKeydown(event)) {
    return
  }
  if (event.key === 'Enter' && (event.metaKey || event.ctrlKey)) {
    event.preventDefault()
    submit()
  }
}

function onFocusOut(event: FocusEvent) {
  const next = event.relatedTarget
  if (next instanceof Node && formEl.value?.contains(next)) {
    return
  }
  focused.value = false
  suggest.onBlur()
}

function pick() {
  picker.value?.click()
}

function onFile(event: Event) {
  const el = event.target as HTMLInputElement
  const file = el.files?.[0]
  el.value = ''
  if (file) {
    editingAlt.value = altRequired.value
    attach(file)
  }
}

function onPaste(event: ClipboardEvent) {
  const file = event.defaultPrevented ? null : pastedImages(event).find((item) => imageTypes.value.includes(item.type))
  if (file) {
    event.preventDefault()
    editingAlt.value = altRequired.value
    attach(file)
  }
}

useDropTarget(
  () => formEl.value,
  (files) => {
    const choice = onePhotoChoice(files, imageTypes.value, 'Comments')
    return [
      {
        key: 'comment',
        icon: 'chatbubble-outline',
        label: target.value ? `Add to your reply to ${target.value.account.acct}` : 'Add to your comment',
        detail: choice.blocked
          ? choice.detail
          : attachment.value
            ? 'Replaces the photo in your comment'
            : 'On this post',
        blocked: choice.blocked || pending.value,
        take: () => {
          if (choice.file) {
            editingAlt.value = altRequired.value
            attach(choice.file)
            input.value?.focus()
          }
        },
      },
    ]
  },
)

function onRemove() {
  removeAttachment()
  editingAlt.value = false
}

function onGif(item: KlipyItem) {
  gifOpen.value = false
  editingAlt.value = false
  attachGif(item)
  input.value?.focus()
}

function setVisibility(option: Visibility, close: () => void) {
  visibility.value = option
  close()
}

function setInput(el: unknown) {
  input.value = el instanceof HTMLTextAreaElement ? el : null
}
</script>

<template>
  <form
    ref="formEl"
    class="relative flex flex-col py-2.5"
    @submit.prevent="submit"
    @focusin="focused = true"
    @focusout="onFocusOut"
    @paste="onPaste"
  >
    <p v-if="target" class="flex items-center justify-between pb-1.5 text-caption text-mute">
      Replying to {{ target.account.acct }}
      <button
        type="button"
        aria-label="Cancel reply"
        class="flex size-6 items-center justify-center"
        @click="target = null"
      >
        <AppIcon name="close" :size="14" />
      </button>
    </p>
    <p v-if="error" role="alert" class="pb-1.5 text-caption text-like">{{ error }}</p>

    <label v-if="spoiler !== null" class="mb-2 ml-9 flex h-9 items-center gap-2 rounded-[10px] bg-tile px-2.5">
      <span class="shrink-0 text-mute">
        <AppIcon name="warning-outline" :size="15" />
      </span>
      <input
        v-model="spoiler"
        type="text"
        maxlength="140"
        placeholder="What is this about?"
        aria-label="Content warning"
        class="min-w-0 flex-1 bg-transparent text-[14px] font-semibold outline-none placeholder:font-normal placeholder:text-mute"
      />
    </label>

    <div class="flex items-start gap-2">
      <Avatar v-if="user" :src="user.avatar" :name="user.username" :size="28" />
      <div class="relative min-w-0 flex-1">
        <textarea
          :ref="setInput"
          v-model="text"
          rows="1"
          role="combobox"
          aria-multiline="true"
          aria-autocomplete="list"
          :aria-expanded="suggest.open.value"
          :aria-controls="`${suggest.uid}-list`"
          :aria-activedescendant="suggest.activeId.value"
          :aria-describedby="`${uid}-keys`"
          :placeholder="placeholder"
          :aria-label="placeholder"
          class="block max-h-[140px] w-full resize-none overflow-y-auto bg-transparent py-[3px] text-[15px] leading-[22px] outline-none placeholder:text-mute"
          @input="suggest.detect"
          @click="suggest.detect"
          @keyup="suggest.onKeyup"
          @keydown="onKeydown"
        />
        <span :id="`${uid}-keys`" class="sr-only">Enter adds a new line. Control or Command and Enter posts.</span>

        <AutocompleteList :autocomplete="suggest" />
      </div>
      <button v-if="!active" type="submit" disabled class="min-h-[28px] px-2 text-small font-semibold text-mute">
        Post
      </button>
    </div>

    <div v-if="attachment" class="mt-2 ml-9 flex flex-col gap-2">
      <div class="relative size-[76px] overflow-hidden rounded-[10px] bg-tile">
        <img
          :src="attachment.preview"
          :alt="attachment.alt"
          referrerpolicy="no-referrer"
          class="size-full"
          :class="attachment.gif?.type === 'stickers' ? 'object-contain p-1' : 'object-cover'"
        />
        <KlipyMark v-if="attachment.gif" small />
        <span
          v-if="uploading"
          role="status"
          :aria-label="`Uploading, ${Math.round(attachment.progress * 100)}%`"
          class="absolute inset-0 flex items-center justify-center bg-black/45 text-caption font-semibold text-white"
        >
          {{ Math.round(attachment.progress * 100) }}%
        </span>
        <span
          v-else-if="attachment.failed"
          class="absolute inset-0 flex items-center justify-center bg-black/55 text-caption font-semibold text-white"
        >
          Failed
        </span>
        <button
          type="button"
          :aria-label="attachment.gif ? 'Remove GIF' : 'Remove photo'"
          class="absolute top-1 right-1 flex size-[22px] items-center justify-center rounded-full bg-black/60 text-white"
          @click="onRemove"
        >
          <AppIcon name="close" :size="13" />
        </button>
        <button
          v-if="!attachment.failed"
          type="button"
          :aria-expanded="editingAlt"
          :aria-label="needsAlt ? 'Add alt text, required' : undefined"
          class="absolute bottom-1 flex h-[18px] items-center rounded-[5px] px-1.5 text-[10px] font-bold tracking-[0.04em] text-white"
          :class="[attachment.gif ? 'right-1' : 'left-1', needsAlt ? 'bg-black/80 ring-2 ring-white' : 'bg-black/60']"
          data-reply-alt
          @click="editingAlt = !editingAlt"
        >
          {{ attachment.alt ? 'ALT' : '+ ALT' }}
        </button>
      </div>
      <input
        v-if="editingAlt"
        v-model="altText"
        type="text"
        :maxlength="limits.altTextLength"
        :placeholder="altPlaceholder"
        aria-label="Alt text"
        :aria-required="needsAlt || undefined"
        class="h-9 rounded-[10px] border border-edge bg-transparent px-3 text-[14px] outline-none focus:border-ink"
        @keydown.enter.prevent="editingAlt = false"
      />
      <p v-if="needsAlt" class="text-caption text-mute" data-reply-alt-hint>Add alt text to post this photo.</p>
    </div>

    <div v-if="active" class="mt-2 ml-[30px] flex items-center gap-0.5">
      <input
        ref="picker"
        type="file"
        class="hidden"
        :accept="imageTypes.join(',')"
        tabindex="-1"
        aria-hidden="true"
        @change="onFile"
      />
      <button
        type="button"
        aria-label="Add a photo"
        class="flex size-9 items-center justify-center rounded-full hover:bg-hover"
        :class="attachment && !attachment.gif ? 'bg-hover text-ink' : 'text-mute hover:text-ink'"
        @click="pick"
      >
        <AppIcon name="image-outline" :size="20" />
      </button>
      <button
        v-if="gifs"
        type="button"
        aria-label="Add a GIF"
        aria-haspopup="dialog"
        data-gif-button
        class="flex size-9 items-center justify-center rounded-full hover:bg-hover"
        :class="attachment?.gif ? 'bg-hover text-ink' : 'text-mute hover:text-ink'"
        @click="gifOpen = true"
      >
        <AppIcon name="gif-outline" :size="22" />
      </button>
      <button
        type="button"
        aria-label="Content warning"
        :aria-pressed="spoiler !== null"
        class="flex size-9 items-center justify-center rounded-full hover:bg-hover"
        :class="spoiler !== null ? 'bg-hover text-ink' : 'text-mute hover:text-ink'"
        @click="toggleWarning"
      >
        <AppIcon name="warning-outline" :size="20" />
      </button>
      <EmojiButton :field="input" quick @open="emojiOpen = true" @close="emojiOpen = false" />

      <span class="ml-1 flex">
        <DropdownMenu
          label="Who can see it"
          align="start"
          :width="280"
          @open="menuOpen = true"
          @close="menuOpen = false"
        >
          <template #trigger="{ toggle, expanded }">
            <button
              type="button"
              aria-haspopup="menu"
              :aria-expanded="expanded"
              :aria-label="`Who can see it: ${VISIBILITY[visibility].label}`"
              class="flex h-[30px] items-center gap-1.5 rounded-full pr-2.5 pl-2 text-small font-semibold"
              :class="expanded ? 'bg-hover' : 'bg-tile hover:bg-hover'"
              @click="toggle"
            >
              <AppIcon :name="VISIBILITY[visibility].icon" :size="15" />
              {{ VISIBILITY[visibility].short }}
              <AppIcon name="chevron-down" :size="13" />
            </button>
          </template>
          <template #default="{ close }">
            <button
              v-for="option in options"
              :key="option"
              type="button"
              role="menuitemradio"
              :aria-checked="visibility === option"
              class="flex min-h-[52px] w-full items-center gap-3 rounded-[10px] px-3 py-1 text-left hover:bg-tile focus-visible:bg-tile focus-visible:outline-none"
              :class="visibility === option ? 'bg-tile' : ''"
              @click="setVisibility(option, close)"
            >
              <AppIcon :name="VISIBILITY[option].icon" :size="20" />
              <span class="flex min-w-0 flex-1 flex-col">
                <span class="text-[15px]">{{ VISIBILITY[option].label }}</span>
                <span class="text-caption text-mute">{{ VISIBILITY[option].hint }}</span>
              </span>
              <AppIcon v-if="visibility === option" name="checkmark" :size="16" />
            </button>
          </template>
        </DropdownMenu>
      </span>

      <span class="flex-1" />
      <span class="mr-2.5 text-caption" :class="remaining < 0 ? 'font-semibold text-like' : 'text-mute'">
        {{ remaining }}
      </span>
      <button
        type="submit"
        :disabled="!canSubmit"
        class="h-8 rounded-full px-4 text-small font-semibold"
        :class="canSubmit ? 'bg-accent text-on-accent' : 'bg-tile text-mute'"
      >
        {{ pending ? 'Posting' : 'Post' }}
      </button>
    </div>
    <KlipyPicker v-if="gifOpen" @pick="onGif" @close="gifOpen = false" />
  </form>
</template>
