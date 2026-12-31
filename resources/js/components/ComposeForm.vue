<script setup lang="ts">
import { useQuery } from '@tanstack/vue-query'
import { computed, ref, shallowRef, watch } from 'vue'
import { useRouter } from 'vue-router'
import { VISIBILITIES } from '@/api/compose'
import { keys } from '@/api/keys'
import { fetchQuoteApproval } from '@/api/statuses'
import ComposeDetails from '@/components/ComposeDetails.vue'
import ComposeDropzone from '@/components/ComposeDropzone.vue'
import ComposeMedia from '@/components/ComposeMedia.vue'
import IconButton from '@/components/IconButton.vue'
import { altHint, missingAlt, useAltRequired } from '@/composables/useAltRequired'
import { useCompose } from '@/composables/useCompose'
import { describeDrop, dropDrag, unpostable, useDropOwner } from '@/composables/useFileDrop'
import { usePasteAnywhere } from '@/composables/usePasteAnywhere'
import { useSession } from '@/composables/useSession'
import { useSiteConfig } from '@/composables/useSiteConfig'
import { useToast } from '@/composables/useToast'
import { appConfig } from '@/lib/config'
import { getErrorMessage } from '@/lib/http'
import type { SharedPayload } from '@/lib/shareTarget'
import { uploadableTypes } from '@/lib/videoTools'
import type { Status } from '@/types/pixelfed'
import { quoteHint } from '@/utils/quotes'
import { SPOILER_LIMIT } from '@/utils/statuses'

const props = withDefaults(
  defineProps<{
    variant?: 'modal' | 'page'
    incoming?: SharedPayload | null
  }>(),
  {
    variant: 'modal',
    incoming: null,
  },
)

const emit = defineEmits<{
  close: []
  done: [status: Status]
}>()

const router = useRouter()
const toast = useToast()
const { user } = useSession()
const { limits, isLoading: configLoading } = useSiteConfig()
const { items, draft, notice, isEmpty, isUploading, isOptimizing, hasFailed, addFiles, reset, publish } = useCompose()
const altRequired = useAltRequired()
const photoCount = computed(() => items.value.filter((item) => item.kind === 'image').length)
const altMissing = computed(() =>
  missingAlt(
    altRequired.value,
    items.value.map((item) => ({ alt: item.alt, photo: item.kind === 'image' })),
  ),
)

const isModal = computed(() => props.variant === 'modal')
const quoting = computed(() => !!draft.quote)
const hasWords = computed(() => draft.caption.trim().length > 0)
const quoteApproval = useQuery({
  queryKey: computed(() => keys.quoteApproval(draft.quote?.id ?? '')),
  queryFn: () => fetchQuoteApproval(draft.quote?.id ?? ''),
  enabled: quoting,
  staleTime: 60_000,
})
const quoteBlocked = computed(() =>
  quoting.value && quoteApproval.data.value?.current_user === 'denied'
    ? quoteHint(quoteApproval.data.value, draft.quote?.account.acct ?? '')
    : '',
)
const accept = computed(() => uploadableTypes(limits.value.mimeTypes))
const audience = computed(() => {
  if (draft.visibility === 'circle') {
    return draft.circle?.name ?? 'a circle'
  }
  const label = VISIBILITIES.find((option) => option.value === draft.visibility)?.label ?? ''
  return draft.localOnly || draft.quote?.local_only ? `${label} on ${appConfig.domain}` : label
})
const circleMissing = computed(
  () =>
    !draft.circle &&
    (draft.visibility === 'circle' ||
      (draft.protectComments && draft.visibility !== 'private' && draft.commentPolicy === 'circle')),
)
const tooLong = computed(
  () => draft.caption.length > limits.value.captionLength || (draft.sensitive && draft.spoiler.length > SPOILER_LIMIT),
)
const canShare = computed(
  () =>
    (!isEmpty.value || (quoting.value && hasWords.value)) &&
    !isUploading.value &&
    !hasFailed.value &&
    !tooLong.value &&
    !quoteBlocked.value &&
    !circleMissing.value &&
    altMissing.value === 0 &&
    !publish.isPending.value,
)
const failure = computed(() => (publish.isError.value ? getErrorMessage(publish.error.value) : ''))
const status = computed(() => {
  if (isOptimizing.value) {
    const kinds = new Set(
      items.value.filter((item) => item.state === 'checking' || item.state === 'optimizing').map((item) => item.kind),
    )
    return kinds.size > 1 ? 'Optimizing' : kinds.has('image') ? 'Optimizing photo' : 'Optimizing video'
  }
  if (isUploading.value) {
    return 'Uploading'
  }
  if (hasFailed.value) {
    const problems = items.value.map((item) => (item.state === 'error' ? item.video?.problem : null))
    if (problems.includes('too-long')) {
      return 'Trim or remove the video to share.'
    }
    if (problems.includes('unsupported')) {
      return 'Remove the video to share.'
    }
    if (items.value.some((item) => item.state === 'error' && item.photo && item.failedAt === 'prepare')) {
      return 'Remove the photo that couldn’t be optimized to share.'
    }
    return 'Remove or retry the failed upload to share.'
  }
  if (altMissing.value) {
    return altHint(altMissing.value, photoCount.value, 'share')
  }
  return `Posting to ${audience.value} as ${user.value?.username ?? ''}`
})

