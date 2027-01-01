<script setup lang="ts">
import { computed, nextTick, onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import type { KlipyItem } from '@/api/klipy'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import GroupDraftEditors from '@/components/groups/GroupDraftEditors.vue'
import GroupFormatBar from '@/components/groups/GroupFormatBar.vue'
import GroupDraftPreviewSheet from '@/components/groups/GroupDraftPreviewSheet.vue'
import GroupPollEditor from '@/components/groups/GroupPollEditor.vue'
import GroupPostPeek from '@/components/groups/GroupPostPeek.vue'
import GroupSimilarPosts from '@/components/groups/GroupSimilarPosts.vue'
import KlipyMark from '@/components/KlipyMark.vue'
import KlipyPicker from '@/components/KlipyPicker.vue'
import SwitchRow from '@/components/SwitchRow.vue'
import { altHint, missingAlt, useAltRequired } from '@/composables/useAltRequired'
import { useCameraView } from '@/composables/useCameraView'
import { useDropTarget } from '@/composables/useFileDrop'
import { canEditDraft, draftClock, useGroupMediaDrafts } from '@/composables/useGroupMediaDrafts'
import { useCreateGroupPost } from '@/composables/useGroups'
import { useReorder } from '@/composables/useReorder'
import { useSession } from '@/composables/useSession'
import { useSiteConfig } from '@/composables/useSiteConfig'
import { getErrorMessage } from '@/lib/http'
import type { Group, GroupPollDraft, GroupPost } from '@/types/groups'
import { primaryButton, secondaryButton } from '@/utils/form'
import { emptyPoll, pollProblem } from '@/utils/groupPolls'
import { similarSource } from '@/utils/groupSearch'
import { GROUP_PHOTO_TYPES_TEXT, groupTakesTitles } from '@/utils/groups'
import { takePastedImages } from '@/utils/paste'

const TITLE_MAX = 200
const GIF_ALT = 'gif'

const props = defineProps<{
  group: Group
}>()

const { user } = useSession()
const route = useRoute()
const router = useRouter()
const { config, limits } = useSiteConfig()
const create = useCreateGroupPost(() => props.group.id)
const media = useGroupMediaDrafts()
const { drafts } = media
const { settings: mediaSettings } = useCameraView()

const open = ref(false)
const text = ref('')
const title = ref('')
const titleOpen = ref(false)
const poll = ref<GroupPollDraft | null>(null)
const gif = ref<KlipyItem | null>(null)
const gifAlt = ref('')
const gifOpen = ref(false)
const editingAlt = ref<string | null>(null)
const editingMedia = ref<string | null>(null)
const camera = ref(true)
const progress = ref(0)
const peeking = ref<GroupPost | null>(null)
const previewing = ref(false)
const failure = ref('')
const root = ref<HTMLElement | null>(null)
const textarea = ref<HTMLTextAreaElement | null>(null)
const titleInput = ref<HTMLInputElement | null>(null)
const fileInput = ref<HTMLInputElement | null>(null)

const length = computed(() => [...text.value].length)
const tooLong = computed(() => length.value > limits.value.captionLength)
const titles = computed(() => groupTakesTitles(props.group))
const titleText = computed(() => (poll.value || (titles.value && titleOpen.value) ? title.value.trim() : ''))
const pollIssue = computed(() => (poll.value ? pollProblem(title.value, poll.value) : ''))
const gifs = computed(() => !!config.value?.features?.gifs)
const full = computed(() => drafts.value.length >= media.limit.value)
const addLabel = computed(() => (media.takesVideo.value ? 'Add photos or videos' : 'Add photos'))
const photoCount = computed(() => drafts.value.filter((draft) => draft.kind === 'image').length)
const problem = computed(() => failure.value || media.failure.value)
const broken = computed(() => media.failed.value)
const showCamera = computed(
  () =>
    (mediaSettings.value?.camera_mode ?? 'off') !== 'off' &&
    !!mediaSettings.value?.camera_details &&
    media.hasCamera.value,
)
const altRequired = useAltRequired()
const altMissing = computed(() =>
  missingAlt(
    altRequired.value,
    drafts.value.map((draft) => ({ alt: draft.alt, photo: draft.kind === 'image' })),
  ),
)
const canPost = computed(
  () =>
    !create.isPending.value &&
    !media.busy.value &&
    !broken.value &&
    !tooLong.value &&
    altMissing.value === 0 &&
    !pollIssue.value &&
    (text.value.trim().length > 0 || drafts.value.length > 0 || !!gif.value || titleText.value.length > 0),
)
const editing = computed(() => drafts.value.find((draft) => draft.key === editingAlt.value) ?? null)
const previewPhotos = computed(() =>
  gif.value
    ? [{ url: gif.value.preview.url, alt: gifAlt.value }]
    : drafts.value.map((draft) => ({ url: draft.previewUrl, alt: draft.alt, video: draft.kind === 'video' })),
)
const postLabel = computed(() => {
  if (!create.isPending.value) {
    return 'Post'
  }
  return drafts.value.length > 0 && progress.value > 0 && progress.value < 1
    ? `Posting ${Math.round(progress.value * 100)}%`
    : 'Posting'
})
const canPreview = computed(() => !!text.value.trim() || !!titleText.value || drafts.value.length > 0 || !!gif.value)
const similarText = computed(() => (open.value ? similarSource(titleText.value, text.value) : ''))
const draftKey = computed(() => `pf:group-draft:${props.group.id}`)

function stashDraft() {
  try {
    sessionStorage.setItem(
      draftKey.value,
      JSON.stringify({ text: text.value, title: title.value, titleOpen: titleOpen.value }),
    )
  } catch {
    return
  }
}

function takeDraft(): { text: string; title: string; titleOpen: boolean } | null {
  try {
    const raw = sessionStorage.getItem(draftKey.value)
    sessionStorage.removeItem(draftKey.value)
    const parsed: unknown = raw ? JSON.parse(raw) : null
    if (!parsed || typeof parsed !== 'object') {
      return null
    }
    const value = parsed as Record<string, unknown>
    return {
      text: typeof value.text === 'string' ? value.text : '',
      title: typeof value.title === 'string' ? value.title.slice(0, TITLE_MAX) : '',
      titleOpen: value.titleOpen === true,
    }
  } catch {
    return null
  }
}

onMounted(() => {
  const ask = typeof route.query.ask === 'string' ? route.query.ask.trim().slice(0, TITLE_MAX) : ''
  if (ask) {
    const rest = { ...route.query }
    delete rest.ask
    void router.replace({ query: rest })
    if (titles.value) {
      title.value = ask
      titleOpen.value = true
    } else {
      text.value = ask
    }
    void expand()
    return
  }
  const saved = takeDraft()
  if (saved && (saved.text.trim() || saved.title.trim())) {
    text.value = saved.text
    title.value = saved.title
    titleOpen.value = titles.value && saved.titleOpen && saved.title.trim() !== ''
    void expand(false)
  }
})

async function expand(focus = true) {
  open.value = true
  if (focus) {
    await nextTick()
    textarea.value?.focus()
  }
}

async function addTitle() {
  if (titleOpen.value) {
    removeTitle()
    return
  }
  titleOpen.value = true
  await expand(false)
  await nextTick()
  titleInput.value?.focus()
}

function removeTitle() {
  title.value = ''
  titleOpen.value = false
  textarea.value?.focus()
}

async function togglePoll() {
  if (poll.value) {
    removePoll()
    return
  }
  poll.value = emptyPoll()
  failure.value = ''
  await expand(false)
  await nextTick()
  titleInput.value?.focus()
}

function removePoll() {
  poll.value = null
  if (!titles.value || !titleOpen.value) {
    title.value = ''
  }
  textarea.value?.focus()
}

function pickPhotos() {
  fileInput.value?.click()
}

function onGif(item: KlipyItem) {
  gifOpen.value = false
  failure.value = ''
  gif.value = item
  gifAlt.value = item.title
  editingAlt.value = null
  expand()
}

function removeGif() {
  gif.value = null
  gifAlt.value = ''
  if (editingAlt.value === GIF_ALT) {
    editingAlt.value = null
  }
}

async function insertTopic() {
  await expand()
  const el = textarea.value
  if (!el) {
    return
  }
  const start = el.selectionStart ?? text.value.length
  const before = text.value.slice(0, start)
  const prefix = before.length === 0 || /\s$/.test(before) ? '#' : ' #'
  text.value = before + prefix + text.value.slice(start)
  await nextTick()
  const caret = start + prefix.length
  el.setSelectionRange(caret, caret)
  el.focus()
}

function onFiles(event: Event) {
  const input = event.target as HTMLInputElement
  const files = Array.from(input.files ?? [])
  input.value = ''
  addFiles(files)
}

function onPaste(event: ClipboardEvent) {
  const files = takePastedImages(event)
  if (files.length > 0) {
    addFiles(files)
  }
}

function addFiles(files: File[]) {
  failure.value = ''

  if (gif.value && files.length > 0) {
    failure.value = `Remove the GIF to add ${media.nouns.value}.`
    return
  }

  media.add(files)

  if (drafts.value.length) {
    expand(false)
  }
}

const reorder = useReorder(media.move, () => drafts.value.length)

function removeDraft(key: string) {
  media.remove(key)
  if (editingAlt.value === key) {
    editingAlt.value = null
  }
  if (editingMedia.value === key) {
    editingMedia.value = null
  }
}

function reset() {
  media.reset()
  gif.value = null
  gifAlt.value = ''
  text.value = ''
  title.value = ''
  titleOpen.value = false
  poll.value = null
  editingAlt.value = null
  editingMedia.value = null
  camera.value = true
  progress.value = 0
  failure.value = ''
  open.value = false
  previewing.value = false
}

async function showIssue(start: number, end: number) {
  previewing.value = false
  await nextTick()
  textarea.value?.focus()
  textarea.value?.setSelectionRange(start, end)
}

function submit() {
  if (!canPost.value) {
    return
  }
  failure.value = ''
  progress.value = 0
  create.mutate(
    {
      content: text.value.trim(),
      title: titleText.value,
      media: gif.value ? [] : drafts.value.map((draft) => draft.file),
      alt: gif.value ? [gifAlt.value.trim()] : drafts.value.map((draft) => draft.alt.trim()),
      gif: gif.value,
      poll: poll.value ? { ...poll.value, options: poll.value.options.map((option) => option.trim()) } : null,
      ...(showCamera.value ? { camera: camera.value } : {}),
      onProgress: (fraction) => {
        progress.value = fraction
      },
    },
    {
      onSuccess: reset,
      onError: (error) => {
        failure.value = getErrorMessage(error, 'Your post did not go through.')
      },
    },
  )
}

function leftover(files: File[], taken: File[]): string {
  const rest = files.filter((file) => !taken.includes(file))
  if (rest.length === 0) {
    return ''
  }
  const videos = rest.every((file) => file.type.startsWith('video/'))
  if (rest.length === 1) {
    return videos ? ' · the video stays behind' : ' · the other file stays behind'
  }
  return videos ? ' · the videos stay behind' : ' · the other files stay behind'
}

function dropNoun(files: File[], count: number): string {
  const videos = files.filter((file) => file.type.startsWith('video/')).length
  if (videos === 0) {
    return count === 1 ? 'photo' : 'photos'
  }
  if (videos === files.length) {
    return count === 1 ? 'video' : 'videos'
  }
  return count === 1 ? 'file' : 'files'
}

useDropTarget(
  () => root.value,
  (files) => {
    const usable = files.filter((file) => media.takes(file))
    const room = Math.max(0, media.limit.value - drafts.value.length)
    const adds = Math.min(room, usable.length)
    let detail =
      adds < usable.length
        ? `The first ${adds} of ${usable.length} ${dropNoun(usable, usable.length)}`
        : `${adds} ${dropNoun(usable, adds)}`
    detail += leftover(files, usable)
    if (usable.length === 0) {
      detail =
        !media.takesVideo.value && files.some((file) => file.type.startsWith('video/'))
          ? 'Groups take photos only'
          : `Groups take ${GROUP_PHOTO_TYPES_TEXT} photos${media.takesVideo.value ? ' and MP4 videos' : ''}`
    } else if (gif.value) {
      detail = 'Remove the GIF first'
    } else if (room === 0) {
      detail = `Your group post already has ${media.limit.value} ${media.nouns.value}`
    }
    return [
      {
        key: 'group-post',
        icon: 'people-outline',
        label: `Post in ${props.group.name}`,
        detail,
        blocked: usable.length === 0 || !!gif.value || room === 0 || create.isPending.value,
        take: () => {
          addFiles(usable.slice(0, room))
          void expand()
        },
      },
    ]
  },
)

const roundShape = 'flex size-touch shrink-0 items-center justify-center rounded-full disabled:opacity-40'
const roundButton = `${roundShape} bg-surface text-ink hover:bg-screen dark:bg-screen`
const roundPressed = `${roundShape} bg-primary text-on-primary`
</script>

<template>
  <div ref="root">
    <input
      ref="fileInput"
      type="file"
      :accept="media.accept.value.join(',')"
      multiple
      class="sr-only"
      tabindex="-1"
      aria-hidden="true"
      @change="onFiles"
    />

    <div v-if="!open" class="@container flex h-[60px] items-center gap-2.5 rounded-full bg-tile pr-2 pl-2.5">
      <Avatar :src="user?.avatar" :name="user?.username" :size="40" />
      <button type="button" class="flex h-full min-w-0 flex-1 items-center text-left text-mute" @click="expand()">
        <span class="truncate">Write something to the group</span>
      </button>
      <button type="button" :class="roundButton" :aria-label="addLabel" @click="pickPhotos">
        <AppIcon name="image-outline" :size="20" />
      </button>
      <button
        v-if="gifs"
        type="button"
        class="@max-md:hidden"
        :class="roundButton"
        aria-label="Add a GIF"
        aria-haspopup="dialog"
        data-gif-button
        @click="gifOpen = true"
      >
        <AppIcon name="gif-outline" :size="22" />
      </button>
      <button
        v-if="titles"
        type="button"
        class="@max-md:hidden"
        :class="roundButton"
        aria-label="Add a title"
        @click="addTitle"
      >
        <AppIcon name="text-outline" :size="20" />
      </button>
      <button
        type="button"
        class="@max-md:hidden"
        :class="roundButton"
        aria-label="Add a poll"
        data-group-poll-toggle
        @click="togglePoll"
      >
        <AppIcon name="stats-chart-outline" :size="19" />
      </button>
      <button type="button" class="@max-md:hidden" :class="roundButton" aria-label="Add a topic" @click="insertTopic">
        <AppIcon name="pricetag-outline" :size="20" />
      </button>
    </div>

    <form
      v-else
      class="@container flex flex-col gap-3 rounded-[28px] bg-tile p-3 pl-2.5"
      @submit.prevent="submit"
      @paste="onPaste"
    >
      <div class="flex items-start gap-2.5">
        <Avatar :src="user?.avatar" :name="user?.username" :size="40" class="@max-md:hidden" />
        <div class="flex min-w-0 flex-1 flex-col">
          <div
            v-if="poll || (titles && titleOpen)"
            class="flex items-center gap-1 border-b border-line"
            data-group-title-field
          >
            <label class="min-w-0 flex-1">
              <span class="sr-only">{{ poll ? 'Question' : 'Title' }}</span>
              <input
                ref="titleInput"
                v-model="title"
                type="text"
                :maxlength="TITLE_MAX"
                :placeholder="poll ? 'Ask a question' : 'Title'"
                class="h-11 w-full bg-transparent text-[17px] font-semibold outline-none placeholder:font-normal placeholder:text-mute"
                @keydown.enter.prevent="textarea?.focus()"
              />
            </label>
            <button
              v-if="!poll"
              type="button"
              class="flex size-9 shrink-0 items-center justify-center rounded-full text-mute hover:bg-screen hover:text-ink"
              aria-label="Remove title"
              @click="removeTitle"
            >
              <AppIcon name="close" :size="18" />
            </button>
          </div>
          <GroupFormatBar v-model="text" :textarea="textarea" class="pt-1" />
          <label class="min-w-0">
            <span class="sr-only">Write something to {{ group.name }}</span>
            <textarea
              ref="textarea"
              v-model="text"
              :rows="poll ? 1 : 3"
              :placeholder="poll ? 'Add details (optional)' : 'Write something to the group'"
              class="block [field-sizing:content] max-h-[50vh] min-h-[84px] w-full resize-none bg-transparent pt-2 text-[15px] leading-[1.45] outline-none placeholder:text-mute"
              @keydown.meta.enter="submit"
              @keydown.ctrl.enter="submit"
            />
          </label>
        </div>
      </div>

      <GroupPollEditor v-if="poll" v-model="poll" @remove="removePoll" />

      <ul
        v-if="drafts.length"
        class="grid grid-cols-4 gap-2 @md:pl-[50px]"
        :aria-label="media.takesVideo.value ? 'Photos and videos' : 'Photos'"
      >
        <li
          v-for="(draft, index) in drafts"
          :key="draft.key"
          v-bind="reorder.bind(index)"
          :tabindex="drafts.length > 1 ? 0 : undefined"
          :aria-label="
            drafts.length > 1
              ? `${draft.kind === 'video' ? 'Video' : 'Photo'} ${index + 1} of ${drafts.length}`
              : undefined
          "
          class="@container relative aspect-square overflow-hidden rounded-xl"
          :class="[
            draft.kind === 'video' ? 'bg-black' : 'bg-screen',
            reorder.over.value === index && reorder.from.value !== index
              ? 'shadow-[0_0_0_2px_var(--color-accent)]'
              : '',
            reorder.from.value === index ? 'opacity-40' : '',
          ]"
          :data-group-draft="draft.kind"
        >
          <video
            v-if="draft.kind === 'video'"
            :src="draft.previewUrl"
            muted
            playsinline
            preload="metadata"
            draggable="false"
            class="size-full object-cover"
          />
          <img v-else :src="draft.previewUrl" :alt="draft.alt" draggable="false" class="size-full object-cover" />
          <span
            v-if="draft.state === 'checking' || draft.state === 'optimizing'"
            class="absolute inset-0 flex flex-col items-center justify-center gap-1 bg-black/45 text-white"
            role="status"
            :aria-label="`${draft.state === 'checking' ? 'Checking' : 'Optimizing'} ${draft.kind === 'video' ? 'video' : 'photo'} ${draft.original.name}`"
          >
            <span class="size-5 rounded-full border-2 border-white/30 border-t-white motion-safe:animate-spin" />
            <span v-if="draft.state === 'optimizing' && draft.progress > 0" class="text-micro font-bold tabular-nums">
              {{ Math.round(draft.progress * 100) }}%
            </span>
          </span>
          <span
            v-else-if="draft.state === 'error'"
            aria-hidden="true"
            class="absolute inset-0 flex items-center justify-center bg-black/60 text-white"
          >
            <AppIcon name="alert-circle-outline" :size="22" />
          </span>
          <button
            v-if="canEditDraft(draft)"
            type="button"
            class="absolute top-1.5 left-1.5 flex size-7 items-center justify-center rounded-full bg-black/60 text-white"
            :aria-label="`Edit ${draft.kind === 'video' ? 'video' : 'photo'} ${draft.original.name}`"
            data-group-draft-edit
            @click="editingMedia = draft.key"
          >
            <AppIcon :name="draft.kind === 'video' ? 'cut-outline' : 'options-outline'" :size="15" />
          </button>
          <button
            type="button"
            class="absolute top-1.5 right-1.5 flex size-7 items-center justify-center rounded-full bg-black/60 text-white"
            :aria-label="`Remove ${draft.kind === 'video' ? 'video' : 'photo'} ${draft.original.name}`"
            @click="removeDraft(draft.key)"
          >
            <AppIcon name="close" :size="16" />
          </button>
          <button
            type="button"
            class="absolute bottom-1.5 left-1.5 rounded-md px-1.5 py-0.5 text-micro font-bold"
            :class="draft.alt ? 'bg-white text-black' : 'bg-black/60 text-white'"
            :aria-pressed="editingAlt === draft.key"
            :aria-label="`Describe ${draft.kind === 'video' ? 'video' : 'photo'} ${draft.original.name}${altRequired && draft.kind === 'image' && !draft.alt.trim() ? ', required' : ''}`"
            :data-alt-missing="altRequired && draft.kind === 'image' && !draft.alt.trim() ? '' : undefined"
            @click="editingAlt = editingAlt === draft.key ? null : draft.key"
          >
            {{ altRequired && draft.kind === 'image' && !draft.alt.trim() ? '+ALT' : 'ALT' }}
          </button>
          <span
            v-if="draftClock(draft)"
            aria-hidden="true"
            class="pointer-events-none absolute right-1.5 bottom-1.5 hidden h-[18px] items-center gap-0.5 rounded-[5px] bg-black/60 px-[5px] text-[10px] font-bold text-white @min-[110px]:flex"
          >
            <AppIcon name="videocam-outline" :size="11" />
            {{ draftClock(draft) }}
          </span>
        </li>
      </ul>
      <p v-if="drafts.length > 1" class="text-caption text-mute @md:pl-[50px]">
        <span class="pointer-coarse:hidden">Drag to change the order.</span>
        <span class="hidden pointer-coarse:inline">Press and hold to drag.</span>
      </p>

      <div v-if="gif" class="flex flex-col gap-2 @md:pl-[50px]">
        <div
          class="relative w-[180px] overflow-hidden rounded-xl bg-screen"
          :style="{ aspectRatio: `${gif.preview.width || 1} / ${gif.preview.height || 1}` }"
          data-group-gif
        >
          <img
            :src="gif.preview.url"
            :alt="gifAlt"
            referrerpolicy="no-referrer"
            class="size-full"
            :class="gif.type === 'stickers' ? 'object-contain p-2' : 'object-cover'"
          />
          <KlipyMark />
          <button
            type="button"
            class="absolute top-1.5 right-1.5 flex size-7 items-center justify-center rounded-full bg-black/60 text-white"
            aria-label="Remove GIF"
            @click="removeGif"
          >
            <AppIcon name="close" :size="16" />
          </button>
          <button
            type="button"
            class="absolute right-1.5 bottom-1.5 rounded-md px-1.5 py-0.5 text-micro font-bold"
            :class="gifAlt ? 'bg-white text-black' : 'bg-black/60 text-white'"
            :aria-pressed="editingAlt === GIF_ALT"
            aria-label="Describe the GIF"
            @click="editingAlt = editingAlt === GIF_ALT ? null : GIF_ALT"
          >
            ALT
          </button>
        </div>
        <label v-if="editingAlt === GIF_ALT" class="flex flex-col gap-1.5">
          <span class="text-small font-semibold text-mute">Describe this GIF</span>
          <input
            v-model="gifAlt"
            type="text"
            :maxlength="limits.altTextLength"
            placeholder="What happens in the GIF?"
            class="h-11 w-full rounded-xl border border-edge bg-bg px-3.5 text-[15px] outline-none placeholder:text-mute focus-visible:border-ink"
          />
        </label>
      </div>

      <label v-if="editing" class="flex flex-col gap-1.5 @md:pl-[50px]">
        <span class="text-small font-semibold text-mute">
          Describe this {{ editing.kind === 'video' ? 'video' : 'photo' }}
          <span v-if="altRequired && editing.kind === 'image'" class="font-normal">(required)</span>
        </span>
        <input
          v-model="editing.alt"
          :aria-required="(altRequired && editing.kind === 'image') || undefined"
          type="text"
          :maxlength="limits.altTextLength"
          :placeholder="editing.kind === 'video' ? 'What happens in the video?' : 'What is in the photo?'"
          class="h-11 w-full rounded-xl border border-edge bg-bg px-3.5 text-[15px] outline-none placeholder:text-mute focus-visible:border-ink"
        />
      </label>

      <SwitchRow
        v-if="showCamera"
        v-model="camera"
        label="Camera details"
        hint="Show the camera and settings on this post."
        class="@md:pl-[50px]"
        data-group-camera-toggle
      />

      <p
        v-if="media.notice.value && !problem && !broken"
        class="text-caption text-mute @md:pl-[50px]"
        role="status"
        data-group-media-notice
      >
        {{ media.notice.value }}
      </p>
      <p v-if="problem" class="text-caption text-like @md:pl-[50px]" role="alert">{{ problem }}</p>
      <p
        v-else-if="broken"
        class="flex flex-wrap items-center gap-x-3 text-caption text-like @md:pl-[50px]"
        role="alert"
        data-group-media-error
      >
        {{ broken.error }}
        <button
          v-if="broken.video?.problem === 'too-long'"
          type="button"
          class="min-h-touch font-semibold text-accent"
          @click="editingMedia = broken.key"
        >
          Trim
        </button>
        <button
          v-else-if="broken.video?.problem !== 'unsupported'"
          type="button"
          class="min-h-touch font-semibold text-accent"
          @click="media.retry(broken.key)"
        >
          Try again
        </button>
      </p>
      <p v-else-if="poll" class="text-caption text-mute @md:pl-[50px]" role="status" data-group-poll-hint>
        {{ pollIssue || 'Your poll is ready to post.' }}
      </p>
      <p v-else-if="altMissing" class="text-caption text-mute @md:pl-[50px]" role="status" data-group-alt-hint>
        {{ altHint(altMissing, photoCount, 'post') }}
      </p>
      <p v-else class="text-caption text-mute @md:pl-[50px]" data-group-format-hint>
        Select text and pick a style, or type Markdown. Tap ? for the full list.
      </p>

      <div class="flex flex-wrap items-center gap-2" data-group-compose-actions>
        <button
          type="button"
          :class="roundButton"
          :aria-label="addLabel"
          :disabled="full || !!gif || !!poll"
          @click="pickPhotos"
        >
          <AppIcon name="image-outline" :size="20" />
        </button>
        <button
          v-if="gifs"
          type="button"
          :class="gif ? roundPressed : roundButton"
          aria-label="Add a GIF"
          aria-haspopup="dialog"
          :disabled="drafts.length > 0 || !!poll"
          data-gif-button
          @click="gifOpen = true"
        >
          <AppIcon name="gif-outline" :size="22" />
        </button>
        <button
          v-if="titles && !poll"
          type="button"
          :class="titleOpen ? roundPressed : roundButton"
          :aria-label="titleOpen ? 'Remove title' : 'Add a title'"
          :aria-pressed="titleOpen"
          data-group-title-toggle
          @click="addTitle"
        >
          <AppIcon name="text-outline" :size="20" />
        </button>
        <button
          type="button"
          :class="poll ? roundPressed : roundButton"
          :aria-label="poll ? 'Remove poll' : 'Add a poll'"
          :aria-pressed="!!poll"
          :disabled="drafts.length > 0 || !!gif"
          data-group-poll-toggle
          @click="togglePoll"
        >
          <AppIcon name="stats-chart-outline" :size="19" />
        </button>
        <button type="button" :class="roundButton" aria-label="Add a topic" @click="insertTopic">
          <AppIcon name="pricetag-outline" :size="20" />
        </button>
        <span
          class="ml-auto pl-1 text-caption whitespace-nowrap tabular-nums"
          :class="tooLong ? 'text-like' : 'text-mute'"
          data-group-count
        >
          {{ length }} / {{ limits.captionLength }}
        </span>
        <div class="flex items-center gap-2 @max-md:basis-full @max-md:justify-end">
          <button type="button" class="h-touch px-3 text-[15px] font-semibold text-ink-soft" @click="reset">
            Cancel
          </button>
          <button
            type="button"
            :class="[secondaryButton, 'gap-1.5']"
            :disabled="!canPreview"
            data-group-preview-open
            @click="previewing = true"
          >
            <AppIcon name="eye-outline" :size="17" />
            Preview
          </button>
          <button type="submit" :class="primaryButton" :disabled="!canPost">
            {{ postLabel }}
          </button>
        </div>
      </div>
    </form>
    <GroupSimilarPosts v-if="open" :group-id="group.id" :source="similarText" class="mt-2.5" @peek="peeking = $event" />
    <GroupPostPeek v-if="peeking" :post="peeking" @close="peeking = null" @open="stashDraft" />
    <GroupDraftPreviewSheet
      v-if="previewing"
      v-model:text="text"
      :group-id="group.id"
      :title="titleText"
      :photos="previewPhotos"
      :poll-options="poll?.options ?? []"
      :can-submit="canPost"
      :busy="create.isPending.value"
      :failure="failure"
      @close="previewing = false"
      @submit="submit"
      @show="showIssue"
    />
    <KlipyPicker v-if="gifOpen" @pick="onGif" @close="gifOpen = false" />
    <GroupDraftEditors v-model="editingMedia" :media="media" />
  </div>
</template>
