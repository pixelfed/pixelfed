import { computed, nextTick, onBeforeUnmount, ref, shallowRef, toValue, watch, type MaybeRefOrGetter } from 'vue'
import type { Visibility } from '@/api/compose'
import { attachKlipy, type KlipyItem } from '@/api/klipy'
import { updateMediaDescription, uploadMedia } from '@/api/media'
import { useAltRequired } from '@/composables/useAltRequired'
import type { CommentThreads } from '@/composables/useCommentThreads'
import { useSession } from '@/composables/useSession'
import { useSiteConfig } from '@/composables/useSiteConfig'
import { useReply } from '@/composables/useStatus'
import { requireSignIn } from '@/lib/auth'
import { getErrorMessage } from '@/lib/http'
import type { MediaAttachment, Status } from '@/types/pixelfed'

const ORDER: Visibility[] = ['public', 'unlisted', 'private']

export interface ReplyAttachment {
  key: number
  file: File | null
  gif: KlipyItem | null
  preview: string
  media: MediaAttachment | null
  progress: number
  failed: boolean
  alt: string
}

let attachmentKey = 0

function narrowest(a: Visibility, b: Visibility): Visibility {
  return ORDER.indexOf(a) >= ORDER.indexOf(b) ? a : b
}

export function useReplyForm(
  rootId: MaybeRefOrGetter<string>,
  threads: CommentThreads,
  disabled: MaybeRefOrGetter<boolean> = false,
  rootVisibility: MaybeRefOrGetter<string | undefined> = undefined,
  root: MaybeRefOrGetter<Status | undefined> = undefined,
) {
  const reply = useReply(rootId, () => toValue(root)?.video?.comments === 'approval')
  const { user } = useSession()
  const { limits } = useSiteConfig()

  const text = ref('')
  const target = ref<Status | null>(null)
  const input = ref<HTMLTextAreaElement | null>(null)
  const spoiler = ref<string | null>(null)
  const chosen = ref<Visibility | null>(null)
  const attachment = shallowRef<ReplyAttachment | null>(null)
  const uploadError = ref('')

  const ceiling = computed<Visibility>(() => {
    if (user.value?.locked) {
      return 'private'
    }
    const scope = toValue(rootVisibility)
    return scope === 'private' || scope === 'unlisted' ? scope : 'public'
  })
  const options = computed(() => ORDER.slice(ORDER.indexOf(ceiling.value)))
  const visibility = computed<Visibility>({
    get: () => narrowest(chosen.value ?? 'public', ceiling.value),
    set: (value) => {
      chosen.value = value
    },
  })

  const remaining = computed(() => limits.value.captionLength - text.value.length)
  const uploading = computed(() => !!attachment.value && !attachment.value.media && !attachment.value.failed)
  const error = computed(() => uploadError.value || (reply.error.value ? getErrorMessage(reply.error.value) : ''))
  const pending = computed(() => reply.isPending.value)
  const altRequired = useAltRequired()
  const needsAlt = computed(
    () => altRequired.value && !!attachment.value && !attachment.value.gif && !attachment.value.alt.trim(),
  )
  const canSubmit = computed(
    () =>
      (!!text.value.trim() || !!attachment.value?.media) &&
      remaining.value >= 0 &&
      !uploading.value &&
      !attachment.value?.failed &&
      !needsAlt.value &&
      !pending.value,
  )

  async function focus(comment: Status | null = null) {
    if (toValue(disabled)) {
      return
    }
    const replyTo = comment ?? toValue(root)
    if (!requireSignIn(replyTo ? { kind: 'reply', status: replyTo } : undefined)) {
      return
    }
    target.value = comment
    await nextTick()
    input.value?.focus()
  }

  function toggleWarning() {
    spoiler.value = spoiler.value === null ? '' : null
  }

  function removeAttachment() {
    if (attachment.value?.file) {
      URL.revokeObjectURL(attachment.value.preview)
    }
    attachment.value = null
    uploadError.value = ''
  }

  function patchAttachment(key: number, patch: Partial<ReplyAttachment>) {
    if (attachment.value?.key === key) {
      attachment.value = { ...attachment.value, ...patch }
    }
  }

  async function attach(file: File) {
    removeAttachment()
    const key = ++attachmentKey
    attachment.value = {
      key,
      file,
      gif: null,
      preview: URL.createObjectURL(file),
      media: null,
      progress: 0,
      failed: false,
      alt: '',
    }
    try {
      const media = await uploadMedia(file, (fraction) => patchAttachment(key, { progress: fraction }))
      patchAttachment(key, { media, progress: 1 })
    } catch (failure) {
      if (attachment.value?.key === key) {
        patchAttachment(key, { failed: true })
        uploadError.value = getErrorMessage(failure)
      }
    }
  }

  async function attachGif(gif: KlipyItem) {
    removeAttachment()
    const key = ++attachmentKey
    attachment.value = {
      key,
      file: null,
      gif,
      preview: gif.preview.url,
      media: null,
      progress: 0,
      failed: false,
      alt: gif.title,
    }
    try {
      const media = await attachKlipy(gif)
      patchAttachment(key, { media, progress: 1 })
    } catch (failure) {
      if (attachment.value?.key === key) {
        patchAttachment(key, { failed: true })
        uploadError.value = getErrorMessage(failure)
      }
    }
  }

  function setAlt(value: string) {
    if (attachment.value) {
      attachment.value = { ...attachment.value, alt: value }
    }
  }

  function reset() {
    text.value = ''
    target.value = null
    spoiler.value = null
    removeAttachment()
  }

  async function submit() {
    if (!canSubmit.value) {
      return
    }
    const root = toValue(rootId)
    const parentId = target.value?.id ?? root
    const media = attachment.value?.media ?? null
    const alt = attachment.value?.alt.trim() ?? ''
    const warning = spoiler.value?.trim() ?? ''

    if (media && alt && alt !== (media.description ?? '')) {
      await updateMediaDescription(media.id, alt).catch(() => null)
    }

    const result = await reply
      .mutateAsync({
        parentId,
        input: {
          status: text.value.trim(),
          visibility: visibility.value,
          ...(spoiler.value !== null ? { sensitive: true, spoiler_text: warning } : {}),
          ...(media ? { media_ids: [media.id] } : {}),
        },
      })
      .catch(() => null)

    if (result) {
      if (parentId !== root) {
        threads.open(parentId)
      } else {
        threads.rootReplies.value++
      }
      reset()
    }
  }

  watch(
    () => toValue(rootId),
    () => {
      reset()
      threads.clear()
    },
  )

  onBeforeUnmount(removeAttachment)

  return {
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
    focus,
    submit,
    toggleWarning,
    attach,
    attachGif,
    removeAttachment,
    setAlt,
  }
}

export type ReplyForm = ReturnType<typeof useReplyForm>
