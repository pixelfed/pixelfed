<script setup lang="ts">
import { computed, ref } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import AuthCard from '@/components/auth/AuthCard.vue'
import { normalizeMastodonDomain, useMastodonRedirect, useMastodonServers } from '@/composables/useMastodonAuth'
import { getErrorMessage } from '@/lib/http'
import { inputClass, primaryButton } from '@/utils/form'

const servers = useMastodonServers()
const redirect = useMastodonRedirect()

const pendingDomain = ref<string | null>(null)
const other = ref('')
const otherError = ref('')

const domains = computed(() => servers.data.value?.domains ?? [])
const allowOther = computed(() => {
  const config = servers.data.value?.config
  return !!config && !config.default_only && !config.custom_only
})
const busy = computed(() => pendingDomain.value !== null)
const redirectError = computed(() => (redirect.isError.value ? getErrorMessage(redirect.error.value) : ''))

function choose(domain: string) {
  if (busy.value) {
    return
  }
  pendingDomain.value = domain
  redirect.mutate(domain, {
    onError: () => {
      pendingDomain.value = null
    },
  })
}

function submitOther() {
  const domain = normalizeMastodonDomain(other.value)
  if (!domain) {
    otherError.value = 'Enter a server name, like mastodon.social.'
    return
  }
  otherError.value = ''
  other.value = domain
  choose(domain)
}
</script>

<template>
  <AuthCard>
    <header class="mb-7 flex flex-col gap-2">
      <h1 class="font-display text-title">Sign in with Mastodon</h1>
      <p class="text-[15px] leading-[1.45] text-mute">
        Choose the server your Mastodon account is on. You'll approve the sign in there, then come back here.
      </p>
    </header>

    <div v-if="servers.isPending.value" class="flex flex-col gap-2" aria-busy="true" aria-label="Loading servers">
      <span v-for="n in 3" :key="n" class="h-14 animate-pulse rounded-2xl bg-tile motion-reduce:animate-none" />
    </div>

    <div
      v-else-if="servers.isError.value"
      role="alert"
      class="flex flex-col items-start gap-3 rounded-2xl bg-tile px-4 py-4"
    >
      <p class="text-[15px]">Mastodon sign in isn't available right now.</p>
      <button type="button" class="text-small font-semibold text-accent" @click="servers.refetch()">Try again</button>
    </div>

    <template v-else>
      <p
        v-if="redirectError"
        role="alert"
        class="mb-5 flex items-start gap-2.5 rounded-2xl bg-like/10 px-4 py-3 text-small font-medium text-like"
      >
        <AppIcon name="alert-circle-outline" :size="18" class="mt-px" />
        <span>{{ redirectError }}</span>
      </p>

      <ul v-if="domains.length" class="flex flex-col gap-2" aria-label="Mastodon servers">
        <li v-for="domain in domains" :key="domain">
          <button
            type="button"
            class="flex h-14 w-full items-center gap-3 rounded-2xl border border-line px-3 text-left transition-colors hover:bg-tile disabled:opacity-60"
            :disabled="busy"
            :aria-busy="pendingDomain === domain ? 'true' : undefined"
            @click="choose(domain)"
          >
            <span class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-[#6364ff] text-white">
              <AppIcon name="logo-mastodon" :size="18" />
            </span>
            <span class="min-w-0 flex-1 truncate text-[15px] font-semibold">{{ domain }}</span>
            <span
              v-if="pendingDomain === domain"
              class="size-5 shrink-0 animate-spin rounded-full border-2 border-faint border-t-ink"
              aria-hidden="true"
            />
            <AppIcon v-else name="chevron-forward" :size="18" class="text-dim" />
          </button>
        </li>
      </ul>

      <p v-else-if="!allowOther" class="rounded-2xl bg-tile px-4 py-4 text-[15px] text-mute">
        No Mastodon servers are available right now.
      </p>

      <form
        v-if="allowOther"
        class="flex flex-col gap-1.5"
        :class="domains.length ? 'mt-6 border-t border-line pt-6' : ''"
        novalidate
        @submit.prevent="submitOther"
      >
        <label for="mastodon-domain" class="text-small font-semibold text-mute">
          {{ domains.length ? 'Use a different server' : 'Your Mastodon server' }}
        </label>
        <div class="flex gap-2">
          <input
            id="mastodon-domain"
            v-model="other"
            type="text"
            inputmode="url"
            autocomplete="off"
            autocapitalize="off"
            spellcheck="false"
            placeholder="mastodon.example"
            :aria-invalid="otherError ? 'true' : undefined"
            :aria-describedby="otherError ? 'mastodon-domain-error' : undefined"
            :class="[inputClass, otherError ? 'border-like' : '']"
            :disabled="busy"
          />
          <button type="submit" :class="primaryButton" :disabled="busy || !other.trim()">Continue</button>
        </div>
        <p v-if="otherError" id="mastodon-domain-error" class="text-caption text-like">{{ otherError }}</p>
      </form>
    </template>

    <template #after>
      <a href="/login" class="font-semibold text-ink hover:underline">Back to log in</a>
    </template>
  </AuthCard>
</template>
