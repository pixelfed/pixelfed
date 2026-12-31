<script setup lang="ts">
import { computed, ref } from 'vue'
import FormField from '@/components/FormField.vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import { useAllowServers } from '@/composables/useAdminFederation'
import { getErrorMessage } from '@/lib/http'
import type { AllowServersResult } from '@/types/admin'
import { primaryButton, secondaryButton, textareaClass } from '@/utils/form'
import { pluralize } from '@/utils/format'

const MAX = 500

const props = withDefaults(defineProps<{ domain?: string }>(), { domain: '' })

const emit = defineEmits<{
  close: []
  allowed: [result: AllowServersResult]
}>()

const allow = useAllowServers()

const text = ref(props.domain)
const subdomains = ref(false)
const error = ref('')
const result = ref<AllowServersResult | null>(null)

const entries = computed(() =>
  text.value
    .split(/[\s,;]+/)
    .map((entry) => entry.trim())
    .filter(Boolean),
)
const tooMany = computed(() => entries.value.length > MAX)
const ready = computed(() => entries.value.length > 0 && !tooMany.value)

const skipped = computed(() => {
  const r = result.value
  if (!r) {
    return []
  }
  return [
    {
      key: 'blocked',
      title: 'Blocked, so not allowed',
      hint: 'Unblock these first if you want them.',
      items: r.blocked,
    },
    { key: 'invalid', title: 'Not domains we can read', hint: 'Use a domain like example.com.', items: r.invalid },
    { key: 'local', title: 'This server', hint: 'Your own server is always allowed.', items: r.local },
  ].filter((group) => group.items.length)
})

const summary = computed(() => {
  const r = result.value
  if (!r) {
    return ''
  }
  const parts: string[] = []
  if (r.allowed.length) {
    parts.push(`${pluralize(r.allowed.length, 'server', 'servers')} allowed.`)
  }
  if (r.updated.length) {
    parts.push(`${pluralize(r.updated.length, 'server now includes', 'servers now include')} subdomains.`)
  }
  if (r.already.length) {
    parts.push(`${pluralize(r.already.length, 'was', 'were')} already allowed.`)
  }
  return parts.join(' ') || 'Nothing was allowed.'
})

function submit() {
  if (!ready.value || allow.isPending.value) {
    return
  }
  error.value = ''
  allow.mutate(
    { domains: entries.value.join('\n'), subdomains: subdomains.value },
    {
      onSuccess: (value) => {
        if (!value.blocked.length && !value.invalid.length && !value.local.length) {
          emit('allowed', value)
          return
        }
        result.value = value
      },
      onError: (failure) => {
        error.value = getErrorMessage(failure, 'Those servers could not be allowed.')
      },
    },
  )
}

function done() {
  if (result.value) {
    emit('allowed', result.value)
  }
}
</script>

<template>
  <ModalShell label="Allow servers" panel="w-full max-w-[520px]" @close="result ? done() : emit('close')">
    <div
      v-if="result"
      class="flex max-h-full w-full flex-col overflow-hidden rounded-tile bg-surface"
      data-allow-result
    >
      <header class="flex h-16 shrink-0 items-center justify-between gap-3 border-b border-line pr-3 pl-7">
        <h2 class="truncate font-display text-title-sm">Allow servers</h2>
        <IconButton icon="close" label="Close" @click="done" />
      </header>
      <div class="flex min-h-0 flex-col gap-4 overflow-y-auto px-7 py-5">
        <p class="text-body-lg font-semibold" role="status">{{ summary }}</p>
        <section v-for="group in skipped" :key="group.key" class="flex flex-col gap-1.5" :data-skipped="group.key">
          <h3 class="text-body font-semibold">{{ group.title }}</h3>
          <p class="text-small text-mute">{{ group.hint }}</p>
          <ul class="m-0 flex list-none flex-wrap gap-1.5 p-0">
            <li
              v-for="item in group.items"
              :key="item"
              class="max-w-full truncate rounded-full bg-tile px-3 py-1 text-small font-semibold"
            >
              {{ item }}
            </li>
          </ul>
        </section>
      </div>
      <footer class="flex shrink-0 items-center justify-end gap-3 border-t border-line px-7 py-3.5">
        <button type="button" :class="primaryButton" @click="done">Done</button>
      </footer>
    </div>
    <form
      v-else
      class="flex max-h-full w-full flex-col overflow-hidden rounded-tile bg-surface"
      @submit.prevent="submit"
    >
      <header class="flex h-16 shrink-0 items-center justify-between gap-3 border-b border-line pr-3 pl-7">
        <h2 class="truncate font-display text-title-sm">Allow servers</h2>
        <IconButton icon="close" label="Close" @click="emit('close')" />
      </header>
      <div class="flex min-h-0 flex-col gap-4 overflow-y-auto px-7 py-5">
        <p class="text-body text-ink-soft">Island mode only federates with allowed servers.</p>
        <FormField
          label="Servers"
          for="allow-domains"
          :count="entries.length"
          :max="MAX"
          :error="tooMany ? `Allow up to ${MAX} servers at a time.` : ''"
        >
          <textarea
            id="allow-domains"
            v-model="text"
            rows="6"
            autocomplete="off"
            autocapitalize="off"
            spellcheck="false"
            placeholder="mastodon.social&#10;pixelfed.art&#10;*.example.com"
            :class="textareaClass"
          />
        </FormField>
        <p class="-mt-2 text-small text-mute">
          One per line, or separated by commas. Start one with *. to include its subdomains.
        </p>
        <label class="flex items-start gap-3">
          <input v-model="subdomains" type="checkbox" class="mt-1 accent-primary" data-allow-subdomains />
          <span class="flex flex-col">
            <span class="font-semibold">Include subdomains for all of these</span>
            <span class="text-small text-mute">
              Allowing example.com also allows social.example.com. Leave this off for hosting providers.
            </span>
          </span>
        </label>
      </div>
      <footer class="flex shrink-0 flex-wrap items-center justify-end gap-3 border-t border-line px-7 py-3.5">
        <span v-if="error" class="mr-auto text-caption text-like" role="alert">{{ error }}</span>
        <button type="button" :class="secondaryButton" @click="emit('close')">Cancel</button>
        <button type="submit" :class="primaryButton" :disabled="!ready || allow.isPending.value">
          {{ allow.isPending.value ? 'Allowing' : 'Allow' }}
        </button>
      </footer>
    </form>
  </ModalShell>
</template>
