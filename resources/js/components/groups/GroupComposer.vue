<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import type { KlipyItem } from '@/api/klipy'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import GroupFormatBar from '@/components/groups/GroupFormatBar.vue'
import GroupDraftPreviewSheet from '@/components/groups/GroupDraftPreviewSheet.vue'
import GroupPollEditor from '@/components/groups/GroupPollEditor.vue'
import GroupPostPeek from '@/components/groups/GroupPostPeek.vue'
import GroupSimilarPosts from '@/components/groups/GroupSimilarPosts.vue'
import KlipyMark from '@/components/KlipyMark.vue'
import KlipyPicker from '@/components/KlipyPicker.vue'
import { altHint, missingAlt, useAltRequired } from '@/composables/useAltRequired'
import { useDropTarget } from '@/composables/useFileDrop'
import { useCreateGroupPost } from '@/composables/useGroups'
import { useReorder } from '@/composables/useReorder'
import { useSession } from '@/composables/useSession'
import { useSiteConfig } from '@/composables/useSiteConfig'
import { readCameraExif } from '@/lib/exif'
import { getErrorMessage } from '@/lib/http'
import { canFit, fitPhoto, fittedNotice, tooLargeMessage } from '@/lib/photoFit'
import type { Group, GroupPollDraft, GroupPost } from '@/types/groups'
import { primaryButton, secondaryButton } from '@/utils/form'
import { emptyPoll, pollProblem } from '@/utils/groupPolls'
import { similarSource } from '@/utils/groupSearch'
import { GROUP_PHOTO_TYPES, groupPhotoTypesText, groupTakesTitles } from '@/utils/groups'
import { takePastedImages } from '@/utils/paste'

const MAX_MEDIA = 4
const TITLE_MAX = 200
const ACCEPT = GROUP_PHOTO_TYPES

const props = defineProps<{
  group: Group
}>()

interface Draft {
  key: number
  file: File
  preview: string
  alt: string
  optimizing: boolean
}

const { t } = useI18n()
const { user } = useSession()
const route = useRoute()
const router = useRouter()
const { config, limits } = useSiteConfig()
const create = useCreateGroupPost(() => props.group.id)

const open = ref(false)
const text = ref('')
const title = ref('')
const titleOpen = ref(false)
const poll = ref<GroupPollDraft | null>(null)
const drafts = ref<Draft[]>([])
const gif = ref<KlipyItem | null>(null)
const gifAlt = ref('')
const gifOpen = ref(false)
const editingAlt = ref<number | null>(null)
const peeking = ref<GroupPost | null>(null)
const previewing = ref(false)
const failure = ref('')
const notice = ref('')
const fitting = new Map<number, AbortController>()
const root = ref<HTMLElement | null>(null)
const textarea = ref<HTMLTextAreaElement | null>(null)
const titleInput = ref<HTMLInputElement | null>(null)
const fileInput = ref<HTMLInputElement | null>(null)
let nextKey = 0

const maxBytes = computed(() => (config.value?.uploader?.max_photo_size ?? 15000) * 1024)
const length = computed(() => [...text.value].length)
const tooLong = computed(() => length.value > limits.value.captionLength)
const titles = computed(() => groupTakesTitles(props.group))
const titleText = computed(() => (poll.value || (titles.value && titleOpen.value) ? title.value.trim() : ''))
const pollIssue = computed(() => (poll.value ? pollProblem(title.value, poll.value) : ''))
const gifs = computed(() => !!config.value?.features?.gifs)
const optimizing = computed(() => drafts.value.some((draft) => draft.optimizing))
const altRequired = useAltRequired()
const altMissing = computed(() =>
  missingAlt(
    altRequired.value,
    drafts.value.map((draft) => ({ alt: draft.alt, photo: true })),
  ),
)
const canPost = computed(
  () =>
    !create.isPending.value &&
    !optimizing.value &&
    !tooLong.value &&
    altMissing.value === 0 &&
    !pollIssue.value &&
    (text.value.trim().length > 0 || drafts.value.length > 0 || !!gif.value || titleText.value.length > 0),
)
const editing = computed(() => drafts.value.find((draft) => draft.key === editingAlt.value) ?? null)
const previewPhotos = computed(() =>
  gif.value
    ? [{ url: gif.value.preview.url, alt: gifAlt.value }]
    : drafts.value.map((draft) => ({ url: draft.preview, alt: draft.alt })),
)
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
  if (editingAlt.value === -1) {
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
  notice.value = ''

  if (gif.value && files.length > 0) {
    failure.value = t('webui.groups.group_composer.failure_gif_first')
    return
  }

  for (const file of files) {
    if (drafts.value.length >= MAX_MEDIA) {
      failure.value = t('webui.groups.group_composer.failure_max_photos', { count: MAX_MEDIA })
      break
    }
    if (!ACCEPT.includes(file.type)) {
      failure.value = t('webui.groups.group_composer.failure_photo_types', { types: groupPhotoTypesText() })
      continue
    }
    const oversized = file.size > maxBytes.value
    if (oversized && !canFit(file, ACCEPT)) {
      failure.value = tooLargeMessage(file, maxBytes.value)
      continue
    }
    const key = nextKey++
    drafts.value.push({ key, file, preview: URL.createObjectURL(file), alt: '', optimizing: oversized })
    if (oversized) {
      void fitDraft(key, file)
    }
  }

  if (drafts.value.length) {
    expand(false)
  }
}

