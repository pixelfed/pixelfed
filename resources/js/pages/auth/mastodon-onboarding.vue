<script setup lang="ts">
import { isAxiosError } from 'axios'
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import {
  checkMastodonEmail,
  checkMastodonSession,
  checkMastodonUsername,
  fetchMastodonFollowing,
  fetchMastodonProfile,
  finishMastodonSignup,
  followWithToken,
  loginWithMastodon,
  resolveMastodonAccount,
  storeMastodonAvatar,
  storeMastodonBio,
  submitMastodonSignup,
} from '@/api/mastodonAuth'
import AppIcon from '@/components/AppIcon.vue'
import AuthCard from '@/components/auth/AuthCard.vue'
import Avatar from '@/components/Avatar.vue'
import EmojiText from '@/components/EmojiText.vue'
import FormField from '@/components/FormField.vue'
import { brand } from '@/lib/brand'
import { appConfig } from '@/lib/config'
import { getErrorMessage, getValidationErrors } from '@/lib/http'
import type { MastodonFollowing, MastodonProfile } from '@/types/auth'
import { inputClass, primaryBlockButton, textareaClass } from '@/utils/form'
import { stripEmoji } from '@/utils/richText'

type Phase = 'checking' | 'existing' | 'max-uses' | 'error' | 'form' | 'submitting'
type Step = 'welcome' | 'username' | 'profile' | 'following' | 'account' | 'review'
type Availability = 'idle' | 'checking' | 'available' | 'taken' | 'invalid'

const STEPS: Step[] = ['welcome', 'username', 'profile', 'following', 'account', 'review']
const NAME_MAX = 30
const BIO_MAX = 500
const PASSWORD_MIN = 8
const DEFAULT_AVATAR = brand.images.avatar ?? '/storage/avatars/default.jpg'

const phase = ref<Phase>('checking')
const heading = ref<HTMLElement | null>(null)
const errorMessage = ref('')
const step = ref<Step>('welcome')
const profile = ref<MastodonProfile | null>(null)

const form = reactive({
  username: '',
  importAvatar: true,
  name: '',
  bio: '',
  email: '',
  password: '',
  passwordConfirm: '',
})

const username = reactive({ state: 'idle' as Availability, message: '' })
const email = reactive({ state: 'idle' as Availability, message: '' })
const serverErrors = ref<Record<string, string>>({})

const following = ref<MastodonFollowing[]>([])
const followingState = ref<'idle' | 'loading' | 'ready' | 'error'>('idle')
const selected = ref<string[]>([])

const progress = ref(0)
const progressMessage = ref('')

const stepIndex = computed(() => STEPS.indexOf(step.value))
const avatarUrl = computed(() => (form.importAvatar && profile.value?.avatar ? profile.value.avatar : DEFAULT_AVATAR))
const allSelected = computed(() => following.value.length > 0 && selected.value.length === following.value.length)
const passwordTooShort = computed(() => form.password.length > 0 && form.password.length < PASSWORD_MIN)
const passwordMismatch = computed(() => form.passwordConfirm.length > 0 && form.password !== form.passwordConfirm)

const canContinue = computed(() => {
  switch (step.value) {
    case 'username':
      return username.state === 'available'
    case 'profile':
      return form.name.length <= NAME_MAX && form.bio.length <= BIO_MAX
    case 'account':
      return (
        email.state === 'available' && form.password.length >= PASSWORD_MIN && form.password === form.passwordConfirm
      )
    default:
      return true
  }
})

function stripHtml(html: string): string {
  const doc = new DOMParser().parseFromString(html, 'text/html')
  let text = ''
  const walk = (node: Node) => {
    if (node.nodeName === 'P' || node.nodeName === 'BR') {
      text += '\n'
    } else if (node.nodeType === Node.TEXT_NODE) {
      text += node.textContent ?? ''
    }
    node.childNodes.forEach(walk)
  }
  walk(doc.body)
  return text.replace(/\n{3,}/g, '\n\n').trim()
}

function guardLeave(event: BeforeUnloadEvent) {
  event.preventDefault()
}

