<script setup lang="ts">
import { computed } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import RichText from '@/components/RichText.vue'
import { useGroup, useGroupDraftPreview } from '@/composables/useGroups'
import { useSession } from '@/composables/useSession'
import type { GroupDraftIssue } from '@/types/groups'
import { primaryButton, secondaryButton } from '@/utils/form'
import { pluralize } from '@/utils/format'
import {
  applyFix,
  fixLabel,
  issueLabel,
  issueMessage,
  markIssues,
  toUtf16,
  type GroupDraftKind,
} from '@/utils/groupDraft'

const props = withDefaults(
  defineProps<{
    groupId: string
    kind?: GroupDraftKind
    title?: string
    spoiler?: string | null
    photos?: { url: string; alt: string; video?: boolean }[]
    pollOptions?: string[]
    submitLabel?: string
    busyLabel?: string
    canSubmit?: boolean
    busy?: boolean
    failure?: string
  }>(),
  {
    kind: 'post',
    title: '',
    spoiler: null,
    photos: () => [],
    pollOptions: () => [],
    submitLabel: 'Post',
    busyLabel: 'Posting',
    canSubmit: true,
    busy: false,
    failure: '',
  },
)

const text = defineModel<string>('text', { required: true })

const emit = defineEmits<{
  close: []
  submit: []
  show: [start: number, end: number]
}>()

const { user } = useSession()
const group = useGroup(() => props.groupId)
const preview = useGroupDraftPreview(() => props.groupId, text)

const hasText = computed(() => text.value.trim() !== '')
const result = computed(() => (hasText.value ? (preview.data.value ?? null) : null))
const issues = computed(() => result.value?.issues ?? [])
const warnings = computed(() => issues.value.filter((issue) => issue.level === 'warning'))
const notes = computed(() => issues.value.filter((issue) => issue.level === 'info'))
const notified = computed(() => result.value?.notified ?? [])
const checking = computed(() => hasText.value && (preview.isPending.value || preview.isPlaceholderData.value))
const failed = computed(() => hasText.value && preview.isError.value && !result.value)
const html = computed(() => (result.value ? markIssues(result.value.content_html, issues.value) : null))
const heading = computed(() => props.title.trim())
const warning = computed(() => props.spoiler?.trim() ?? '')
const name = computed(() => user.value?.username ?? '')
const options = computed(() => props.pollOptions.map((option) => option.trim()).filter(Boolean))
const notifiedText = computed(() => {
  const names = notified.value.map((item) => `@${item.acct}`)
  if (names.length <= 2) {
    return `${names.join(' and ')} will be notified.`
  }
  return `${names.slice(0, 2).join(', ')} and ${pluralize(names.length - 2, 'other', 'others')} will be notified.`
})
const checksTitle = computed(() =>
  warnings.value.length
    ? pluralize(warnings.value.length, 'thing to check', 'things to check')
    : 'Formatting looks right',
)
const submitText = computed(() => {
  if (props.busy) {
    return props.busyLabel
  }
  return warnings.value.length ? `${props.submitLabel} anyway` : props.submitLabel
})

function show(issue: GroupDraftIssue) {
  emit('show', toUtf16(text.value, issue.start), toUtf16(text.value, issue.end))
}

function fix(issue: GroupDraftIssue) {
  if (issue.fix) {
    text.value = applyFix(text.value, issue.fix)
  }
}

function blockLinks(event: MouseEvent) {
  if (event.target instanceof Element && event.target.closest('a')) {
    event.preventDefault()
    event.stopPropagation()
  }
}
</script>