async function fitDraft(key: number, file: File) {
  const controller = new AbortController()
  fitting.set(key, controller)
  try {
    const exif = await readCameraExif(file)
    const fitted = await fitPhoto(
      file,
      { maxBytes: maxBytes.value, allowedTypes: ACCEPT },
      { exif, signal: controller.signal },
    )
    const draft = drafts.value.find((item) => item.key === key)
    if (draft && !controller.signal.aborted) {
      draft.file = fitted.file
      draft.optimizing = false
      notice.value = fittedNotice(fitted, maxBytes.value)
    }
  } catch (error) {
    if (!controller.signal.aborted) {
      removeDraft(key)
      failure.value = getErrorMessage(error, t('webui.groups.group_composer.failure_too_large'))
    }
  } finally {
    if (fitting.get(key) === controller) {
      fitting.delete(key)
    }
  }
}

function moveDraft(from: number, to: number) {
  const list = [...drafts.value]
  if (from < 0 || from >= list.length || to < 0 || to >= list.length || from === to) {
    return
  }
  const [draft] = list.splice(from, 1)
  list.splice(to, 0, draft)
  drafts.value = list
}

const reorder = useReorder(moveDraft, () => drafts.value.length)

function removeDraft(key: number) {
  fitting.get(key)?.abort()
  const draft = drafts.value.find((item) => item.key === key)
  if (draft) {
    URL.revokeObjectURL(draft.preview)
  }
  drafts.value = drafts.value.filter((item) => item.key !== key)
  if (editingAlt.value === key) {
    editingAlt.value = null
  }
}

function reset() {
  fitting.forEach((controller) => controller.abort())
  drafts.value.forEach((draft) => URL.revokeObjectURL(draft.preview))
  drafts.value = []
  gif.value = null
  gifAlt.value = ''
  text.value = ''
  title.value = ''
  titleOpen.value = false
  poll.value = null
  editingAlt.value = null
  failure.value = ''
  notice.value = ''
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
  create.mutate(
    {
      content: text.value.trim(),
      title: titleText.value,
      media: gif.value ? [] : drafts.value.map((draft) => draft.file),
      alt: gif.value ? [gifAlt.value.trim()] : drafts.value.map((draft) => draft.alt.trim()),
      gif: gif.value,
      poll: poll.value ? { ...poll.value, options: poll.value.options.map((option) => option.trim()) } : null,
    },
    {
      onSuccess: reset,
      onError: (error) => {
        failure.value = getErrorMessage(error, t('webui.groups.group_composer.post_failed'))
      },
    },
  )
}

function leftover(files: File[], photos: File[]): string {
  const rest = files.filter((file) => !photos.includes(file))
  if (rest.length === 0) {
    return ''
  }
  const videos = rest.every((file) => file.type.startsWith('video/'))
  if (rest.length === 1) {
    return ` · ${videos ? t('webui.groups.group_composer.leftover_video') : t('webui.groups.group_composer.leftover_file')}`
  }
  return ` · ${videos ? t('webui.groups.group_composer.leftover_videos') : t('webui.groups.group_composer.leftover_files')}`
}

