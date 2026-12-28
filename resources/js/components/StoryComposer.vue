<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, shallowRef, watch } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import EmojiText from '@/components/EmojiText.vue'
import { useDropOwner } from '@/composables/useFileDrop'
import { useModalStack } from '@/composables/useModalStack'
import { fetchGroupStoryShare, fetchStoryShare } from '@/api/stories'
import { usePasteAnywhere } from '@/composables/usePasteAnywhere'
import { useSession } from '@/composables/useSession'
import { useSiteConfig } from '@/composables/useSiteConfig'
import {
  STORY_PHOTO_TYPES,
  usePublishStory,
  useStoryComposerState,
  useStoryMentions,
  type StoryPostKind,
} from '@/composables/useStoryComposer'
import { appConfig } from '@/lib/config'
import { getErrorMessage } from '@/lib/http'
import type { Account } from '@/types/pixelfed'
import type { StoryShareCard } from '@/types/stories'
import {
  CARD_BACKDROPS,
  cardBox,
  clamp,
  drawScene,
  fitCard,
  fitPoll,
  fitSticker,
  hexColor,
  hitCard,
  hitPoll,
  hitSticker,
  linkLabel,
  loadShareImage,
  loadStickerFonts,
  loadStoryPhoto,
  MAX_CARD_SCALE,
  MAX_LINK_LENGTH,
  MAX_POLL_OPTION,
  MAX_POLL_OPTIONS,
  MAX_POLL_QUESTION,
  MAX_POLL_SCALE,
  MAX_PHOTO_ZOOM,
  MAX_STICKER_SCALE,
  MAX_STICKERS,
  MAX_TEXT_LENGTH,
  MIN_CARD_SCALE,
  MIN_POLL_OPTIONS,
  MIN_POLL_SCALE,
  MIN_STICKER_SCALE,
  minPhotoZoom,
  normalizeHashtag,
  normalizeLink,
  PHOTO_BACKGROUNDS,
  pollError,
  renderStory,
  sampleBackdrop,
  snapAngle,
  STICKER_BACKGROUNDS,
  STICKER_COLORS,
  STICKER_FONTS,
  STORY_HEIGHT,
  STORY_WIDTH,
  textError,
  type FrameEdges,
  type Sticker,
  type StickerFont,
  type StickerType,
  type StoryPollDraft,
  type StoryPostCard,
  type StoryScene,
} from '@/utils/storyCanvas'

type Panel = 'text' | 'mention' | 'hashtag' | 'link' | 'poll' | 'discard'

interface Point {
  x: number
  y: number
}

interface Drag {
  target: 'photo' | 'sticker' | 'card' | 'poll'
  id: string | null
  start: Point
  origin: Point
}

interface Pinch {
  target: 'photo' | 'sticker' | 'card' | 'poll'
  id: string | null
  distance: number
  angle: number
  scale: number
  rotation: number
}

const ACCEPTED = STORY_PHOTO_TYPES
const DEFAULT_MAX_KB = 15000
const TOOL_COLUMN = 52
const RECENT_COLORS_KEY = 'pf:story:recent-colors'
const MAX_RECENT_COLORS = 4
const PRESET_COLORS = new Set<string>([
  ...STICKER_COLORS.map((color) => color.value),
  ...STICKER_BACKGROUNDS.map((option) => option.value),
])
const RAINBOW = 'conic-gradient(#FF3B30, #FFCC00, #34C759, #0A84FF, #5E5CE6, #FF2D55, #FF3B30)'

const composer = useStoryComposerState()
const publish = usePublishStory()
const { config } = useSiteConfig()
const stack = useModalStack()
const session = useSession()

const root = ref<HTMLElement | null>(null)
const area = ref<HTMLElement | null>(null)
const canvas = ref<HTMLCanvasElement | null>(null)
const fileInput = ref<HTMLInputElement | null>(null)
const textField = ref<HTMLTextAreaElement | null>(null)
const tagField = ref<HTMLInputElement | null>(null)
const mentionField = ref<HTMLInputElement | null>(null)
const linkField = ref<HTMLInputElement | null>(null)
const questionField = ref<HTMLInputElement | null>(null)
const lockedButton = ref<HTMLButtonElement | null>(null)
const discardButton = ref<HTMLButtonElement | null>(null)

const size = reactive({ width: 0, height: 0 })
const source = shallowRef<{ source: CanvasImageSource; width: number; height: number } | null>(null)
const photo = reactive({ x: STORY_WIDTH / 2, y: STORY_HEIGHT / 2, zoom: 1 })
const background = ref(PHOTO_BACKGROUNDS[0].value)
const stickers = ref<Sticker[]>([])
const poll = ref<StoryPollDraft | null>(null)
const shareInfo = shallowRef<StoryShareCard | null>(null)
const shareImages = shallowRef<{
  photo: CanvasImageSource
  width: number
  height: number
  avatar: CanvasImageSource | null
} | null>(null)
const cardPos = reactive({ x: STORY_WIDTH / 2, y: STORY_HEIGHT * 0.47, scale: 1 })
const backdropKey = ref(CARD_BACKDROPS[0].key)
const photoBackdrop = ref<[string, string] | null>(null)
const loadingShare = ref(false)
const shareFailed = ref(false)
const selectedId = ref<string | null>(null)
const panel = ref<Panel | null>(null)
const editingId = ref<string | null>(null)
const draftText = ref('')
const draftTag = ref('')
const draftLink = ref('')
const draftQuestion = ref('')
const draftOptions = ref<string[]>(['', ''])
const mentionInput = ref('')
const mentionTerm = ref('')
const fieldError = ref('')
const notice = ref('')
const opening = ref(false)
const preparing = ref(false)
const dragOver = ref(false)
const guides = ref<FrameEdges | null>(null)

const mentions = useStoryMentions(mentionTerm)

const measureCtx = document.createElement('canvas').getContext('2d')
const pointers = new Map<number, Point>()
let drag: Drag | null = null
let pinch: Pinch | null = null
let frame = 0
let counter = 0
let mentionTimer: ReturnType<typeof setTimeout> | undefined
let observer: ResizeObserver | null = null
let restore: HTMLElement | null = null
let appRoot: HTMLElement | null = null

function readRecentColors(): string[] {
  try {
    const stored = JSON.parse(localStorage.getItem(RECENT_COLORS_KEY) ?? '[]')
    return Array.isArray(stored)
      ? stored
          .map((value) => (typeof value === 'string' ? hexColor(value) : null))
          .filter((value): value is string => !!value && !PRESET_COLORS.has(value))
          .slice(0, MAX_RECENT_COLORS)
      : []
  } catch {
    return []
  }
}

const recentColors = ref<string[]>(readRecentColors())

const selected = computed(() => stickers.value.find((sticker) => sticker.id === selectedId.value) ?? null)
const full = computed(() => stickers.value.length >= MAX_STICKERS)
const busy = computed(() => preparing.value || publish.isPending.value)
const minZoom = computed(() => (source.value ? minPhotoZoom(source.value) : 1))
const maxBytes = computed(() => (Number(config.value?.uploader?.max_photo_size) || DEFAULT_MAX_KB) * 1024)
const results = computed<Account[]>(() => (mentionTerm.value ? (mentions.data.value ?? []) : []))
const followers = computed(() => session.user.value?.followers_count ?? 0)
const followersHidden = computed(() => session.user.value?.settings?.show_profile_follower_count === false)
const linkUnlocked = computed(() => session.user.value?.can_add_story_links === true)
const linkThreshold = computed(() => appConfig.storyLinkFollowers.toLocaleString())

