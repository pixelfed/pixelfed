<script setup lang="ts">
import { isAxiosError } from 'axios'
import { computed, nextTick, ref, watch } from 'vue'
import { lookupRemoteHome, type RemoteHome, type RemoteLookupError } from '@/api/activityIntents'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import EmojiText from '@/components/EmojiText.vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import { loginHereUrl } from '@/lib/auth'
import { appConfig } from '@/lib/config'
import { closeRemoteInteraction, remoteRequest, type RemoteKind } from '@/lib/remoteInteraction'
import {
  forgetHome,
  fullHandle,
  normalizeHandle,
  planRemote,
  postOf,
  rememberedHome,
  rememberHome,
  shareableUrl,
} from '@/utils/activityIntents'
import { inputClass, primaryBlockButton, textareaClass } from '@/utils/form'

const MAX_DRAFT = 1000

const VERB: Record<RemoteKind, string> = {
  follow: 'Follow',
  like: 'Like',
  share: 'Share',
  reply: 'Continue',
}

const OPEN_NOTE: Record<RemoteKind, string> = {
  follow: 'Your server will open this profile. Tap Follow there.',
  like: 'Your server can open this post, but can’t like it from here. Tap like once it opens.',
  share: 'Your server can open this post, but can’t share it from here. Share it once it opens.',
  reply: 'Your server can open this post, but can’t take your reply from here. Copy it, then reply once it opens.',
}

const request = computed(() => remoteRequest.value)
const home = ref<RemoteHome | null>(null)
const handle = ref('')
const error = ref('')
const unsupported = ref(false)
const checking = ref(false)
const draft = ref('')
const copied = ref<'' | 'link' | 'draft'>('')
const input = ref<HTMLInputElement | null>(null)
const action = ref<HTMLAnchorElement | null>(null)
let lookupId = 0

const kind = computed<RemoteKind>(() => request.value?.kind ?? 'like')
const target = computed(() => {
  const value = request.value
  return value && value.kind !== 'follow' ? postOf(value.status) : null
})
const who = computed(() => {
  const value = request.value
  if (!value) {
    return ''
  }
  return value.kind === 'follow'
    ? value.account.display_name || value.account.username
    : postOf(value.status).account.username
})
const noun = computed(() => (target.value?.in_reply_to_id ? 'comment' : 'post'))
const title = computed(() => {
  switch (kind.value) {
    case 'follow':
      return `Follow ${who.value}`
    case 'share':
      return `Share ${who.value}’s ${noun.value}`
    case 'reply':
      return `Reply to ${who.value}`
    default:
      return `Like ${who.value}’s ${noun.value}`
  }
})
const plan = computed(() => (home.value && request.value ? planRemote(home.value, request.value, draft.value) : null))
const link = computed(() => (request.value ? shareableUrl(request.value) : ''))
const showLink = computed(() => unsupported.value || plan.value?.mode === 'none')
const software = computed(() => {
  const name = home.value?.software ?? ''
  return name ? name.charAt(0).toUpperCase() + name.slice(1) : ''
})

watch(
  remoteRequest,
  (next) => {
    if (!next) {
      return
    }
    lookupId++
    error.value = ''
    unsupported.value = false
    copied.value = ''
    checking.value = false
    draft.value = next.kind === 'reply' ? `@${fullHandle(postOf(next.status).account)} ` : ''
    const saved = rememberedHome()
    home.value = saved?.fresh ? saved.home : null
    handle.value = saved ? `@${saved.home.handle}` : ''
    if (saved && !saved.fresh) {
      void lookup()
    } else if (!saved) {
      void nextTick(() => input.value?.focus())
    }
  },
  { immediate: true },
)

function lookupMessage(failure: unknown, value: string): string {
  const status = isAxiosError(failure) ? (failure.response?.status ?? 0) : 0
  const code = isAxiosError(failure)
    ? (failure.response?.data as { error?: RemoteLookupError } | undefined)?.error
    : undefined
  const domain = value.split('@')[1] ?? value
  if (code === 'local') {
    return `That account is on ${appConfig.domain}. Log in instead.`
  }
  if (code === 'unsupported') {
    return `${domain} doesn’t support remote interactions yet.`
  }
  if (code === 'unreachable') {
    return `Couldn’t reach ${domain}. Try again in a moment.`
  }
  if (code === 'not_found' || code === 'invalid') {
    return `We couldn’t find @${value}. Check the spelling.`
  }
  if (status === 429) {
    return 'Too many tries. Wait a minute and try again.'
  }
  return 'That didn’t work. Try again in a moment.'
}