function onFiles(files: File[]) {
  addFiles(files, limits.value.albumLimit, limits.value.mimeTypes, limits.value.maxUploadBytes, limits.value.videoLimit)
}

const applied = shallowRef<SharedPayload | null>(null)

watch(
  () => [props.incoming, configLoading.value] as const,
  ([incoming, loading]) => {
    if (!incoming || loading || applied.value === incoming) {
      return
    }
    applied.value = incoming
    if (incoming.files.length) {
      onFiles(incoming.files)
    }
    if (incoming.text && !draft.caption.trim()) {
      draft.caption = incoming.text.slice(0, limits.value.captionLength)
    }
  },
  { immediate: true },
)

usePasteAnywhere(onFiles)

const root = ref<HTMLElement | null>(null)

useDropOwner(() => root.value, onFiles)

const dropHint = computed(() => {
  const drag = dropDrag.value
  if (drag?.kind !== 'owner') {
    return null
  }
  const limit = limits.value.albumLimit
  const room = Math.max(0, limit - items.value.length)
  if (unpostable(drag.summary)) {
    return { title: "This file can't be posted", detail: 'Use photos or videos.' }
  }
  if (room === 0) {
    return { title: 'Your post is full', detail: `A post holds up to ${limit}.` }
  }
  const incoming = drag.summary.photos + drag.summary.videos + drag.summary.unknown
  const adds = Math.min(room, incoming)
  return {
    title: `Drop to add ${describeDrop(drag.summary)}`,
    detail:
      adds < incoming
        ? `Only ${adds} more ${adds === 1 ? 'fits' : 'fit'}. A post holds up to ${limit}.`
        : `${items.value.length + adds} of ${limit} after this`,
  }
})

function share() {
  if (!canShare.value) {
    return
  }
  publish.mutate(undefined, {
    onSuccess: (created) => {
      emit('done', created)
      const username = created.account?.acct ?? user.value?.username
      toast.show({
        message: 'Your post is up',
        icon: 'checkmark-circle',
        action: username
          ? { label: 'View', run: () => router.push({ name: 'post', params: { username, id: created.id } }) }
          : undefined,
      })
    },
  })
}

function discard() {
  reset()
  publish.reset()
}

const primary =
  'inline-flex h-touch items-center justify-center rounded-full bg-primary text-[15px] font-semibold text-on-primary disabled:opacity-40'
const secondary =
  'inline-flex h-touch items-center justify-center rounded-full border-[1.5px] border-ink px-[18px] text-[15px] font-semibold'
</script>