const card = computed<StoryPostCard | null>(() =>
  shareInfo.value && shareImages.value
    ? {
        photo: shareImages.value.photo,
        photoWidth: shareImages.value.width,
        photoHeight: shareImages.value.height,
        avatar: shareImages.value.avatar,
        username: shareInfo.value.acct,
        group: shareInfo.value.group?.name ?? null,
        x: cardPos.x,
        y: cardPos.y,
        scale: cardPos.scale,
      }
    : null,
)
const ready = computed(() => !!source.value || !!card.value)
const backdrop = computed<[string, string] | null>(() => {
  if (!card.value) {
    return null
  }
  return (
    CARD_BACKDROPS.find((option) => option.key === backdropKey.value)?.colors ??
    photoBackdrop.value ?? ['#3C4A6B', '#1C1C1E']
  )
})

const scene = computed<StoryScene>(() => ({
  photo: source.value ? { ...source.value, x: photo.x, y: photo.y, zoom: photo.zoom } : null,
  background: background.value,
  stickers: stickers.value,
  card: card.value,
  backdrop: backdrop.value,
  poll: poll.value,
}))

function stickerLabel(sticker: Sticker): string {
  return sticker.type === 'url' ? linkLabel(sticker.content) : sticker.content.replace(/\s+/g, ' ')
}

const stageLabel = computed(() => {
  const parts = stickers.value.map((sticker) =>
    sticker.type === 'url' ? `a link to ${stickerLabel(sticker)}` : stickerLabel(sticker),
  )
  if (poll.value) {
    parts.unshift(`a poll asking ${poll.value.question}`)
  }
  if (card.value) {
    parts.unshift(
      card.value.group ? `a post by ${card.value.username} in ${card.value.group}` : `a post by ${card.value.username}`,
    )
  }
  return parts.length ? `Story preview with ${parts.join(', ')}` : 'Story preview'
})

function backdropStyle(colors: [string, string] | null): string {
  const pair = colors ?? photoBackdrop.value ?? ['#3C4A6B', '#1C1C1E']
  return `linear-gradient(160deg, ${pair[0]}, ${pair[1]})`
}

async function loadShare(id: string, kind: StoryPostKind) {
  loadingShare.value = true
  shareFailed.value = false
  notice.value = ''
  try {
    const info = await (kind === 'group' ? fetchGroupStoryShare(id) : fetchStoryShare(id))
    const [picture, avatar] = await Promise.all([
      loadShareImage(info.image),
      loadShareImage(info.avatar).catch(() => null),
    ])
    shareInfo.value = info
    shareImages.value = {
      photo: picture.source,
      width: picture.width,
      height: picture.height,
      avatar: avatar?.source ?? null,
    }
    photoBackdrop.value = sampleBackdrop(picture.source)
    await nextTick()
    canvas.value?.focus()
  } catch (error) {
    shareFailed.value = true
    notice.value = getErrorMessage(error, 'This post could not be added to your story.')
  } finally {
    loadingShare.value = false
  }
}

const textColors = computed(() => [
  ...STICKER_COLORS,
  ...recentColors.value.map((value) => ({ value, label: `Color ${value}` })),
])
const backgroundColors = computed(() => [
  ...STICKER_BACKGROUNDS,
  ...recentColors.value.map((value) => ({ value, label: `Background ${value}` })),
])
const customText = computed(() => {
  const color = selected.value?.color
  return !!color && !textColors.value.some((option) => option.value === color)
})
const customBackground = computed(() => {
  const color = selected.value?.background
  return !!color && !backgroundColors.value.some((option) => option.value === color)
})

function pickerValue(color: string | undefined): string {
  const hex = color ? hexColor(color) : null
  return (hex ?? '#FFFFFF').toLowerCase()
}

function rememberColor(value: string) {
  const color = hexColor(value)
  if (!color || PRESET_COLORS.has(color)) {
    return
  }
  recentColors.value = [color, ...recentColors.value.filter((entry) => entry !== color)].slice(0, MAX_RECENT_COLORS)
  try {
    localStorage.setItem(RECENT_COLORS_KEY, JSON.stringify(recentColors.value))
  } catch {}
}

function pickColor(field: 'color' | 'background', value: string, remember = false) {
  const color = hexColor(value)
  if (!color) {
    return
  }
  if (field === 'color') {
    update({ color })
  } else {
    update({ background: color })
  }
  if (remember) {
    rememberColor(color)
  }
}

function straighten() {
  if (selectedId.value === 'poll') {
    updatePoll({ rotation: 0 })
  } else if (selected.value) {
    update({ rotation: 0 })
  }
}

function schedule() {
  if (frame) {
    return
  }
  frame = requestAnimationFrame(() => {
    frame = 0
    draw()
  })
}

function draw() {
  const el = canvas.value
  if (!el || !size.width || !ready.value) {
    return
  }
  const ratio = Math.min(window.devicePixelRatio || 1, 2)
  const width = Math.round(size.width * ratio)
  const height = Math.round(size.height * ratio)
  if (el.width !== width) {
    el.width = width
  }
  if (el.height !== height) {
    el.height = height
  }
  const ctx = el.getContext('2d')
  if (ctx) {
    drawScene(ctx, scene.value, {
      scale: width / STORY_WIDTH,
      selectedId: panel.value ? null : selectedId.value,
      guides: guides.value,
    })
  }
}

function measure() {
  const el = area.value
  if (!el) {
    return
  }
  const rect = el.getBoundingClientRect()
  const height = Math.max(0, Math.min(rect.height, ((rect.width - 24 - TOOL_COLUMN) * 16) / 9))
  size.height = Math.floor(height)
  size.width = Math.floor((height * 9) / 16)
}

function pickFile() {
  fileInput.value?.click()
}

async function useFile(file: File | null | undefined) {
  if (!file) {
    return
  }
  if (!ACCEPTED.includes(file.type)) {
    notice.value = 'Choose a JPEG, PNG or WebP photo.'
    return
  }
  opening.value = true
  notice.value = ''
  try {
    const loaded = await loadStoryPhoto(file)
    source.value = { source: loaded.source, width: loaded.width, height: loaded.height }
    resetPhoto()
    await nextTick()
    canvas.value?.focus()
  } catch (error) {
    notice.value = getErrorMessage(error, 'This photo could not be opened.')
  } finally {
    opening.value = false
  }
}

const takesPhoto = () => !source.value && !opening.value && !composer.sharedPostId.value

usePasteAnywhere((files) => useFile(files[0]), takesPhoto)

useDropOwner(
  () => root.value,
  (files) => {
    if (files.length > 1) {
      notice.value = 'Stories take one photo at a time.'
      return
    }
    useFile(files[0])
  },
  takesPhoto,
)

function onFileChange(event: Event) {
  const input = event.target as HTMLInputElement
  useFile(input.files?.[0])
  input.value = ''
}

function onDrop(event: DragEvent) {
  dragOver.value = false
  useFile(event.dataTransfer?.files?.[0])
}

function resetPhoto() {
  photo.x = STORY_WIDTH / 2
  photo.y = STORY_HEIGHT / 2
  photo.zoom = 1
}

function fitted(sticker: Sticker): Sticker {
  return measureCtx ? fitSticker(measureCtx, sticker).sticker : sticker
}

function update(patch: Partial<Sticker>) {
  const id = selectedId.value
  stickers.value = stickers.value.map((sticker) => (sticker.id === id ? fitted({ ...sticker, ...patch }) : sticker))
}

function moveSticker(id: string, x: number, y: number) {
  const current = stickers.value.find((sticker) => sticker.id === id)
  if (!current || !measureCtx) {
    return
  }
  const result = fitSticker(measureCtx, { ...current, x, y }, true)
  stickers.value = stickers.value.map((sticker) => (sticker.id === id ? result.sticker : sticker))
  guides.value = result.edges
}

function fittedPoll(draft: StoryPollDraft): StoryPollDraft {
  return measureCtx ? fitPoll(measureCtx, draft).poll : draft
}

