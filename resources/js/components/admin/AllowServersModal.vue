<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import FormField from '@/components/FormField.vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import { useAllowServers } from '@/composables/useAdminFederation'
import { getErrorMessage } from '@/lib/http'
import type { AllowServersResult } from '@/types/admin'
import { primaryButton, secondaryButton, textareaClass } from '@/utils/form'
import { formatCount } from '@/utils/format'

const MAX = 500

const props = withDefaults(defineProps<{ domain?: string }>(), { domain: '' })

const emit = defineEmits<{
  close: []
  allowed: [result: AllowServersResult]
}>()

const { t } = useI18n()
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
      title: t('webui.admin.allow_servers_modal.blocked_title'),
      hint: t('webui.admin.allow_servers_modal.blocked_hint'),
      items: r.blocked,
    },
    {
      key: 'invalid',
      title: t('webui.admin.allow_servers_modal.invalid_title'),
      hint: t('webui.admin.allow_servers_modal.invalid_hint'),
      items: r.invalid,
    },
    {
      key: 'local',
      title: t('webui.admin.allow_servers_modal.local_title'),
      hint: t('webui.admin.allow_servers_modal.local_hint'),
      items: r.local,
    },
  ].filter((group) => group.items.length)
})

const summary = computed(() => {
  const r = result.value
  if (!r) {
    return ''
  }
  const parts: string[] = []
  if (r.allowed.length) {
    parts.push(
      t('webui.admin.allow_servers_modal.summary_allowed', { count: formatCount(r.allowed.length) }, r.allowed.length),
    )
  }
  if (r.updated.length) {
    parts.push(
      t('webui.admin.allow_servers_modal.summary_updated', { count: formatCount(r.updated.length) }, r.updated.length),
    )
  }
  if (r.already.length) {
    parts.push(
      t('webui.admin.allow_servers_modal.summary_already', { count: formatCount(r.already.length) }, r.already.length),
    )
  }
  return parts.join(' ') || t('webui.admin.allow_servers_modal.summary_none')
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
        error.value = getErrorMessage(failure, t('webui.admin.allow_servers_modal.error_fallback'))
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
  <ModalShell
    :label="t('webui.admin.allow_servers_modal.title')"
    panel="w-full max-w-[520px]"
    @close="result ? done() : emit('close')"
  >
    <div
      v-if="result"
      class="flex max-h-full w-full flex-col overflow-hidden rounded-tile bg-surface"
      data-allow-result
    >
      <header class="flex h-16 shrink-0 items-center justify-between gap-3 border-b border-line pr-3 pl-7">
        <h2 class="truncate font-display text-title-sm">{{ t('webui.admin.allow_servers_modal.title') }}</h2>
        <IconButton icon="close" :label="t('webui.common.close')" @click="done" />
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
        <button type="button" :class="primaryButton" @click="done">{{ t('webui.common.done') }}</button>
      </footer>
    </div>
    <form
      v-else
      class="flex max-h-full w-full flex-col overflow-hidden rounded-tile bg-surface"
      @submit.prevent="submit"
    >
      <header class="flex h-16 shrink-0 items-center justify-between gap-3 border-b border-line pr-3 pl-7">
        <h2 class="truncate font-display text-title-sm">{{ t('webui.admin.allow_servers_modal.title') }}</h2>
        <IconButton icon="close" :label="t('webui.common.close')" @click="emit('close')" />
      </header>
      <div class="flex min-h-0 flex-col gap-4 overflow-y-auto px-7 py-5">
        <p class="text-body text-ink-soft">{{ t('webui.admin.allow_servers_modal.intro') }}</p>
        <FormField
          :label="t('webui.admin.allow_servers_modal.servers_label')"
          for="allow-domains"
          :count="entries.length"
          :max="MAX"
          :error="tooMany ? t('webui.admin.allow_servers_modal.too_many', { max: MAX }) : ''"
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
          {{ t('webui.admin.allow_servers_modal.format_hint') }}
        </p>
        <label class="flex items-start gap-3">
          <input v-model="subdomains" type="checkbox" class="mt-1 accent-ink" data-allow-subdomains />
          <span class="flex flex-col">
            <span class="font-semibold">{{ t('webui.admin.allow_servers_modal.subdomains_label') }}</span>
            <span class="text-small text-mute">
              {{ t('webui.admin.allow_servers_modal.subdomains_hint') }}
            </span>
          </span>
        </label>
      </div>
      <footer class="flex shrink-0 flex-wrap items-center justify-end gap-3 border-t border-line px-7 py-3.5">
        <span v-if="error" class="mr-auto text-caption text-like" role="alert">{{ error }}</span>
        <button type="button" :class="secondaryButton" @click="emit('close')">{{ t('webui.common.cancel') }}</button>
        <button type="submit" :class="primaryButton" :disabled="!ready || allow.isPending.value">
          {{
            allow.isPending.value
              ? t('webui.admin.allow_servers_modal.allowing')
              : t('webui.admin.allow_servers_modal.allow')
          }}
        </button>
      </footer>
    </form>
  </ModalShell>
</template>