<template>
  <ModalShell
    label="Preview"
    padding="p-0 sm:p-6"
    panel="h-full w-full sm:h-auto sm:max-h-full sm:max-w-[600px]"
    @close="emit('close')"
  >
    <section
      class="flex h-full w-full flex-col overflow-hidden bg-surface sm:max-h-[calc(100dvh-3rem)] sm:rounded-tile"
      data-group-draft-preview
    >
      <header class="flex h-16 shrink-0 items-center gap-2 border-b border-line pr-5 pl-2.5">
        <IconButton icon="close" label="Close preview" @click="emit('close')" />
        <h2 class="min-w-0 flex-1 truncate font-display text-title-sm">Preview</h2>
        <span class="shrink-0 text-caption text-mute">
          How the {{ kind === 'comment' ? 'comment' : 'group' }} will look
        </span>
      </header>

      <div class="flex min-h-0 flex-1 flex-col gap-5 overflow-y-auto px-5 py-4">
        <div v-if="hasText" aria-live="polite">
          <p
            v-if="checking && !result"
            class="flex items-center gap-2.5 rounded-2xl bg-tile px-4 py-3 text-small text-ink-soft"
            data-group-draft-checking
          >
            <span class="size-4 shrink-0 rounded-full border-2 border-line border-t-ink motion-safe:animate-spin" />
            Checking the formatting
          </p>

          <div
            v-else-if="failed"
            class="flex items-center gap-3 rounded-2xl bg-tile px-4 py-3 text-small text-ink-soft"
            data-group-draft-failed
          >
            <AppIcon name="cloud-offline-outline" :size="18" class="shrink-0" />
            <span class="flex-1">Couldn’t check this draft. You can still {{ submitLabel.toLowerCase() }} it.</span>
            <button type="button" class="font-semibold text-accent" @click="preview.refetch()">Try again</button>
          </div>

          <section
            v-else-if="result"
            class="flex flex-col rounded-2xl px-4 pt-3 pb-1 ring-1 ring-line ring-inset"
            :class="checking ? 'opacity-60' : ''"
            :aria-busy="checking"
            aria-labelledby="group-draft-checks"
            data-group-draft-checks
          >
            <h3 id="group-draft-checks" class="flex items-center gap-2 pb-2 text-[14px] font-semibold">
              <AppIcon v-if="!warnings.length" name="checkmark-circle" :size="18" class="shrink-0 text-accent" />
              {{ checksTitle }}
            </h3>
            <ul class="flex flex-col">
              <li
                v-for="issue in [...warnings, ...notes]"
                :key="`${issue.kind}:${issue.start}`"
                class="flex items-start gap-2.5 border-t border-line py-2.5"
                :data-issue-kind="issue.kind"
              >
                <AppIcon
                  :name="issue.level === 'info' ? 'information-circle-outline' : 'alert-circle-outline'"
                  :size="17"
                  class="mt-px shrink-0"
                  :class="issue.level === 'info' ? 'text-mute' : 'text-like'"
                />
                <span class="min-w-0 flex-1 text-[13.5px] leading-[1.45] wrap-anywhere">
                  <code class="rounded-[5px] bg-tile px-1 py-px font-mono text-[12.5px]">{{ issueLabel(issue) }}</code>
                  {{ issueMessage(issue, kind) }}
                </span>
                <span class="flex shrink-0 items-center gap-3 pt-px">
                  <button
                    v-if="issue.fix"
                    type="button"
                    class="text-[13px] font-semibold text-accent hover:underline"
                    :disabled="checking"
                    data-issue-fix
                    @click="fix(issue)"
                  >
                    {{ fixLabel(issue) }}
                  </button>
                  <button
                    type="button"
                    class="text-[13px] font-semibold text-accent hover:underline"
                    :aria-label="`Show ${issueLabel(issue)} in the text`"
                    data-issue-show
                    @click="show(issue)"
                  >
                    Show
                  </button>
                </span>
              </li>
              <li
                v-if="notified.length"
                class="flex items-center gap-2.5 border-t border-line py-2.5 text-[13.5px] text-ink-soft"
                data-group-draft-notified
              >
                <AppIcon name="notifications-outline" :size="17" class="shrink-0" />
                <span>{{ notifiedText }}</span>
              </li>
            </ul>
          </section>
        </div>

        <article v-if="kind === 'post'" class="flex flex-col gap-3" data-group-draft-post @click.capture="blockLinks">
          <header class="flex items-center gap-3">
            <Avatar :src="user?.avatar" :name="name" :size="40" />
            <span class="flex min-w-0 flex-1 flex-col leading-[1.3]">
              <span class="truncate font-semibold">{{ name }}</span>
              <span class="truncate text-small text-mute">
                Now
                <template v-if="group.data.value">· {{ group.data.value.name }}</template>
              </span>
            </span>
          </header>
          <h3
            v-if="heading"
            class="font-display text-[20px] leading-[1.2] font-bold tracking-[-0.03em] text-pretty break-words"
            data-group-draft-title
          >
            {{ heading }}
          </h3>
          <RichText
            v-if="html !== null"
            :html="html"
            tag="div"
            blocks
            class="text-[15px] leading-[1.45]"
            data-group-draft-body
          />
          <span v-else-if="hasText && !failed" class="flex flex-col gap-2" aria-hidden="true">
            <span class="h-3.5 w-full rounded-full bg-tile" />
            <span class="h-3.5 w-4/5 rounded-full bg-tile" />
            <span class="h-3.5 w-2/3 rounded-full bg-tile" />
          </span>
          <RichText
            v-else-if="hasText"
            :text="text"
            tag="div"
            class="text-[15px] leading-[1.45]"
            data-group-draft-body
          />
          <ul v-if="options.length" class="flex flex-col gap-2" aria-label="Poll options" data-group-draft-poll>
            <li
              v-for="(option, index) in options"
              :key="index"
              class="flex min-h-11 items-center rounded-2xl px-4 text-[15px] ring-[1.5px] ring-line ring-inset"
            >
              {{ option }}
            </li>
          </ul>
          <div
            v-if="photos.length"
            class="grid gap-1 overflow-hidden rounded-2xl"
            :class="photos.length === 1 ? 'grid-cols-1' : 'grid-cols-2'"
            data-group-draft-photos
          >
            <template v-for="(photo, index) in photos.slice(0, 4)" :key="index">
              <video
                v-if="photo.video"
                :src="photo.url"
                :aria-label="photo.alt || 'Video'"
                muted
                playsinline
                preload="metadata"
                class="w-full bg-black object-cover"
                :class="photos.length === 1 ? 'max-h-[420px]' : 'aspect-square'"
              />
              <img
                v-else
                :src="photo.url"
                :alt="photo.alt"
                class="w-full bg-tile object-cover"
                :class="photos.length === 1 ? 'max-h-[420px]' : 'aspect-square'"
              />
            </template>
          </div>
        </article>

        <article v-else class="flex gap-2.5" data-group-draft-comment @click.capture="blockLinks">
          <Avatar :src="user?.avatar" :name="name" :size="32" />
          <span class="flex min-w-0 flex-1 flex-col gap-1.5">
            <span class="flex flex-col gap-0.5 rounded-[18px] bg-tile px-3.5 py-2.5">
              <span class="text-[14px] font-semibold">{{ name }}</span>
              <span v-if="warning" class="flex items-center gap-1.5 text-small font-semibold text-ink-soft">
                <AppIcon name="warning-outline" :size="14" class="shrink-0" />
                {{ warning }}
              </span>
              <RichText
                v-if="html !== null"
                :html="html"
                tag="div"
                blocks
                class="text-[15px] leading-[1.45]"
                data-group-draft-body
              />
              <span v-else-if="hasText && !failed" class="flex flex-col gap-2 py-1" aria-hidden="true">
                <span class="h-3.5 w-56 max-w-full rounded-full bg-screen" />
                <span class="h-3.5 w-40 max-w-full rounded-full bg-screen" />
              </span>
              <RichText
                v-else-if="hasText"
                :text="text"
                tag="div"
                class="text-[15px] leading-[1.45]"
                data-group-draft-body
              />
            </span>
            <img
              v-if="photos[0]"
              :src="photos[0].url"
              :alt="photos[0].alt"
              class="max-h-[240px] w-fit max-w-full rounded-2xl bg-tile object-cover"
            />
            <span class="pl-3.5 text-caption text-mute">Now</span>
          </span>
        </article>
      </div>

      <p
        v-if="failure"
        role="alert"
        class="shrink-0 border-t border-line px-5 pt-3 text-caption text-like"
        data-group-draft-failure
      >
        {{ failure }}
      </p>
      <footer
        class="flex shrink-0 gap-2.5 px-5 pt-3 pb-[max(0.75rem,env(safe-area-inset-bottom))]"
        :class="failure ? '' : 'border-t border-line'"
      >
        <button type="button" :class="[secondaryButton, 'flex-1 gap-1.5']" data-group-draft-keep @click="emit('close')">
          <AppIcon name="create-outline" :size="17" />
          Keep editing
        </button>
        <button
          type="button"
          :class="[primaryButton, 'flex-1']"
          :disabled="!canSubmit || busy"
          data-group-draft-submit
          @click="emit('submit')"
        >
          {{ submitText }}
        </button>
      </footer>
    </section>
  </ModalShell>
</template>