function updatePoll(patch: Partial<StoryPollDraft>) {
  if (poll.value) {
    poll.value = fittedPoll({ ...poll.value, ...patch })
  }
}

function movePoll(x: number, y: number) {
  if (!poll.value || !measureCtx) {
    return
  }
  const result = fitPoll(measureCtx, { ...poll.value, x, y }, true)
  poll.value = result.poll
  guides.value = result.edges
}

function openPoll() {
  draftQuestion.value = poll.value?.question ?? ''
  draftOptions.value = poll.value ? [...poll.value.options] : ['', '']
  openPanel('poll')
}

function addOption() {
  if (draftOptions.value.length < MAX_POLL_OPTIONS) {
    draftOptions.value = [...draftOptions.value, '']
  }
}

function removeOption(index: number) {
  if (draftOptions.value.length > MIN_POLL_OPTIONS) {
    draftOptions.value = draftOptions.value.filter((_, position) => position !== index)
  }
}

function savePoll() {
  const error = pollError(draftQuestion.value, draftOptions.value)
  if (error) {
    fieldError.value = error
    return
  }
  const question = draftQuestion.value.trim()
  const options = draftOptions.value.map((option) => option.trim())
  if (poll.value) {
    updatePoll({ question, options })
  } else {
    poll.value = fittedPoll({ question, options, x: STORY_WIDTH / 2, y: STORY_HEIGHT * 0.42, scale: 1, rotation: 0 })
  }
  selectedId.value = 'poll'
  closePanel()
}

function removePoll() {
  poll.value = null
  selectedId.value = null
  canvas.value?.focus()
}

function moveCard(x: number, y: number, showGuides = false) {
  if (!card.value) {
    cardPos.x = x
    cardPos.y = y
    return
  }
  const result = fitCard({ ...card.value, x, y }, showGuides)
  cardPos.x = result.x
  cardPos.y = result.y
  if (showGuides) {
    guides.value = result.edges
  }
}

function bringToFront(id: string) {
  const target = stickers.value.find((sticker) => sticker.id === id)
  if (target && stickers.value.at(-1)?.id !== id) {
    stickers.value = [...stickers.value.filter((sticker) => sticker.id !== id), target]
  }
}

function addSticker(type: StickerType, content: string) {
  counter += 1
  const sticker: Sticker = {
    id: `sticker-${counter}`,
    type,
    content,
    x: STORY_WIDTH / 2,
    y: STORY_HEIGHT * 0.38 + stickers.value.length * 190,
    scale: 1,
    rotation: 0,
    fontSize: type === 'text' ? 84 : type === 'url' ? 56 : 64,
    color: type === 'text' ? '#FFFFFF' : type === 'url' ? '#000000' : '#0A84FF',
    background: type === 'text' ? 'transparent' : '#FFFFFF',
    font: type === 'text' ? 'default' : 'bold',
  }
  stickers.value = [...stickers.value, fitted(sticker)]
  selectedId.value = sticker.id
}

function removeSelected() {
  const id = selectedId.value
  stickers.value = stickers.value.filter((sticker) => sticker.id !== id)
  selectedId.value = null
  canvas.value?.focus()
}

function cycleFont() {
  const current = selected.value
  if (!current) {
    return
  }
  const fonts = Object.keys(STICKER_FONTS) as StickerFont[]
  update({ font: fonts[(fonts.indexOf(current.font) + 1) % fonts.length] })
}

async function openPanel(name: Panel) {
  fieldError.value = ''
  panel.value = name
  await nextTick()
  if (name === 'text') {
    textField.value?.focus()
  } else if (name === 'hashtag') {
    tagField.value?.focus()
  } else if (name === 'mention') {
    mentionField.value?.focus()
  } else if (name === 'poll') {
    questionField.value?.focus()
  } else if (name === 'link') {
    ;(linkUnlocked.value ? linkField.value : lockedButton.value)?.focus()
  } else if (name === 'discard') {
    discardButton.value?.focus()
  }
}

function closePanel() {
  const wasDiscard = panel.value === 'discard'
  panel.value = null
  editingId.value = null
  draftText.value = ''
  draftTag.value = ''
  draftLink.value = ''
  mentionInput.value = ''
  mentionTerm.value = ''
  fieldError.value = ''
  nextTick(() => (wasDiscard ? root.value : canvas.value)?.focus())
}

function openText(sticker?: Sticker) {
  editingId.value = sticker?.id ?? null
  draftText.value = sticker?.content ?? ''
  openPanel('text')
}

function saveText() {
  const error = textError(draftText.value)
  if (error) {
    fieldError.value = error
    return
  }
  const content = draftText.value.trim()
  if (editingId.value) {
    const id = editingId.value
    stickers.value = stickers.value.map((sticker) => (sticker.id === id ? fitted({ ...sticker, content }) : sticker))
    selectedId.value = id
  } else {
    addSticker('text', content)
  }
  closePanel()
}

function saveHashtag() {
  const tag = normalizeHashtag(draftTag.value)
  if (!tag) {
    fieldError.value = 'Use up to 29 letters, numbers or underscores, with no spaces.'
    return
  }
  addSticker('hashtag', tag)
  closePanel()
}

function saveLink() {
  if (!linkUnlocked.value) {
    closePanel()
    return
  }
  const result = normalizeLink(draftLink.value)
  if ('error' in result) {
    fieldError.value = result.error
    return
  }
  addSticker('url', result.url)
  closePanel()
}

function addMention(account: Account) {
  addSticker('mention', `@${account.acct}`)
  closePanel()
}

function requestClose() {
  if (busy.value) {
    return
  }
  if (source.value || card.value || poll.value || stickers.value.length > 0) {
    openPanel('discard')
    return
  }
  composer.close()
}

function storyPoint(event: PointerEvent | WheelEvent): Point {
  const rect = canvas.value?.getBoundingClientRect()
  if (!rect || !rect.width) {
    return { x: 0, y: 0 }
  }
  return {
    x: ((event.clientX - rect.left) * STORY_WIDTH) / rect.width,
    y: ((event.clientY - rect.top) * STORY_HEIGHT) / rect.height,
  }
}

function startPinch() {
  const [a, b] = [...pointers.values()]
  if (selectedId.value === 'poll' && poll.value) {
    pinch = {
      target: 'poll',
      id: null,
      distance: Math.max(1, Math.hypot(b.x - a.x, b.y - a.y)),
      angle: Math.atan2(b.y - a.y, b.x - a.x),
      scale: poll.value.scale,
      rotation: poll.value.rotation,
    }
    drag = null
    return
  }
  const sticker = selected.value
  const onCard = !sticker && !!card.value && (selectedId.value === 'card' || !source.value)
  pinch = {
    target: sticker ? 'sticker' : onCard ? 'card' : 'photo',
    id: sticker?.id ?? null,
    distance: Math.max(1, Math.hypot(b.x - a.x, b.y - a.y)),
    angle: Math.atan2(b.y - a.y, b.x - a.x),
    scale: sticker ? sticker.scale : onCard ? cardPos.scale : photo.zoom,
    rotation: sticker ? sticker.rotation : 0,
  }
  drag = null
}

function onPointerDown(event: PointerEvent) {
  if (!ready.value || !measureCtx) {
    return
  }
  canvas.value?.setPointerCapture(event.pointerId)
  const point = storyPoint(event)
  pointers.set(event.pointerId, point)

  if (pointers.size >= 2) {
    startPinch()
    return
  }

  const hit = hitSticker(measureCtx, stickers.value, point.x, point.y)
  if (hit) {
    selectedId.value = hit.id
    bringToFront(hit.id)
    drag = { target: 'sticker', id: hit.id, start: point, origin: { x: hit.x, y: hit.y } }
  } else if (poll.value && hitPoll(measureCtx, poll.value, point.x, point.y)) {
    selectedId.value = 'poll'
    drag = { target: 'poll', id: null, start: point, origin: { x: poll.value.x, y: poll.value.y } }
  } else if (card.value && hitCard(card.value, point.x, point.y)) {
    selectedId.value = 'card'
    drag = { target: 'card', id: null, start: point, origin: { x: cardPos.x, y: cardPos.y } }
  } else if (source.value) {
    selectedId.value = null
    drag = { target: 'photo', id: null, start: point, origin: { x: photo.x, y: photo.y } }
  } else {
    selectedId.value = null
  }
}