useDropTarget(
  () => root.value,
  (files) => {
    const photos = files.filter((file) => ACCEPT.includes(file.type))
    const room = Math.max(0, MAX_MEDIA - drafts.value.length)
    const adds = Math.min(room, photos.length)
    let detail =
      adds < photos.length
        ? t('webui.groups.group_composer.drop_first', { adds, total: photos.length })
        : t('webui.groups.group_composer.drop_photos', { count: adds }, adds)
    detail += leftover(files, photos)
    if (photos.length === 0) {
      detail = files.some((file) => file.type.startsWith('video/'))
        ? t('webui.groups.group_composer.drop_photos_only')
        : t('webui.groups.group_composer.drop_types', { types: groupPhotoTypesText() })
    } else if (gif.value) {
      detail = t('webui.groups.group_composer.drop_remove_gif')
    } else if (room === 0) {
      detail = t('webui.groups.group_composer.drop_full', { count: MAX_MEDIA })
    }
    return [
      {
        key: 'group-post',
        icon: 'people-outline',
        label: t('webui.groups.group_composer.drop_label', { name: props.group.name }),
        detail,
        blocked: photos.length === 0 || !!gif.value || room === 0 || create.isPending.value,
        take: () => {
          addFiles(photos.slice(0, room))
          void expand()
        },
      },
    ]
  },
)

onBeforeUnmount(() => {
  fitting.forEach((controller) => controller.abort())
  drafts.value.forEach((draft) => URL.revokeObjectURL(draft.preview))
})

const roundShape = 'flex size-touch shrink-0 items-center justify-center rounded-full disabled:opacity-40'
const roundButton = `${roundShape} bg-surface text-ink hover:bg-screen dark:bg-screen`
const roundPressed = `${roundShape} bg-ink text-bg`
</script>