function setLeaveGuard(on: boolean) {
  window.removeEventListener('beforeunload', guardLeave)
  if (on) {
    window.addEventListener('beforeunload', guardLeave)
  }
}

function fail(message: string) {
  setLeaveGuard(false)
  errorMessage.value = message
  phase.value = 'error'
}

async function start() {
  phase.value = 'checking'
  try {
    const action = await checkMastodonSession()
    if (action === 'max_uses_reached') {
      phase.value = 'max-uses'
      return
    }
    if (action === 'redirect_existing_user') {
      phase.value = 'existing'
      await signInExisting()
      return
    }
    const data = await fetchMastodonProfile()
    profile.value = data
    form.username = data.username ?? ''
    form.name = (stripEmoji(data.display_name ?? '', data.emojis) || data.username || '').slice(0, NAME_MAX)
    form.bio = stripEmoji(stripHtml(data.note ?? ''), data.emojis).slice(0, BIO_MAX)
    phase.value = 'form'
    setLeaveGuard(true)
  } catch {
    fail('')
  }
}

async function signInExisting() {
  try {
    const result = await loginWithMastodon()
    if (!Array.isArray(result) && result.action === '2fa') {
      window.location.assign(result.redirect)
      return
    }
    window.location.assign('/')
  } catch (error) {
    fail(
      isAxiosError(error) && error.response?.status === 403 && !error.response.data?.message
        ? ''
        : getErrorMessage(error, 'We could not sign you in. Please try again.'),
    )
  }
}

let usernameTimer: number | undefined
let usernameSeq = 0

async function checkUsername() {
  const value = form.username.trim()
  const seq = ++usernameSeq
  if (value.length < 2) {
    username.state = 'invalid'
    username.message = 'Usernames need at least 2 characters.'
    return
  }
  username.state = 'checking'
  username.message = ''
  try {
    const res = await checkMastodonUsername(value)
    if (seq !== usernameSeq) {
      return
    }
    username.state = res.exists ? 'taken' : 'available'
    username.message = res.exists ? 'That username is taken.' : 'Available'
  } catch (error) {
    if (seq !== usernameSeq) {
      return
    }
    username.state = 'invalid'
    username.message = getErrorMessage(error, 'That username is not allowed.')
  }
}

let emailTimer: number | undefined
let emailSeq = 0

async function checkEmail() {
  const value = form.email.trim()
  const seq = ++emailSeq
  if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value)) {
    email.state = value ? 'invalid' : 'idle'
    email.message = value ? 'Enter a valid email address.' : ''
    return
  }
  email.state = 'checking'
  email.message = ''
  try {
    const res = await checkMastodonEmail(value)
    if (seq !== emailSeq) {
      return
    }
    if (res.banned) {
      email.state = 'invalid'
      email.message = 'This email provider is not supported. Please use a different email address.'
    } else {
      email.state = res.exists ? 'taken' : 'available'
      email.message = res.exists ? 'This email is already in use.' : ''
    }
  } catch (error) {
    if (seq !== emailSeq) {
      return
    }
    email.state = 'invalid'
    email.message = getErrorMessage(error, 'Enter a valid email address.')
  }
}

watch(
  () => form.username,
  () => {
    delete serverErrors.value.username
    username.state = 'checking'
    window.clearTimeout(usernameTimer)
    usernameTimer = window.setTimeout(checkUsername, 500)
  },
)

watch(
  () => form.email,
  () => {
    delete serverErrors.value.email
    window.clearTimeout(emailTimer)
    email.state = form.email.trim() ? 'checking' : 'idle'
    emailTimer = window.setTimeout(checkEmail, 500)
  },
)

async function loadFollowing() {
  if (followingState.value === 'loading' || followingState.value === 'ready') {
    return
  }
  followingState.value = 'loading'
  try {
    following.value = (await fetchMastodonFollowing()).filter((account) => account.url?.startsWith('https://'))
    followingState.value = 'ready'
  } catch {
    followingState.value = 'error'
  }
}