function onPointerMove(event: PointerEvent) {
  if (!pointers.has(event.pointerId)) {
    return
  }
  const point = storyPoint(event)
  pointers.set(event.pointerId, point)

  if (pinch && pointers.size >= 2) {
    const [a, b] = [...pointers.values()]
    const ratio = Math.hypot(b.x - a.x, b.y - a.y) / pinch.distance
    if (pinch.target === 'sticker') {
      const turn = ((Math.atan2(b.y - a.y, b.x - a.x) - pinch.angle) * 180) / Math.PI
      update({
        scale: clamp(pinch.scale * ratio, MIN_STICKER_SCALE, MAX_STICKER_SCALE),
        rotation: snapAngle(pinch.rotation + turn),
      })
    } else if (pinch.target === 'poll') {
      const turn = ((Math.atan2(b.y - a.y, b.x - a.x) - pinch.angle) * 180) / Math.PI
      updatePoll({
        scale: clamp(pinch.scale * ratio, MIN_POLL_SCALE, MAX_POLL_SCALE),
        rotation: snapAngle(pinch.rotation + turn),
      })
    } else if (pinch.target === 'card') {
      cardPos.scale = clamp(pinch.scale * ratio, MIN_CARD_SCALE, MAX_CARD_SCALE)
    } else {
      photo.zoom = clamp(pinch.scale * ratio, minZoom.value, MAX_PHOTO_ZOOM)
    }
    return
  }

  if (!drag) {
    return
  }
  const x = drag.origin.x + point.x - drag.start.x
  const y = drag.origin.y + point.y - drag.start.y
  if (drag.target === 'sticker' && drag.id) {
    moveSticker(drag.id, x, y)
  } else if (drag.target === 'poll') {
    movePoll(x, y)
  } else if (drag.target === 'card') {
    moveCard(x, y, true)
  } else {
    photo.x = clamp(x, 0, STORY_WIDTH)
    photo.y = clamp(y, 0, STORY_HEIGHT)
  }
}

function onPointerUp(event: PointerEvent) {
  pointers.delete(event.pointerId)
  if (pointers.size < 2) {
    pinch = null
  }
  if (pointers.size === 0) {
    drag = null
    guides.value = null
  }
}

function onWheel(event: WheelEvent) {
  if (!ready.value) {
    return
  }
  const factor = Math.exp(-event.deltaY * 0.0015)
  const sticker = selected.value
  if (selectedId.value === 'poll' && poll.value) {
    updatePoll({ scale: clamp(poll.value.scale * factor, MIN_POLL_SCALE, MAX_POLL_SCALE) })
  } else if (sticker) {
    update({ scale: clamp(sticker.scale * factor, MIN_STICKER_SCALE, MAX_STICKER_SCALE) })
  } else if (card.value && (selectedId.value === 'card' || !source.value)) {
    cardPos.scale = clamp(cardPos.scale * factor, MIN_CARD_SCALE, MAX_CARD_SCALE)
  } else {
    photo.zoom = clamp(photo.zoom * factor, minZoom.value, MAX_PHOTO_ZOOM)
  }
}

function onStageKeydown(event: KeyboardEvent) {
  const sticker = selected.value
  const step = event.shiftKey ? 60 : 12
  const moves: Record<string, Point> = {
    ArrowUp: { x: 0, y: -step },
    ArrowDown: { x: 0, y: step },
    ArrowLeft: { x: -step, y: 0 },
    ArrowRight: { x: step, y: 0 },
  }
  const move = moves[event.key]

  if (selectedId.value === 'poll' && poll.value) {
    const current = poll.value
    if (move) {
      event.preventDefault()
      updatePoll({ x: current.x + move.x, y: current.y + move.y })
    } else if (event.key === '+' || event.key === '=' || event.key === '-') {
      event.preventDefault()
      const factor = event.key === '-' ? 1 / 1.08 : 1.08
      updatePoll({ scale: clamp(current.scale * factor, MIN_POLL_SCALE, MAX_POLL_SCALE) })
    } else if (event.key === '0') {
      event.preventDefault()
      updatePoll({ rotation: 0 })
    } else if (event.key === 'Delete' || event.key === 'Backspace') {
      event.preventDefault()
      removePoll()
    } else if (event.key === 'Enter') {
      event.preventDefault()
      openPoll()
    }
    return
  }

  if (move) {
    event.preventDefault()
    if (sticker) {
      update({ x: sticker.x + move.x, y: sticker.y + move.y })
    } else if (card.value && !source.value) {
      moveCard(cardPos.x + move.x, cardPos.y + move.y)
    } else {
      photo.x = clamp(photo.x + move.x, 0, STORY_WIDTH)
      photo.y = clamp(photo.y + move.y, 0, STORY_HEIGHT)
    }
  } else if (event.key === '+' || event.key === '=' || event.key === '-') {
    event.preventDefault()
    const factor = event.key === '-' ? 1 / 1.08 : 1.08
    if (sticker) {
      update({ scale: clamp(sticker.scale * factor, MIN_STICKER_SCALE, MAX_STICKER_SCALE) })
    } else if (card.value && !source.value) {
      cardPos.scale = clamp(cardPos.scale * factor, MIN_CARD_SCALE, MAX_CARD_SCALE)
    } else {
      photo.zoom = clamp(photo.zoom * factor, minZoom.value, MAX_PHOTO_ZOOM)
    }
  } else if (event.key === '0' && sticker) {
    event.preventDefault()
    update({ rotation: 0 })
  } else if ((event.key === 'Delete' || event.key === 'Backspace') && sticker) {
    event.preventDefault()
    removeSelected()
  } else if (event.key === 'Enter' && sticker?.type === 'text') {
    event.preventDefault()
    openText(sticker)
  }
}

function onKeydown(event: KeyboardEvent) {
  if (event.key !== 'Escape' || !stack.isTop()) {
    return
  }
  event.preventDefault()
  if (panel.value) {
    closePanel()
  } else if (selectedId.value) {
    selectedId.value = null
  } else {
    requestClose()
  }
}

async function share() {
  if (!ready.value || busy.value) {
    return
  }
  notice.value = ''
  selectedId.value = null
  preparing.value = true
  const post =
    card.value && shareInfo.value
      ? { id: shareInfo.value.id, kind: composer.sharedPostKind.value, box: cardBox(card.value) }
      : null
  try {
    await loadStickerFonts()
    const image = await renderStory(scene.value, maxBytes.value)
    publish.mutate(
      { image, stickers: stickers.value, post, poll: poll.value },
      {
        onError: (error) => {
          notice.value = getErrorMessage(error, 'Your story was not shared. Try again.')
        },
      },
    )
  } catch (error) {
    notice.value = getErrorMessage(error, 'Your story was not shared. Try again.')
  } finally {
    preparing.value = false
  }
}

watch(mentionInput, (value) => {
  clearTimeout(mentionTimer)
  mentionTimer = setTimeout(() => {
    mentionTerm.value = value.trim().replace(/^@+/, '')
  }, 250)
})

watch([scene, selectedId, panel, guides, () => size.width, () => size.height], schedule, { deep: true })

watch(
  () => cardPos.scale,
  () => moveCard(cardPos.x, cardPos.y),
)