async function lookup() {
  const value = normalizeHandle(handle.value)
  error.value = ''
  unsupported.value = false
  if (!value) {
    error.value = 'Enter your handle, like @you@your.server.'
    return
  }
  const id = ++lookupId
  checking.value = true
  try {
    const found = await lookupRemoteHome(value)
    if (id !== lookupId) {
      return
    }
    home.value = found
    rememberHome(found)
    void nextTick(() => action.value?.focus())
  } catch (failure) {
    if (id !== lookupId) {
      return
    }
    const code = isAxiosError(failure) ? (failure.response?.data as { error?: string } | undefined)?.error : undefined
    unsupported.value = code === 'unsupported'
    error.value = lookupMessage(failure, value)
    void nextTick(() => input.value?.focus())
  } finally {
    if (id === lookupId) {
      checking.value = false
    }
  }
}

function useDifferent() {
  lookupId++
  forgetHome()
  home.value = null
  handle.value = ''
  error.value = ''
  unsupported.value = false
  checking.value = false
  void nextTick(() => input.value?.focus())
}

async function copy(text: string, what: 'link' | 'draft') {
  try {
    await navigator.clipboard.writeText(text)
    copied.value = what
  } catch {
    copied.value = ''
  }
}

function close() {
  lookupId++
  closeRemoteInteraction()
}

function leave() {
  window.setTimeout(close, 0)
}

const secondaryBlock =
  'inline-flex h-[52px] w-full items-center justify-center gap-2 rounded-full bg-tile text-[16px] font-semibold hover:bg-hover'
</script>