<template>
  <div
    v-if="isModal"
    ref="root"
    class="relative flex max-h-full w-full flex-col overflow-hidden rounded-tile bg-surface"
  >
    <div
      v-if="dropHint && !(isEmpty && !quoting)"
      class="pointer-events-none absolute inset-3 z-10 flex flex-col items-center justify-center gap-1 rounded-2xl border-2 border-dashed border-accent bg-surface/90 p-6 text-center"
      data-compose-drop-hint
    >
      <p class="text-[17px] font-semibold">{{ dropHint.title }}</p>
      <p class="text-small text-mute">{{ dropHint.detail }}</p>
    </div>
    <header class="flex h-16 shrink-0 items-center justify-between border-b border-line pr-3 pl-7">
      <h2 class="font-display text-title-sm">{{ quoting ? 'Quote post' : 'New post' }}</h2>
      <IconButton icon="close" label="Close" @click="emit('close')" />
    </header>

    <div v-if="isEmpty && !quoting" class="flex flex-col gap-3 p-5">
      <ComposeDropzone :limit="limits.albumLimit" :video-limit="limits.videoLimit" :accept="accept" @files="onFiles" />
      <p v-if="notice" class="text-small text-mute" role="status">{{ notice }}</p>
    </div>

    <template v-else>
      <div class="flex min-h-0 flex-wrap overflow-y-auto">
        <div v-if="!isEmpty" class="flex min-w-0 flex-[1_1_480px] flex-col gap-3 p-5">
          <ComposeMedia :limit="limits.albumLimit" :accept="accept" variant="rail" @files="onFiles" />
          <p v-if="notice" class="text-small text-mute" role="status">{{ notice }}</p>
        </div>
        <div class="min-w-0 flex-[1_1_360px] border-line px-7 pt-5" :class="isEmpty ? '' : 'lg:border-l'">
          <ComposeDetails
            :caption-limit="limits.captionLength"
            :alt-limit="limits.altTextLength"
            :accept="accept"
            :quote-blocked="quoteBlocked"
            @files="onFiles"
          />
          <p v-if="isEmpty && notice" class="pb-3 text-small text-mute" role="status">{{ notice }}</p>
        </div>
      </div>

      <footer class="flex shrink-0 flex-wrap items-center justify-end gap-x-4 gap-y-2 border-t border-line px-7 py-3.5">
        <button
          type="button"
          class="mr-auto min-h-touch text-small font-semibold text-mute hover:text-ink"
          @click="discard"
        >
          Discard
        </button>
        <span class="text-caption" :class="failure || hasFailed ? 'text-like' : 'text-mute'" role="status">
          {{ failure || status }}
        </span>
        <button type="button" :class="[primary, 'px-7']" :disabled="!canShare" @click="share">
          {{ publish.isPending.value ? 'Sharing' : 'Share' }}
        </button>
      </footer>
    </template>
  </div>

  <div v-else-if="isEmpty && !quoting" ref="root" class="mx-auto flex w-full max-w-[600px] flex-col gap-3">
    <ComposeDropzone :limit="limits.albumLimit" :video-limit="limits.videoLimit" :accept="accept" @files="onFiles" />
    <p v-if="notice" class="text-small text-mute" role="status">{{ notice }}</p>
  </div>

  <div
    v-else
    ref="root"
    class="relative flex w-full flex-wrap items-start gap-x-12 gap-y-8"
    :class="isEmpty ? 'mx-auto max-w-[600px]' : ''"
  >
    <div
      v-if="dropHint && !(isEmpty && !quoting)"
      class="pointer-events-none absolute -inset-3 z-10 flex flex-col items-center justify-center gap-1 rounded-2xl border-2 border-dashed border-accent bg-surface/90 p-6 text-center"
      data-compose-drop-hint
    >
      <p class="text-[17px] font-semibold">{{ dropHint.title }}</p>
      <p class="text-small text-mute">{{ dropHint.detail }}</p>
    </div>
    <div v-if="!isEmpty" class="flex min-w-0 flex-[1_1_420px] flex-col gap-3">
      <ComposeMedia :limit="limits.albumLimit" :accept="accept" variant="dock" @files="onFiles" />
      <p v-if="notice" class="text-small text-mute" role="status">{{ notice }}</p>
    </div>

    <div class="flex min-w-0 flex-[1_1_360px] flex-col">
      <ComposeDetails
        :caption-limit="limits.captionLength"
        :alt-limit="limits.altTextLength"
        :accept="accept"
        :quote-blocked="quoteBlocked"
        @files="onFiles"
      />
      <p v-if="isEmpty && notice" class="pb-3 text-small text-mute" role="status">{{ notice }}</p>
      <p
        class="border-t border-line pt-4 text-caption"
        :class="failure || hasFailed ? 'text-like' : 'text-mute'"
        role="status"
      >
        {{ failure || status }}
      </p>
      <div class="flex items-center justify-between gap-4 pt-4">
        <button type="button" :class="secondary" @click="discard">Discard</button>
        <button type="button" :class="[primary, 'px-8']" :disabled="!canShare" @click="share">
          {{ publish.isPending.value ? 'Sharing' : 'Share' }}
        </button>
      </div>
    </div>
  </div>
</template>