<template>
  <div ref="root">
    <input
      ref="fileInput"
      type="file"
      :accept="ACCEPT.join(',')"
      multiple
      class="sr-only"
      tabindex="-1"
      aria-hidden="true"
      @change="onFiles"
    />

    <div v-if="!open" class="@container flex h-[60px] items-center gap-2.5 rounded-full bg-tile pr-2 pl-2.5">
      <Avatar :src="user?.avatar" :name="user?.username" :size="40" />
      <button type="button" class="flex h-full min-w-0 flex-1 items-center text-left text-mute" @click="expand()">
        <span class="truncate">{{ t('webui.groups.group_composer.write_placeholder') }}</span>
      </button>
      <button
        type="button"
        :class="roundButton"
        :aria-label="t('webui.groups.group_composer.add_photos')"
        @click="pickPhotos"
      >
        <AppIcon name="image-outline" :size="20" />
      </button>
      <button
        v-if="gifs"
        type="button"
        class="@max-md:hidden"
        :class="roundButton"
        :aria-label="t('webui.groups.group_composer.add_gif')"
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
        :aria-label="t('webui.groups.group_composer.add_title')"
        @click="addTitle"
      >
        <AppIcon name="text-outline" :size="20" />
      </button>
      <button
        type="button"
        class="@max-md:hidden"
        :class="roundButton"
        :aria-label="t('webui.groups.group_composer.add_poll')"
        data-group-poll-toggle
        @click="togglePoll"
      >
        <AppIcon name="stats-chart-outline" :size="19" />
      </button>
      <button
        type="button"
        class="@max-md:hidden"
        :class="roundButton"
        :aria-label="t('webui.groups.group_composer.add_topic')"
        @click="insertTopic"
      >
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
              <span class="sr-only">
                {{ poll ? t('webui.groups.group_composer.question') : t('webui.common.title') }}
              </span>
              <input
                ref="titleInput"
                v-model="title"
                type="text"
                :maxlength="TITLE_MAX"
                :placeholder="poll ? t('webui.groups.group_composer.question_placeholder') : t('webui.common.title')"
                class="h-11 w-full bg-transparent text-[17px] font-semibold outline-none placeholder:font-normal placeholder:text-mute"
                @keydown.enter.prevent="textarea?.focus()"
              />
            </label>
            <button
              v-if="!poll"
              type="button"
              class="flex size-9 shrink-0 items-center justify-center rounded-full text-mute hover:bg-screen hover:text-ink"
              :aria-label="t('webui.groups.group_composer.remove_title')"
              @click="removeTitle"
            >
              <AppIcon name="close" :size="18" />
            </button>
          </div>
          <GroupFormatBar v-model="text" :textarea="textarea" class="pt-1" />
          <label class="min-w-0">
            <span class="sr-only">{{ t('webui.groups.group_composer.write_label', { name: group.name }) }}</span>
            <textarea
              ref="textarea"
              v-model="text"
              :rows="poll ? 1 : 3"
              :placeholder="
                poll
                  ? t('webui.groups.group_composer.details_placeholder')
                  : t('webui.groups.group_composer.write_placeholder')
              "
              class="block [field-sizing:content] max-h-[50vh] min-h-[84px] w-full resize-none bg-transparent pt-2 text-[15px] leading-[1.45] outline-none placeholder:text-mute"
              @keydown.meta.enter="submit"
              @keydown.ctrl.enter="submit"
            />
          </label>
        </div>
      </div>

      <GroupPollEditor v-if="poll" v-model="poll" @remove="removePoll" />

      <ul v-if="drafts.length" class="grid grid-cols-4 gap-2 @md:pl-[50px]" :aria-label="t('webui.common.photos')">
        <li
          v-for="(draft, index) in drafts"
          :key="draft.key"
          v-bind="reorder.bind(index)"
          :tabindex="drafts.length > 1 ? 0 : undefined"
          :aria-label="
            drafts.length > 1
              ? t('webui.groups.group_composer.photo_position', { number: index + 1, total: drafts.length })
              : undefined
          "
          class="relative aspect-square overflow-hidden rounded-xl bg-screen"
          :class="[
            reorder.over.value === index && reorder.from.value !== index
              ? 'shadow-[0_0_0_2px_var(--color-accent)]'
              : '',
            reorder.from.value === index ? 'opacity-40' : '',
          ]"
        >
          <img :src="draft.preview" :alt="draft.alt" draggable="false" class="size-full object-cover" />
          <span
            v-if="draft.optimizing"
            class="absolute inset-0 flex items-center justify-center bg-black/45 text-white"
            role="status"
            :aria-label="t('webui.groups.group_composer.optimizing_photo', { name: draft.file.name })"
          >
            <span class="size-5 rounded-full border-2 border-white/30 border-t-white motion-safe:animate-spin" />
          </span>
          <button
            type="button"
            class="absolute top-1.5 right-1.5 flex size-7 items-center justify-center rounded-full bg-black/60 text-white"
            :aria-label="t('webui.groups.group_composer.remove_photo_named', { name: draft.file.name })"
            @click="removeDraft(draft.key)"
          >
            <AppIcon name="close" :size="16" />
          </button>
          <button
            type="button"
            class="absolute bottom-1.5 left-1.5 rounded-md px-1.5 py-0.5 text-micro font-bold"
            :class="draft.alt ? 'bg-white text-black' : 'bg-black/60 text-white'"
            :aria-pressed="editingAlt === draft.key"
            :aria-label="
              altRequired && !draft.alt.trim()
                ? t('webui.groups.group_composer.describe_photo_required', { name: draft.file.name })
                : t('webui.groups.group_composer.describe_photo_named', { name: draft.file.name })
            "
            :data-alt-missing="altRequired && !draft.alt.trim() ? '' : undefined"
            @click="editingAlt = editingAlt === draft.key ? null : draft.key"
          >
            {{
              altRequired && !draft.alt.trim()
                ? t('webui.groups.group_composer.alt_add_badge')
                : t('webui.groups.group_composer.alt_badge')
            }}
          </button>
        </li>
      </ul>
      <p v-if="drafts.length > 1" class="text-caption text-mute @md:pl-[50px]">
        <span class="pointer-coarse:hidden">{{ t('webui.groups.group_composer.drag_hint') }}</span>
        <span class="hidden pointer-coarse:inline">{{ t('webui.groups.group_composer.drag_hint_touch') }}</span>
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
            :aria-label="t('webui.groups.group_composer.remove_gif')"
            @click="removeGif"
          >
            <AppIcon name="close" :size="16" />
          </button>
          <button
            type="button"
            class="absolute right-1.5 bottom-1.5 rounded-md px-1.5 py-0.5 text-micro font-bold"
            :class="gifAlt ? 'bg-white text-black' : 'bg-black/60 text-white'"
            :aria-pressed="editingAlt === -1"
            :aria-label="t('webui.groups.group_composer.describe_gif_label')"
            @click="editingAlt = editingAlt === -1 ? null : -1"
          >
            {{ t('webui.groups.group_composer.alt_badge') }}
          </button>
        </div>
        <label v-if="editingAlt === -1" class="flex flex-col gap-1.5">
          <span class="text-small font-semibold text-mute">{{ t('webui.groups.group_composer.describe_gif') }}</span>
          <input
            v-model="gifAlt"
            type="text"
            :maxlength="limits.altTextLength"
            :placeholder="t('webui.groups.group_composer.describe_gif_placeholder')"
            class="h-11 w-full rounded-xl border border-edge bg-bg px-3.5 text-[15px] outline-none placeholder:text-mute focus-visible:border-ink"
          />
        </label>
      </div>

      <label v-if="editing" class="flex flex-col gap-1.5 @md:pl-[50px]">
        <span class="text-small font-semibold text-mute">
          {{ t('webui.groups.group_composer.describe_photo') }}
          <span v-if="altRequired" class="font-normal">{{ t('webui.groups.group_composer.required') }}</span>
        </span>
        <input
          v-model="editing.alt"
          :aria-required="altRequired || undefined"
          type="text"
          :maxlength="limits.altTextLength"
          :placeholder="t('webui.groups.group_composer.describe_photo_placeholder')"
          class="h-11 w-full rounded-xl border border-edge bg-bg px-3.5 text-[15px] outline-none placeholder:text-mute focus-visible:border-ink"
        />
      </label>

      <p v-if="notice && !failure" class="text-caption text-mute @md:pl-[50px]" role="status">{{ notice }}</p>
      <p v-if="failure" class="text-caption text-like @md:pl-[50px]" role="alert">{{ failure }}</p>
      <p v-else-if="poll" class="text-caption text-mute @md:pl-[50px]" role="status" data-group-poll-hint>
        {{ pollIssue || t('webui.groups.group_composer.poll_ready') }}
      </p>
      <p v-else-if="altMissing" class="text-caption text-mute @md:pl-[50px]" role="status" data-group-alt-hint>
        {{ altHint(altMissing, drafts.length, 'post') }}
      </p>
      <p v-else class="text-caption text-mute @md:pl-[50px]" data-group-format-hint>
        {{ t('webui.groups.group_composer.format_hint') }}
      </p>

      <div class="flex flex-wrap items-center gap-2" data-group-compose-actions>
        <button
          type="button"
          :class="roundButton"
          :aria-label="t('webui.groups.group_composer.add_photos')"
          :disabled="drafts.length >= MAX_MEDIA || !!gif || !!poll"
          @click="pickPhotos"
        >
          <AppIcon name="image-outline" :size="20" />
        </button>
        <button
          v-if="gifs"
          type="button"
          :class="gif ? roundPressed : roundButton"
          :aria-label="t('webui.groups.group_composer.add_gif')"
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
          :aria-label="
            titleOpen ? t('webui.groups.group_composer.remove_title') : t('webui.groups.group_composer.add_title')
          "
          :aria-pressed="titleOpen"
          data-group-title-toggle
          @click="addTitle"
        >
          <AppIcon name="text-outline" :size="20" />
        </button>
        <button
          type="button"
          :class="poll ? roundPressed : roundButton"
          :aria-label="poll ? t('webui.groups.group_composer.remove_poll') : t('webui.groups.group_composer.add_poll')"
          :aria-pressed="!!poll"
          :disabled="drafts.length > 0 || !!gif"
          data-group-poll-toggle
          @click="togglePoll"
        >
          <AppIcon name="stats-chart-outline" :size="19" />
        </button>
        <button
          type="button"
          :class="roundButton"
          :aria-label="t('webui.groups.group_composer.add_topic')"
          @click="insertTopic"
        >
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
          <button type="submit" :class="primaryButton" :disabled="!canPost">
            {{
              create.isPending.value ? t('webui.groups.group_composer.posting') : t('webui.groups.group_composer.post')
            }}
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
  </div>
</template>