<template>
  <ModalShell
    v-if="request"
    :label="title"
    padding="p-0 sm:p-6"
    panel="mt-auto w-full sm:mt-0 sm:max-w-[440px]"
    @close="close"
  >
    <div
      class="flex max-h-[92dvh] w-full flex-col gap-4 overflow-y-auto rounded-t-[26px] bg-surface px-6 pt-3 pb-[max(1.5rem,env(safe-area-inset-bottom))] sm:rounded-tile sm:pt-6"
      data-remote-sheet
    >
      <span class="mx-auto h-[5px] w-9 shrink-0 rounded-full bg-edge sm:hidden" aria-hidden="true" />

      <header class="flex items-start gap-3">
        <div class="flex min-w-0 flex-1 flex-col gap-1">
          <h2 class="font-display text-title-sm wrap-anywhere">{{ title }}</h2>
          <p v-if="!home" class="text-small leading-[1.45] text-mute">
            Use an account here, or the one you already have on another server.
          </p>
        </div>
        <span class="-mt-1.5 -mr-2.5 shrink-0">
          <IconButton icon="close" label="Close" :size="20" @click="close" />
        </span>
      </header>

      <template v-if="!home">
        <a :href="loginHereUrl()" :class="secondaryBlock" data-remote-login>
          <AppIcon name="log-in-outline" :size="18" />
          Log in to {{ appConfig.domain }}
        </a>

        <div class="flex items-center gap-2.5 text-caption text-mute" aria-hidden="true">
          <span class="h-px flex-1 bg-line" />
          or use your own server
          <span class="h-px flex-1 bg-line" />
        </div>

        <form class="flex flex-col gap-3" novalidate @submit.prevent="lookup">
          <div class="flex flex-col gap-1.5">
            <label for="remote-handle" class="text-small font-semibold text-mute">Your fediverse handle</label>
            <div class="relative">
              <AppIcon
                name="at-outline"
                :size="18"
                class="pointer-events-none absolute top-1/2 left-3.5 -translate-y-1/2 text-mute"
              />
              <input
                id="remote-handle"
                ref="input"
                v-model="handle"
                type="text"
                inputmode="email"
                autocomplete="username"
                autocapitalize="off"
                spellcheck="false"
                maxlength="320"
                placeholder="@you@your.server"
                :aria-invalid="error ? 'true' : undefined"
                :aria-describedby="error ? 'remote-handle-error' : undefined"
                :readonly="checking"
                :class="[inputClass, 'pl-10', error ? 'border-like' : '']"
              />
            </div>
            <p
              v-if="error"
              id="remote-handle-error"
              role="alert"
              class="flex items-start gap-1.5 text-caption text-like"
            >
              <AppIcon name="alert-circle-outline" :size="15" class="mt-px shrink-0" />
              {{ error }}
            </p>
          </div>
          <button type="submit" :class="[primaryBlockButton, 'gap-2']" :disabled="checking || !handle.trim()">
            <span
              v-if="checking"
              class="size-4 animate-spin rounded-full border-2 border-on-primary/40 border-t-on-primary"
              aria-hidden="true"
            />
            {{ checking ? 'Checking' : 'Continue' }}
          </button>
        </form>
      </template>

      <template v-else>
        <div v-if="request.kind === 'follow'" class="flex items-center gap-3">
          <Avatar :src="request.account.avatar" :name="request.account.username" :size="44" />
          <div class="flex min-w-0 flex-col">
            <span class="truncate font-semibold">
              <EmojiText
                :text="request.account.display_name || request.account.username"
                :emojis="request.account.emojis"
              />
            </span>
            <span class="truncate text-small text-mute">@{{ fullHandle(request.account) }}</span>
          </div>
        </div>

        <div class="flex items-center gap-3 rounded-2xl bg-tile p-3" data-remote-home>
          <Avatar :src="home.avatar" :name="home.handle" :size="40" />
          <div class="flex min-w-0 flex-1 flex-col">
            <span class="truncate text-[15px] font-semibold">@{{ home.handle }}</span>
            <span class="flex items-center gap-1 truncate text-caption text-mute">
              <AppIcon name="globe-outline" :size="12" class="shrink-0" />
              {{ home.domain }}
              <template v-if="software">· {{ software }}</template>
            </span>
          </div>
        </div>

        <div v-if="request.kind === 'reply'" class="flex flex-col gap-1.5">
          <label for="remote-reply" class="text-small font-semibold text-mute">Your reply</label>
          <textarea
            id="remote-reply"
            v-model="draft"
            rows="4"
            :maxlength="MAX_DRAFT"
            :class="textareaClass"
            data-remote-draft
          />
          <p class="text-caption text-mute">Nothing is posted until you send it on your server.</p>
        </div>

        <p
          v-if="plan?.mode === 'open'"
          class="rounded-2xl bg-accent/10 px-4 py-3 text-small leading-[1.45]"
          data-remote-open-note
        >
          {{ OPEN_NOTE[kind] }}
        </p>

        <button
          v-if="plan?.mode === 'open' && request.kind === 'reply'"
          type="button"
          :class="secondaryBlock"
          @click="copy(draft, 'draft')"
        >
          <AppIcon :name="copied === 'draft' ? 'checkmark' : 'copy-outline'" :size="18" />
          {{ copied === 'draft' ? 'Reply copied' : 'Copy your reply' }}
        </button>

        <a
          v-if="plan?.url"
          ref="action"
          :href="plan.url"
          target="_blank"
          rel="noopener noreferrer"
          :class="[primaryBlockButton, 'gap-2']"
          data-remote-action
          @click="leave"
        >
          {{ plan.mode === 'act' ? `${VERB[kind]} on ${home.domain}` : `Open on ${home.domain}` }}
          <AppIcon name="open-outline" :size="17" />
        </a>

        <p v-else role="alert" class="flex items-start gap-1.5 text-small text-like">
          <AppIcon name="alert-circle-outline" :size="16" class="mt-px shrink-0" />
          {{ home.domain }} can’t open this from here.
        </p>

        <div class="flex items-center justify-between gap-3">
          <button type="button" class="min-h-touch text-small font-semibold text-accent" @click="useDifferent">
            Use a different account
          </button>
          <a
            :href="loginHereUrl()"
            class="flex min-h-touch items-center text-small font-semibold text-mute hover:text-ink"
          >
            Log in here
          </a>
        </div>
      </template>

      <div v-if="showLink && link" class="flex flex-col gap-2 rounded-2xl bg-tile p-4" data-remote-copy-link>
        <p class="text-[15px] font-semibold">You can still find it</p>
        <p class="text-small leading-[1.45] text-mute">
          Copy the link and paste it into your app’s search. Most apps open it right there.
        </p>
        <div class="flex h-11 items-center gap-2 rounded-xl bg-bg pr-1.5 pl-3 text-small">
          <span class="min-w-0 flex-1 truncate text-mute">{{ link }}</span>
          <button
            type="button"
            class="flex h-8 shrink-0 items-center gap-1.5 rounded-full bg-primary px-3 font-semibold text-on-primary"
            @click="copy(link, 'link')"
          >
            <AppIcon :name="copied === 'link' ? 'checkmark' : 'copy-outline'" :size="14" />
            {{ copied === 'link' ? 'Copied' : 'Copy' }}
          </button>
        </div>
      </div>

      <p class="flex items-start gap-2 text-caption leading-[1.45] text-mute">
        <AppIcon
          :name="home ? 'information-circle-outline' : 'shield-checkmark-outline'"
          :size="14"
          class="mt-0.5 shrink-0"
        />
        <span v-if="home">
          {{ home.domain }} opens in a new tab, signed in as you. Come back here when you’re done.
        </span>
        <span v-else>
          Works with Mastodon, Pixelfed, PieFed, NodeBB and other servers that support remote interactions. Your handle
          is only remembered on this device.
        </span>
      </p>
    </div>
  </ModalShell>
</template>