function go(next: Step) {
  step.value = next
  if (next === 'following') {
    void loadFollowing()
  }
  window.scrollTo({ top: 0 })
  void nextTick(() => heading.value?.focus({ preventScroll: true }))
}

function next() {
  if (!canContinue.value) {
    return
  }
  const target = STEPS[stepIndex.value + 1]
  if (target) {
    go(target)
  } else {
    void join()
  }
}

function back() {
  const target = STEPS[stepIndex.value - 1]
  if (target) {
    go(target)
  }
}

function toggleAll() {
  selected.value = allSelected.value ? [] : following.value.map((account) => account.url)
}

function hostOf(url: string): string {
  try {
    return new URL(url).host
  } catch {
    return url
  }
}

async function resolveIds(urls: string[]): Promise<string[]> {
  const ids: string[] = []
  const queue = [...urls]
  const worker = async () => {
    for (let url = queue.shift(); url; url = queue.shift()) {
      const id = await resolveMastodonAccount(url).catch(() => null)
      if (id) {
        ids.push(id)
      }
    }
  }
  await Promise.all(Array.from({ length: Math.min(4, queue.length) }, worker))
  return ids
}

function setProgress(value: number, message: string) {
  progress.value = value
  progressMessage.value = message
}

async function join() {
  phase.value = 'submitting'
  serverErrors.value = {}
  setProgress(5, 'Getting ready...')

  const ids = selected.value.length ? await resolveIds(selected.value) : []

  setProgress(20, 'Creating your account...')
  let token: string
  try {
    token = await submitMastodonSignup({
      username: form.username.trim(),
      email: form.email.trim(),
      name: form.name.trim(),
      password: form.password,
      password_confirmation: form.passwordConfirm,
    })
  } catch (error) {
    const errors = getValidationErrors(error)
    if (Object.keys(errors).length) {
      serverErrors.value = Object.fromEntries(Object.entries(errors).map(([key, list]) => [key, list[0] ?? '']))
      phase.value = 'form'
      go(errors.username ? 'username' : errors.name ? 'profile' : 'account')
      return
    }
    fail(getErrorMessage(error, 'Your account could not be created. Please try again later.'))
    return
  }

  setProgress(35, 'Importing your bio...')
  await storeMastodonBio(form.bio.trim()).catch(() => undefined)

  if (ids.length) {
    for (const [index, id] of ids.entries()) {
      setProgress(40 + Math.round((index / ids.length) * 35), `Following accounts (${index + 1} of ${ids.length})...`)
      await followWithToken(id, token).catch(() => undefined)
    }
  }

  if (form.importAvatar && profile.value?.avatar) {
    setProgress(80, 'Importing your avatar...')
    await storeMastodonAvatar(profile.value.avatar).catch(() => undefined)
  }

  setProgress(92, 'Finishing up...')
  await finishMastodonSignup().catch(() => undefined)

  setProgress(100, 'Logging you in...')
  setLeaveGuard(false)
  window.location.assign('/')
}

onMounted(start)

onBeforeUnmount(() => {
  setLeaveGuard(false)
  window.clearTimeout(usernameTimer)
  window.clearTimeout(emailTimer)
})

const stepTitles: Record<Step, string> = {
  welcome: 'Welcome to Pixelfed',
  username: 'Pick your username',
  profile: 'Your profile',
  following: 'Accounts you follow',
  account: 'Secure your account',
  review: 'Ready to join',
}
</script>