onMounted(() => {
  restore = document.activeElement instanceof HTMLElement ? document.activeElement : null
  const app = document.getElementById('app')
  if (app && !app.inert && !app.contains(root.value)) {
    app.inert = true
    appRoot = app
  }
  stack.push()
  window.addEventListener('keydown', onKeydown)
  if (area.value) {
    observer = new ResizeObserver(measure)
    observer.observe(area.value)
  }
  measure()
  root.value?.focus()
  loadStickerFonts().then(schedule)
  if (composer.sharedPostId.value) {
    loadShare(composer.sharedPostId.value, composer.sharedPostKind.value)
  }
  void useFile(composer.takeFile())
})

onBeforeUnmount(() => {
  cancelAnimationFrame(frame)
  clearTimeout(mentionTimer)
  observer?.disconnect()
  window.removeEventListener('keydown', onKeydown)
  stack.pop()
  if (appRoot) {
    appRoot.inert = false
    appRoot = null
  }
  restore?.focus()
})

const iconButton = 'flex size-touch shrink-0 items-center justify-center rounded-full text-white hover:bg-white/15'
const toolButton =
  'flex size-11 items-center justify-center rounded-full bg-white/12 text-white hover:bg-white/20 disabled:opacity-40'
const chip =
  'inline-flex h-9 items-center justify-center rounded-full bg-white/12 px-4 text-small font-semibold text-white hover:bg-white/20'
const panelBar = 'flex items-center justify-between gap-2 p-2'
const panelButton = 'h-10 rounded-full px-3 text-[15px] font-semibold hover:bg-white/10'
</script>

<template>
  <Teleport to="body">
    <div
      ref="root"
      role="dialog"
      aria-modal="true"
      aria-label="New story"
      tabindex="-1"
      class="fixed inset-0 z-50 flex flex-col bg-[#0b0b0c] text-white outline-none"
    >
      <header class="flex h-16 shrink-0 items-center gap-3 px-3 sm:px-6">
        <button type="button" aria-label="Close" :class="iconButton" :disabled="busy" @click="requestClose">
          <AppIcon name="close" :size="28" />
        </button>
        <h1 class="flex-1 text-center text-[17px] font-semibold">
          {{ composer.sharedPostId.value ? 'Add to your story' : 'New story' }}
        </h1>
        <button
          type="button"
          class="inline-flex h-10 min-w-[92px] items-center justify-center rounded-full bg-white px-5 text-[15px] font-semibold text-black disabled:opacity-40"
          :disabled="!ready || busy || !!panel"
          :aria-busy="busy"
          @click="share"
        >
          {{ busy ? 'Sharing' : 'Share' }}
        </button>
      </header>

      <div ref="area" class="relative flex min-h-0 flex-1 items-center justify-center gap-2 px-3">
        <div
          class="relative overflow-hidden rounded-xl bg-[#1c1c1e]"
          :style="{ width: `${size.width}px`, height: `${size.height}px` }"
          @dragover.prevent="dragOver = true"
          @dragleave="dragOver = false"
          @drop.prevent="onDrop"
        >
          <canvas
            v-show="ready"
            ref="canvas"
            tabindex="0"
            role="img"
            :aria-label="stageLabel"
            aria-describedby="story-stage-help"
            class="block size-full cursor-grab touch-none outline-none focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white active:cursor-grabbing"
            @pointerdown="onPointerDown"
            @pointermove="onPointerMove"
            @pointerup="onPointerUp"
            @pointercancel="onPointerUp"
            @wheel.prevent="onWheel"
            @keydown="onStageKeydown"
          />
          <p id="story-stage-help" class="sr-only">
            Drag to move the photo or a sticker. Use the arrow keys to move, plus and minus to resize, 0 to straighten,
            and Delete to remove the selected sticker.
          </p>

          <div
            v-if="!ready && composer.sharedPostId.value"
            class="absolute inset-0 flex flex-col items-center justify-center gap-4 p-8 text-center"
            data-share-state
          >
            <template v-if="shareFailed">
              <span class="flex size-16 items-center justify-center rounded-full bg-white/10">
                <AppIcon name="alert-circle-outline" :size="30" />
              </span>
              <p class="max-w-[260px] text-[17px] font-semibold">{{ notice }}</p>
              <button
                type="button"
                class="inline-flex h-11 items-center justify-center rounded-full bg-white px-6 text-[15px] font-semibold text-black"
                @click="composer.close()"
              >
                Close
              </button>
            </template>
            <p v-else role="status" class="text-small text-white/70">
              {{ loadingShare ? 'Loading the post' : 'Getting ready' }}
            </p>
          </div>

          <div
            v-else-if="!ready"
            class="absolute inset-0 flex flex-col items-center justify-center gap-4 p-8 text-center"
            :class="dragOver ? 'bg-white/10' : ''"
          >
            <span class="flex size-16 items-center justify-center rounded-full bg-white/10">
              <AppIcon name="image-outline" :size="30" />
            </span>
            <p class="text-[19px] font-semibold">Add a photo</p>
            <p class="max-w-[260px] text-small text-white/70">
              Drag a photo here or choose one. Stories disappear after 24 hours.
            </p>
            <button
              type="button"
              class="inline-flex h-11 items-center justify-center rounded-full bg-white px-6 text-[15px] font-semibold text-black disabled:opacity-60"
              :disabled="opening"
              @click="pickFile"
            >
              {{ opening ? 'Opening' : 'Choose a photo' }}
            </button>
          </div>

          <form
            v-if="panel === 'text'"
            aria-label="Story text"
            class="absolute inset-0 z-10 flex flex-col bg-black/80 backdrop-blur-sm"
            @submit.prevent="saveText"
          >
            <div :class="panelBar">
              <button type="button" :class="panelButton" @click="closePanel">Cancel</button>
              <span class="text-[15px] font-semibold">{{ editingId ? 'Edit text' : 'Add text' }}</span>
              <button type="submit" :class="panelButton">Done</button>
            </div>
            <label for="story-text" class="sr-only">Text</label>
            <textarea
              id="story-text"
              ref="textField"
              v-model="draftText"
              :maxlength="MAX_TEXT_LENGTH"
              rows="4"
              placeholder="Type something"
              :aria-invalid="fieldError ? 'true' : undefined"
              aria-describedby="story-text-meta"
              class="mx-4 min-h-0 flex-1 resize-none bg-transparent text-center text-[26px] leading-tight font-semibold outline-none placeholder:text-white/50"
              @keydown.meta.enter.prevent="saveText"
              @keydown.ctrl.enter.prevent="saveText"
            />
            <p id="story-text-meta" class="flex items-start justify-between gap-3 px-4 pt-2 pb-4 text-caption">
              <span :class="fieldError ? 'text-[#ff8a80]' : 'text-white/60'">
                {{ fieldError || 'Letters A to Z, numbers, punctuation and emoji.' }}
              </span>
              <span class="shrink-0 text-white/60 tabular-nums">{{ draftText.length }} / {{ MAX_TEXT_LENGTH }}</span>
            </p>
          </form>

          <form
            v-if="panel === 'hashtag'"
            aria-label="Story hashtag"
            class="absolute inset-0 z-10 flex flex-col bg-black/80 backdrop-blur-sm"
            @submit.prevent="saveHashtag"
          >
            <div :class="panelBar">
              <button type="button" :class="panelButton" @click="closePanel">Cancel</button>
              <span class="text-[15px] font-semibold">Add a hashtag</span>
              <button type="submit" :class="panelButton">Done</button>
            </div>
            <div class="flex flex-1 flex-col items-center justify-center gap-3 px-5">
              <label class="flex h-14 w-full items-center rounded-full bg-white px-5 text-[#0A84FF]">
                <span aria-hidden="true" class="text-[22px] font-bold">#</span>
                <span class="sr-only">Hashtag</span>
                <input
                  ref="tagField"
                  v-model="draftTag"
                  maxlength="30"
                  autocomplete="off"
                  autocapitalize="off"
                  spellcheck="false"
                  placeholder="hashtag"
                  :aria-invalid="fieldError ? 'true' : undefined"
                  aria-describedby="story-tag-help"
                  class="h-full min-w-0 flex-1 bg-transparent pl-1 text-[22px] font-bold outline-none placeholder:text-[#0A84FF]/40"
                />
              </label>
              <p
                id="story-tag-help"
                class="text-center text-caption"
                :class="fieldError ? 'text-[#ff8a80]' : 'text-white/60'"
              >
                {{ fieldError || 'Letters, numbers and underscores.' }}
              </p>
            </div>
          </form>

          <form
            v-if="panel === 'poll'"
            aria-label="Story poll"
            novalidate
            class="absolute inset-0 z-10 flex flex-col bg-black/85 backdrop-blur-sm"
            data-story-poll-panel
            @submit.prevent="savePoll"
          >
            <div :class="panelBar">
              <button type="button" :class="panelButton" @click="closePanel">Cancel</button>
              <span class="text-[15px] font-semibold">{{ poll ? 'Edit poll' : 'Add a poll' }}</span>
              <button type="submit" :class="panelButton">Done</button>
            </div>
            <div class="flex min-h-0 flex-1 flex-col gap-2 overflow-y-auto px-4 pb-4">
              <label for="story-poll-question" class="text-[11px] font-bold tracking-[0.04em] text-white/60">
                QUESTION
              </label>
              <input
                id="story-poll-question"
                ref="questionField"
                v-model="draftQuestion"
                :maxlength="MAX_POLL_QUESTION"
                autocomplete="off"
                placeholder="Ask a question"
                aria-describedby="story-poll-help"
                class="h-13 rounded-xl bg-white px-4 text-center text-[17px] font-extrabold text-black outline-none placeholder:text-black/35"
                @input="fieldError = ''"
              />
              <span id="story-poll-options-label" class="mt-2 text-[11px] font-bold tracking-[0.04em] text-white/60">
                OPTIONS
              </span>
              <div role="group" aria-labelledby="story-poll-options-label" class="flex flex-col gap-2">
                <div
                  v-for="(_, index) in draftOptions"
                  :key="index"
                  class="flex h-11 items-center gap-1 rounded-xl bg-white/12 pr-1 pl-3"
                >
                  <input
                    v-model="draftOptions[index]"
                    :maxlength="MAX_POLL_OPTION"
                    autocomplete="off"
                    :placeholder="`Option ${index + 1}`"
                    :aria-label="`Option ${index + 1}`"
                    class="h-full min-w-0 flex-1 bg-transparent text-[15px] outline-none placeholder:text-white/45"
                    @input="fieldError = ''"
                  />
                  <button
                    v-if="draftOptions.length > MIN_POLL_OPTIONS"
                    type="button"
                    :aria-label="`Remove option ${index + 1}`"
                    class="flex size-9 shrink-0 items-center justify-center rounded-full text-white/60 hover:bg-white/10 hover:text-white"
                    @click="removeOption(index)"
                  >
                    <AppIcon name="close-circle" :size="18" />
                  </button>
                </div>
                <button
                  v-if="draftOptions.length < MAX_POLL_OPTIONS"
                  type="button"
                  class="flex h-10 items-center justify-center gap-1.5 rounded-xl border-[1.5px] border-dashed border-white/35 text-[14px] font-semibold text-white/80 hover:bg-white/5"
                  @click="addOption"
                >
                  <AppIcon name="add" :size="18" />
                  Add option
                </button>
              </div>
              <p
                id="story-poll-help"
                class="mt-1 text-caption"
                :class="fieldError ? 'text-[#ff8a80]' : 'text-white/60'"
              >
                {{ fieldError || 'Viewers see the results after they vote. Only you see who picked what.' }}
              </p>
            </div>
          </form>

          <form
            v-if="panel === 'link'"
            aria-label="Story link"
            novalidate
            class="absolute inset-0 z-10 flex flex-col bg-black/80 backdrop-blur-sm"
            data-story-link-panel
            @submit.prevent="saveLink"
          >
            <div :class="panelBar">
              <button type="button" :class="panelButton" @click="closePanel">Cancel</button>
              <span class="text-[15px] font-semibold">Add a link</span>
              <button v-if="linkUnlocked" type="submit" :class="panelButton">Done</button>
              <span v-else class="w-[72px]" aria-hidden="true" />
            </div>
            <div v-if="linkUnlocked" class="flex flex-1 flex-col items-center justify-center gap-3 px-5">
              <label class="flex h-14 w-full items-center gap-2 rounded-full bg-white px-5 text-black">
                <AppIcon name="link-outline" :size="22" />
                <span class="sr-only">Link</span>
                <input
                  ref="linkField"
                  v-model="draftLink"
                  type="url"
                  inputmode="url"
                  :maxlength="MAX_LINK_LENGTH"
                  autocomplete="off"
                  autocapitalize="off"
                  spellcheck="false"
                  placeholder="https://"
                  :aria-invalid="fieldError ? 'true' : undefined"
                  aria-describedby="story-link-help"
                  class="h-full min-w-0 flex-1 bg-transparent text-[17px] font-semibold outline-none placeholder:text-black/35"
                  @input="fieldError = ''"
                />
              </label>
              <p
                id="story-link-help"
                class="text-center text-caption"
                :class="fieldError ? 'text-[#ff8a80]' : 'text-white/60'"
              >
                {{ fieldError || 'People tap the sticker to open the link. Only https:// links.' }}
              </p>
            </div>
            <div
              v-else
              class="flex flex-1 flex-col items-center justify-center gap-3 px-6 text-center"
              data-story-link-locked
            >
              <span class="flex size-14 items-center justify-center rounded-full bg-white/10">
                <AppIcon name="lock-closed-outline" :size="26" />
              </span>
              <p class="text-[17px] font-semibold">Links unlock at {{ linkThreshold }} followers</p>
              <p class="max-w-[260px] text-small text-white/70">
                <template v-if="!followersHidden">You have {{ followers.toLocaleString() }}.</template>
                Until then you can add text, mentions and hashtags.
              </p>
              <button
                ref="lockedButton"
                type="button"
                class="mt-2 inline-flex h-11 items-center rounded-full bg-white px-6 text-[15px] font-semibold text-black"
                @click="closePanel"
              >
                OK
              </button>
            </div>
          </form>

          <div
            v-if="panel === 'mention'"
            role="group"
            aria-label="Mention someone"
            class="absolute inset-0 z-10 flex flex-col bg-black/85 backdrop-blur-sm"
          >
            <div :class="panelBar">
              <button type="button" :class="panelButton" @click="closePanel">Cancel</button>
              <span class="text-[15px] font-semibold">Mention someone</span>
              <span class="w-[72px]" aria-hidden="true" />
            </div>
            <div class="px-4">
              <input
                ref="mentionField"
                v-model="mentionInput"
                type="search"
                autocomplete="off"
                autocapitalize="off"
                spellcheck="false"
                placeholder="Search followers"
                aria-label="Search followers"
                class="h-11 w-full rounded-full bg-white/15 px-4 text-[15px] outline-none placeholder:text-white/60 focus-visible:bg-white/20 [&::-webkit-search-cancel-button]:hidden"
              />
              <p class="px-1 pt-2 text-caption text-white/60">
                You can mention people on {{ appConfig.name }} who follow you.
              </p>
            </div>
            <ul v-if="results.length" aria-label="Followers" class="mt-2 min-h-0 flex-1 overflow-y-auto px-2 pb-3">
              <li v-for="account in results" :key="account.id">
                <button
                  type="button"
                  class="flex w-full items-center gap-3 rounded-xl px-3 py-2 text-left hover:bg-white/10"
                  @click="addMention(account)"
                >
                  <Avatar :src="account.avatar" :name="account.username" :size="36" />
                  <span class="flex min-w-0 flex-col">
                    <span class="truncate text-[15px] font-semibold">{{ account.acct }}</span>
                    <span v-if="account.display_name" class="truncate text-small text-white/60">
                      <EmojiText :text="account.display_name" :emojis="account.emojis" />
                    </span>
                  </span>
                </button>
              </li>
            </ul>
            <p v-else-if="mentionTerm && mentions.isFetching.value" class="px-5 pt-4 text-small text-white/60">
              Searching.
            </p>
            <p v-else-if="mentionTerm && mentions.isError.value" class="px-5 pt-4 text-small text-white/60">
              Search did not load. Try again.
            </p>
            <p v-else-if="mentionTerm" class="px-5 pt-4 text-small text-white/60">No followers match that name.</p>
          </div>
        </div>
        <div class="w-11 shrink-0" :style="{ height: `${size.height}px` }" data-story-tools>
          <div
            v-if="ready && !panel"
            role="toolbar"
            aria-label="Add to your story"
            aria-orientation="vertical"
            class="flex flex-col gap-2"
          >
            <button
              type="button"
              :class="toolButton"
              :disabled="full"
              aria-label="Add text"
              :title="full ? `Up to ${MAX_STICKERS} stickers` : 'Add text'"
              @click="openText()"
            >
              <span aria-hidden="true" class="text-[17px] font-bold">Aa</span>
            </button>
            <button
              type="button"
              :class="toolButton"
              :disabled="full"
              aria-label="Mention someone"
              :title="full ? `Up to ${MAX_STICKERS} stickers` : 'Mention someone'"
              @click="openPanel('mention')"
            >
              <span aria-hidden="true" class="text-[19px] font-bold">@</span>
            </button>
            <button
              type="button"
              :class="toolButton"
              :disabled="full"
              aria-label="Add a hashtag"
              :title="full ? `Up to ${MAX_STICKERS} stickers` : 'Add a hashtag'"
              @click="openPanel('hashtag')"
            >
              <span aria-hidden="true" class="text-[19px] font-bold">#</span>
            </button>
            <button
              type="button"
              :class="[toolButton, 'relative']"
              :disabled="full"
              :aria-label="linkUnlocked ? 'Add a link' : `Add a link, unlocks at ${linkThreshold} followers`"
              :title="
                full
                  ? `Up to ${MAX_STICKERS} stickers`
                  : linkUnlocked
                    ? 'Add a link'
                    : `Links unlock at ${linkThreshold} followers`
              "
              data-story-link-tool
              @click="openPanel('link')"
            >
              <AppIcon name="link-outline" :size="22" />
              <span
                v-if="!linkUnlocked"
                aria-hidden="true"
                class="absolute -right-0.5 -bottom-0.5 flex size-[18px] items-center justify-center rounded-full bg-white text-black"
              >
                <AppIcon name="lock-closed-outline" :size="11" />
              </span>
            </button>
            <button
              type="button"
              :class="toolButton"
              :aria-label="poll ? 'Edit poll' : 'Add a poll'"
              :title="poll ? 'Edit poll' : 'Add a poll'"
              data-story-poll-tool
              @click="openPoll"
            >
              <AppIcon name="stats-chart-outline" :size="20" />
            </button>
            <button
              v-if="!card"
              type="button"
              :class="toolButton"
              aria-label="Replace photo"
              title="Replace photo"
              @click="pickFile"
            >
              <AppIcon name="image-outline" :size="21" />
            </button>
          </div>
        </div>
      </div>

      <footer
        class="flex min-h-[148px] shrink-0 flex-col items-center justify-center gap-3 px-4 pt-3 pb-[max(1rem,env(safe-area-inset-bottom))]"
      >
        <p
          v-if="notice && !shareFailed"
          role="alert"
          class="max-w-[480px] text-center text-small font-medium text-[#ff8a80]"
        >
          {{ notice }}
        </p>

        <div
          v-if="poll && selectedId === 'poll' && !panel"
          class="flex w-full max-w-[520px] flex-col gap-3"
          data-poll-controls
        >
          <div class="flex items-center gap-4">
            <label class="flex flex-1 items-center gap-2 text-small text-white/70">
              Size
              <input
                type="range"
                :min="MIN_POLL_SCALE"
                :max="MAX_POLL_SCALE"
                step="0.01"
                :value="poll.scale"
                class="min-w-0 flex-1 accent-white"
                @input="updatePoll({ scale: Number(($event.target as HTMLInputElement).value) })"
              />
            </label>
            <label class="flex flex-1 items-center gap-2 text-small text-white/70">
              Angle
              <input
                type="range"
                min="-180"
                max="180"
                step="1"
                :value="poll.rotation"
                class="min-w-0 flex-1 accent-white"
                @input="updatePoll({ rotation: snapAngle(Number(($event.target as HTMLInputElement).value)) })"
              />
            </label>
          </div>
          <div class="flex flex-wrap items-center justify-center gap-2">
            <button type="button" :class="chip" @click="openPoll">Edit poll</button>
            <button v-if="poll.rotation !== 0" type="button" :class="chip" data-straighten @click="straighten">
              Straighten
            </button>
            <button type="button" :class="[chip, 'text-[#ff8a80]']" @click="removePoll">Remove</button>
            <button type="button" :class="chip" @click="selectedId = null">Done</button>
          </div>
          <p class="text-center text-caption text-white/60">One poll per story. Votes close when it expires.</p>
        </div>

        <div v-else-if="selected && !panel" class="flex w-full max-w-[520px] flex-col gap-3">
          <div
            role="radiogroup"
            aria-label="Text color"
            class="flex [scrollbar-width:none] justify-center-safe gap-2.5 overflow-x-auto overscroll-x-contain p-1 [&::-webkit-scrollbar]:hidden"
            data-text-colors
          >
            <label
              class="relative size-7 shrink-0 cursor-pointer rounded-full border border-white/30 ring-2 ring-offset-2 ring-offset-[#0b0b0c] focus-within:ring-white/70"
              :class="customText ? 'ring-white' : 'ring-transparent'"
              :style="{ background: customText ? selected.color : RAINBOW }"
              data-custom-text-color
            >
              <input
                type="color"
                aria-label="Custom text color"
                class="absolute inset-0 size-full cursor-pointer opacity-0"
                :value="pickerValue(selected.color)"
                @input="pickColor('color', ($event.target as HTMLInputElement).value)"
                @change="pickColor('color', ($event.target as HTMLInputElement).value, true)"
              />
            </label>
            <button
              v-for="color in textColors"
              :key="color.value"
              type="button"
              role="radio"
              :aria-checked="selected.color === color.value"
              :aria-label="color.label"
              class="size-7 shrink-0 rounded-full border border-white/30 ring-2 ring-offset-2 ring-offset-[#0b0b0c]"
              :class="selected.color === color.value ? 'ring-white' : 'ring-transparent'"
              :style="{ backgroundColor: color.value }"
              @click="pickColor('color', color.value)"
            />
          </div>
          <div
            role="radiogroup"
            aria-label="Background"
            class="flex [scrollbar-width:none] items-center justify-center-safe gap-2.5 overflow-x-auto overscroll-x-contain p-1 [&::-webkit-scrollbar]:hidden"
            data-background-colors
          >
            <label
              class="relative size-7 shrink-0 cursor-pointer rounded-md border border-white/30 ring-2 ring-offset-2 ring-offset-[#0b0b0c] focus-within:ring-white/70"
              :class="customBackground ? 'ring-white' : 'ring-transparent'"
              :style="{ background: customBackground ? selected.background : RAINBOW }"
              data-custom-background-color
            >
              <input
                type="color"
                aria-label="Custom background color"
                class="absolute inset-0 size-full cursor-pointer opacity-0"
                :value="pickerValue(selected.background)"
                @input="pickColor('background', ($event.target as HTMLInputElement).value)"
                @change="pickColor('background', ($event.target as HTMLInputElement).value, true)"
              />
            </label>
            <button
              v-for="option in backgroundColors"
              :key="option.value"
              type="button"
              role="radio"
              :aria-checked="selected.background === option.value"
              :aria-label="option.label"
              class="size-7 shrink-0 rounded-md border border-white/30 ring-2 ring-offset-2 ring-offset-[#0b0b0c]"
              :class="selected.background === option.value ? 'ring-white' : 'ring-transparent'"
              :style="{
                background:
                  option.value === 'transparent'
                    ? 'linear-gradient(135deg, transparent 44%, #FF453A 44%, #FF453A 56%, transparent 56%)'
                    : option.value,
              }"
              @click="update({ background: option.value })"
            />
          </div>
          <div class="flex items-center gap-4">
            <label class="flex flex-1 items-center gap-2 text-small text-white/70">
              Size
              <input
                type="range"
                :min="MIN_STICKER_SCALE"
                :max="MAX_STICKER_SCALE"
                step="0.01"
                :value="selected.scale"
                class="min-w-0 flex-1 accent-white"
                @input="update({ scale: Number(($event.target as HTMLInputElement).value) })"
              />
            </label>
            <label class="flex flex-1 items-center gap-2 text-small text-white/70">
              Angle
              <input
                type="range"
                min="-180"
                max="180"
                step="1"
                :value="selected.rotation"
                class="min-w-0 flex-1 accent-white"
                @input="update({ rotation: snapAngle(Number(($event.target as HTMLInputElement).value)) })"
              />
            </label>
          </div>
          <div class="flex flex-wrap items-center justify-center gap-2">
            <button
              type="button"
              :class="chip"
              :aria-label="`Font: ${STICKER_FONTS[selected.font].label}, change`"
              @click="cycleFont"
            >
              {{ STICKER_FONTS[selected.font].label }}
            </button>
            <button v-if="selected.type === 'text'" type="button" :class="chip" @click="openText(selected)">
              Edit
            </button>
            <button v-if="selected.rotation !== 0" type="button" :class="chip" data-straighten @click="straighten">
              Straighten
            </button>
            <button type="button" :class="[chip, 'text-[#ff8a80]']" @click="removeSelected">Remove</button>
            <button type="button" :class="chip" @click="selectedId = null">Done</button>
          </div>
        </div>

        <div v-else-if="card && !panel" class="flex w-full max-w-[520px] flex-col gap-3" data-card-controls>
          <label class="flex items-center gap-3 text-small text-white/70">
            Size
            <input
              v-model.number="cardPos.scale"
              type="range"
              :min="MIN_CARD_SCALE"
              :max="MAX_CARD_SCALE"
              step="0.01"
              class="min-w-0 flex-1 accent-white"
            />
          </label>
          <div class="flex flex-wrap items-center justify-center gap-2.5">
            <span id="story-backdrop-label" class="text-small text-white/70">Background</span>
            <div role="radiogroup" aria-labelledby="story-backdrop-label" class="flex gap-2.5">
              <button
                v-for="option in CARD_BACKDROPS"
                :key="option.key"
                type="button"
                role="radio"
                :aria-checked="backdropKey === option.key"
                :aria-label="option.label"
                class="size-7 shrink-0 rounded-full border border-white/30 ring-2 ring-offset-2 ring-offset-[#0b0b0c]"
                :class="backdropKey === option.key ? 'ring-white' : 'ring-transparent'"
                :style="{ background: backdropStyle(option.colors) }"
                @click="backdropKey = option.key"
              />
            </div>
          </div>
          <div
            v-if="stickers.length || poll"
            role="group"
            aria-label="Stickers"
            class="flex flex-wrap justify-center gap-2"
          >
            <button v-if="poll" type="button" :class="[chip, 'max-w-[160px]']" @click="selectedId = 'poll'">
              <span class="truncate">Poll</span>
            </button>
            <button
              v-for="sticker in stickers"
              :key="sticker.id"
              type="button"
              :class="[chip, 'max-w-[160px]']"
              @click="selectedId = sticker.id"
            >
              <span class="truncate">{{ stickerLabel(sticker) }}</span>
            </button>
          </div>
          <p class="text-center text-caption text-white/60">
            Drag the post to move it. Pinch, scroll or use the slider to resize it.
          </p>
        </div>

        <div v-else-if="source && !panel" class="flex w-full max-w-[520px] flex-col gap-3">
          <label class="flex items-center gap-3 text-small text-white/70">
            Zoom
            <input
              v-model.number="photo.zoom"
              type="range"
              :min="minZoom"
              :max="MAX_PHOTO_ZOOM"
              step="0.01"
              class="min-w-0 flex-1 accent-white"
            />
          </label>
          <div class="flex flex-wrap items-center justify-center gap-2.5">
            <span id="story-background-label" class="text-small text-white/70">Background</span>
            <div role="radiogroup" aria-labelledby="story-background-label" class="flex gap-2.5">
              <button
                v-for="option in PHOTO_BACKGROUNDS"
                :key="option.value"
                type="button"
                role="radio"
                :aria-checked="background === option.value"
                :aria-label="option.label"
                class="size-7 shrink-0 rounded-full border border-white/30 ring-2 ring-offset-2 ring-offset-[#0b0b0c]"
                :class="background === option.value ? 'ring-white' : 'ring-transparent'"
                :style="{ backgroundColor: option.value }"
                @click="background = option.value"
              />
            </div>
            <button type="button" :class="chip" @click="resetPhoto">Reset</button>
          </div>
          <div
            v-if="stickers.length || poll"
            role="group"
            aria-label="Stickers"
            class="flex flex-wrap justify-center gap-2"
          >
            <button v-if="poll" type="button" :class="[chip, 'max-w-[160px]']" @click="selectedId = 'poll'">
              <span class="truncate">Poll</span>
            </button>
            <button
              v-for="sticker in stickers"
              :key="sticker.id"
              type="button"
              :class="[chip, 'max-w-[160px]']"
              @click="selectedId = sticker.id"
            >
              <span class="truncate">{{ stickerLabel(sticker) }}</span>
            </button>
          </div>
          <p class="text-center text-caption text-white/60">
            Drag the photo to move it. Add up to {{ MAX_STICKERS }} stickers.
          </p>
        </div>
      </footer>

      <input ref="fileInput" type="file" :accept="ACCEPTED.join(',')" class="hidden" @change="onFileChange" />

      <div
        v-if="panel === 'discard'"
        class="absolute inset-0 z-20 flex items-center justify-center bg-black/70 p-6"
        @click.self="closePanel"
      >
        <div
          role="alertdialog"
          aria-modal="true"
          aria-labelledby="story-discard-title"
          aria-describedby="story-discard-body"
          class="flex w-full max-w-[340px] flex-col gap-2 rounded-2xl bg-[#1c1c1e] p-6 text-center"
        >
          <h2 id="story-discard-title" class="text-[19px] font-semibold">Discard this story?</h2>
          <p id="story-discard-body" class="text-small text-white/70">Your photo and stickers will not be saved.</p>
          <button
            ref="discardButton"
            type="button"
            class="mt-3 h-11 rounded-full bg-[#ff453a] text-[15px] font-semibold text-white"
            @click="composer.close()"
          >
            Discard
          </button>
          <button
            type="button"
            class="h-11 rounded-full text-[15px] font-semibold hover:bg-white/10"
            @click="closePanel"
          >
            Keep editing
          </button>
        </div>
      </div>
    </div>
  </Teleport>
</template>