<template>
  <AuthCard :wide="phase === 'form' && step === 'following'">
    <div v-if="phase === 'checking' || phase === 'existing'" class="flex flex-col items-center gap-4 py-10 text-center">
      <span class="size-8 animate-spin rounded-full border-[3px] border-faint border-t-ink" aria-hidden="true" />
      <div role="status">
        <p class="font-display text-title-sm">
          {{ phase === 'existing' ? 'Welcome back!' : 'Connecting to Mastodon' }}
        </p>
        <p class="mt-1 text-[15px] text-mute">
          {{ phase === 'existing' ? "One moment, we're signing you in." : 'Checking your account...' }}
        </p>
      </div>
    </div>

    <div v-else-if="phase === 'max-uses'" class="flex flex-col gap-5">
      <header class="flex flex-col gap-2">
        <h1 class="font-display text-title">We can't complete this sign in</h1>
        <p class="text-[15px] leading-[1.45] text-mute">
          Your Mastodon account has already been used to sign in to the maximum number of Pixelfed servers we allow.
        </p>
      </header>
      <a href="/site/contact" :class="primaryBlockButton">Contact support</a>
    </div>

    <div v-else-if="phase === 'error'" class="flex flex-col gap-5">
      <header class="flex flex-col gap-2">
        <h1 class="font-display text-title">Something went wrong</h1>
        <p class="text-[15px] leading-[1.45] text-mute">
          {{ errorMessage || "We can't complete your request right now. Please try again later." }}
        </p>
      </header>
      <div v-if="!errorMessage" class="rounded-2xl bg-tile px-4 py-3 text-small text-mute">
        <p class="font-semibold text-ink">This can happen when:</p>
        <ul class="mt-1.5 list-disc pl-5 leading-[1.6]">
          <li>The Mastodon server can't be reached</li>
          <li>The server isn't supported yet</li>
          <li>The server has been turned off by admins here</li>
          <li>Your sign in session expired</li>
        </ul>
      </div>
      <a href="/auth/mastodon/start" :class="primaryBlockButton">Start over</a>
    </div>

    <div v-else-if="phase === 'submitting'" class="flex flex-col gap-5 py-6" role="status" aria-live="polite">
      <header class="flex flex-col gap-2">
        <h1 class="font-display text-title">Setting up your account</h1>
        <p class="text-[15px] text-mute">{{ progressMessage }}</p>
      </header>
      <div
        class="h-2 overflow-hidden rounded-full bg-tile"
        role="progressbar"
        :aria-valuenow="progress"
        aria-valuemin="0"
        aria-valuemax="100"
        aria-label="Account setup progress"
      >
        <div
          class="h-full rounded-full bg-primary transition-[width] duration-500"
          :style="{ width: `${progress}%` }"
        />
      </div>
      <p class="text-caption text-mute">Please keep this page open.</p>
    </div>

    <form v-else-if="profile" class="flex flex-col" novalidate @submit.prevent="next">
      <div class="mb-6 flex items-center gap-1.5" aria-hidden="true">
        <span
          v-for="(item, index) in STEPS"
          :key="item"
          class="h-1 flex-1 rounded-full transition-colors"
          :class="index <= stepIndex ? 'bg-primary' : 'bg-line'"
        />
      </div>

      <header class="mb-6 flex flex-col gap-2">
        <p class="text-caption font-semibold text-mute">Step {{ stepIndex + 1 }} of {{ STEPS.length }}</p>
        <h1 ref="heading" tabindex="-1" class="font-display text-title outline-none">{{ stepTitles[step] }}</h1>
      </header>

      <div v-if="step === 'welcome'" class="flex flex-col gap-5">
        <div class="flex items-center gap-3 rounded-2xl bg-tile px-4 py-3">
          <Avatar :src="profile.avatar" :name="profile.username" :size="44" />
          <div class="min-w-0">
            <p class="truncate text-[15px] font-semibold">
              <EmojiText v-if="profile.display_name" :text="profile.display_name" :emojis="profile.emojis" />
              <template v-else>{{ profile.username }}</template>
            </p>
            <p class="truncate text-small text-mute">{{ profile._webfinger }}</p>
          </div>
        </div>
        <p class="text-[15px] leading-[1.5]">
          You're moments away from joining {{ appConfig.name }}, a photo and video community connected to the fediverse.
        </p>
        <p class="text-small leading-[1.5] text-mute">
          We'll bring over your avatar, bio, display name, username and the accounts you follow. You can change any of
          it before your account is created.
        </p>
      </div>

      <div v-else-if="step === 'username'" class="flex flex-col gap-6">
        <FormField
          label="Username"
          for="mastodon-username"
          :error="
            serverErrors.username ||
            (username.state === 'taken' || username.state === 'invalid' ? username.message : '')
          "
        >
          <div class="relative">
            <span class="pointer-events-none absolute inset-y-0 left-3.5 flex items-center text-[15px] text-mute">
              @
            </span>
            <input
              id="mastodon-username"
              v-model="form.username"
              type="text"
              autocomplete="username"
              autocapitalize="off"
              spellcheck="false"
              maxlength="30"
              :aria-invalid="
                username.state === 'taken' || username.state === 'invalid' || !!serverErrors.username
                  ? 'true'
                  : undefined
              "
              :class="[inputClass, 'pr-11 pl-8']"
            />
            <span class="absolute inset-y-0 right-3.5 flex items-center" aria-hidden="true">
              <span
                v-if="username.state === 'checking'"
                class="size-4 animate-spin rounded-full border-2 border-faint border-t-ink"
              />
              <AppIcon
                v-else-if="username.state === 'available'"
                name="checkmark-circle"
                :size="20"
                class="text-[#1f9d55]"
              />
            </span>
          </div>
        </FormField>
        <p v-if="username.state === 'available'" class="-mt-4 text-caption text-mute" role="status">
          {{ form.username.trim().toLowerCase() }}@{{ appConfig.domain }} is available.
        </p>

        <div class="flex items-center gap-3 rounded-2xl border border-line px-4 py-3">
          <Avatar :src="avatarUrl" :name="form.username" :size="44" />
          <label class="flex flex-1 cursor-pointer items-center justify-between gap-3 text-[15px]">
            <span>Use my Mastodon avatar</span>
            <input v-model="form.importAvatar" type="checkbox" class="size-[18px] cursor-pointer accent-primary" />
          </label>
        </div>
      </div>

      <div v-else-if="step === 'profile'" class="flex flex-col gap-5">
        <FormField
          label="Display name"
          for="mastodon-name"
          :error="serverErrors.name"
          :count="form.name.length"
          :max="NAME_MAX"
        >
          <input id="mastodon-name" v-model="form.name" type="text" autocomplete="name" :class="inputClass" />
        </FormField>
        <FormField label="Bio" for="mastodon-bio" :count="form.bio.length" :max="BIO_MAX">
          <textarea id="mastodon-bio" v-model="form.bio" rows="5" :class="textareaClass" />
        </FormField>
      </div>

      <div v-else-if="step === 'following'" class="flex flex-col gap-4">
        <p class="text-[15px] leading-[1.45] text-mute">
          Pick accounts to follow here too. You can skip this and follow people later.
        </p>

        <div v-if="followingState === 'loading'" class="flex flex-col gap-2" aria-busy="true">
          <span v-for="n in 4" :key="n" class="h-14 animate-pulse rounded-2xl bg-tile motion-reduce:animate-none" />
        </div>
        <p v-else-if="followingState === 'error'" class="rounded-2xl bg-tile px-4 py-3 text-small text-mute">
          We couldn't load the accounts you follow. You can continue and follow people later.
        </p>
        <p v-else-if="!following.length" class="rounded-2xl bg-tile px-4 py-3 text-small text-mute">
          No accounts to import.
        </p>
        <template v-else>
          <div class="flex items-center justify-between text-small">
            <span class="text-mute">{{ selected.length }} of {{ following.length }} selected</span>
            <button type="button" class="font-semibold text-accent" @click="toggleAll">
              {{ allSelected ? 'Clear all' : 'Select all' }}
            </button>
          </div>
          <ul class="max-h-[360px] divide-y divide-line overflow-y-auto rounded-2xl border border-line">
            <li v-for="account in following" :key="account.url">
              <label class="flex cursor-pointer items-center gap-3 px-3 py-2.5 hover:bg-tile">
                <Avatar :src="account.avatar" :name="account.username" :size="36" />
                <span class="min-w-0 flex-1">
                  <span class="block truncate text-[15px] font-semibold">
                    <EmojiText v-if="account.display_name" :text="account.display_name" :emojis="account.emojis" />
                    <template v-else>{{ account.username }}</template>
                  </span>
                  <span class="block truncate text-caption text-mute">
                    @{{ account.username }}@{{ hostOf(account.url) }}
                  </span>
                </span>
                <input
                  v-model="selected"
                  type="checkbox"
                  :value="account.url"
                  class="size-[18px] shrink-0 cursor-pointer accent-primary"
                />
              </label>
            </li>
          </ul>
        </template>
      </div>

      <div v-else-if="step === 'account'" class="flex flex-col gap-5">
        <p class="text-[15px] leading-[1.45] text-mute">
          Add an email and password so you can sign in without Mastodon and recover your account.
        </p>
        <FormField
          label="Email address"
          for="mastodon-email"
          :error="serverErrors.email || (email.state === 'taken' || email.state === 'invalid' ? email.message : '')"
        >
          <input
            id="mastodon-email"
            v-model="form.email"
            type="email"
            autocomplete="email"
            :aria-invalid="
              email.state === 'taken' || email.state === 'invalid' || !!serverErrors.email ? 'true' : undefined
            "
            :class="inputClass"
          />
        </FormField>
        <FormField
          label="Password"
          for="mastodon-password"
          :error="serverErrors.password || (passwordTooShort ? `Use at least ${PASSWORD_MIN} characters.` : '')"
        >
          <input
            id="mastodon-password"
            v-model="form.password"
            type="password"
            autocomplete="new-password"
            :aria-invalid="passwordTooShort || !!serverErrors.password ? 'true' : undefined"
            :class="inputClass"
          />
        </FormField>
        <FormField
          label="Confirm password"
          for="mastodon-password-confirm"
          :error="passwordMismatch ? 'Passwords do not match.' : ''"
        >
          <input
            id="mastodon-password-confirm"
            v-model="form.passwordConfirm"
            type="password"
            autocomplete="new-password"
            :aria-invalid="passwordMismatch ? 'true' : undefined"
            :class="inputClass"
          />
        </FormField>
      </div>

      <div v-else-if="step === 'review'" class="flex flex-col gap-5">
        <div class="flex flex-col items-center gap-3 rounded-2xl bg-tile px-5 py-6 text-center">
          <Avatar :src="avatarUrl" :name="form.username" :size="80" />
          <div class="min-w-0">
            <p class="truncate font-display text-title-sm">{{ form.name || form.username }}</p>
            <p class="truncate text-small text-mute">
              @{{ form.username.trim().toLowerCase() }}@{{ appConfig.domain }}
            </p>
          </div>
          <p v-if="form.bio" class="line-clamp-3 text-small whitespace-pre-line text-ink-soft">{{ form.bio }}</p>
        </div>
        <dl class="divide-y divide-line rounded-2xl border border-line text-[15px]">
          <div class="flex items-center justify-between gap-4 px-4 py-3">
            <dt class="text-mute">Email</dt>
            <dd class="min-w-0 truncate font-semibold">{{ form.email }}</dd>
          </div>
          <div class="flex items-center justify-between gap-4 px-4 py-3">
            <dt class="text-mute">Follow</dt>
            <dd class="font-semibold">{{ selected.length }} {{ selected.length === 1 ? 'account' : 'accounts' }}</dd>
          </div>
        </dl>
      </div>

      <div class="mt-8 flex flex-col gap-3">
        <button type="submit" :class="primaryBlockButton" :disabled="!canContinue">
          {{ step === 'review' ? 'Create account' : step === 'following' && !selected.length ? 'Skip' : 'Continue' }}
        </button>
        <button
          v-if="stepIndex > 0"
          type="button"
          class="inline-flex h-touch items-center justify-center text-[15px] font-semibold text-mute hover:text-ink"
          @click="back"
        >
          Back
        </button>
      </div>
    </form>

    <template v-if="phase !== 'submitting' && phase !== 'existing'" #after>
      <a href="/login" class="font-semibold text-ink hover:underline">Back to log in</a>
    </template>
  </AuthCard>
</template>
