<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import FormField from '@/components/FormField.vue'
import SettingsPage from '@/components/Settings/SettingsPage.vue'
import { useLayout } from '@/composables/useLayout'
import { useLinksSettings } from '@/composables/useProfileLinks'
import { getErrorMessage, getValidationErrors } from '@/lib/http'
import type { LinkSetting } from '@/types/settings'
import { inputClass } from '@/utils/form'

const { active } = useLayout()
const links = useLinksSettings()

const form = reactive({
  website: '',
  fields: [] as { name: string; value: string }[],
})
const saved = ref(false)
const copied = ref(false)

const data = computed(() => links.data.value)
const limit = computed(() => data.value?.limit ?? 4)
const isDock = computed(() => active.value === 'dock')
const filled = computed(() => form.fields.filter((field) => field.name.trim() || field.value.trim()).length)
const errors = computed(() => getValidationErrors(links.mutation.error.value))
const failure = computed(() => {
  const error = links.mutation.error.value
  return error && Object.keys(errors.value).length === 0 ? getErrorMessage(error) : ''
})
const snippet = computed(() => `<a rel="me" href="${data.value?.profile_url ?? ''}">Pixelfed</a>`)

function savedFields() {
  const rows = (data.value?.fields ?? []).map((field) => ({ name: field.name, value: field.value }))
  while (rows.length < limit.value) {
    rows.push({ name: '', value: '' })
  }
  return rows
}

function reset() {
  form.website = data.value?.website.value ?? ''
  form.fields = savedFields()
}

const dirty = computed(() => {
  if (!data.value) {
    return false
  }
  if (form.website.trim() !== data.value.website.value) {
    return true
  }
  return JSON.stringify(compact(form.fields)) !== JSON.stringify(compact(savedFields()))
})

watch(
  data,
  (next, previous) => {
    if (next && (!previous || !dirty.value)) {
      reset()
    }
  },
  { immediate: true },
)

function compact(rows: { name: string; value: string }[]) {
  return rows.map((row) => [row.name.trim(), row.value.trim()]).filter(([name, value]) => name || value)
}

function savedState(index: number): LinkSetting | null {
  const field = data.value?.fields[index]
  const row = form.fields[index]
  if (!field || !row || row.name.trim() !== field.name || row.value.trim() !== field.value) {
    return null
  }
  return field
}

const websiteState = computed(() =>
  data.value && form.website.trim() === data.value.website.value ? data.value.website : null,
)

function host(url: string | null): string {
  if (!url) {
    return 'that page'
  }
  try {
    return new URL(url).host
  } catch {
    return 'that page'
  }
}

function problem(link: LinkSetting): string {
  if (link.error === 'unreachable') {
    return `Could not reach ${host(link.url)}`
  }
  if (link.error === 'blocked') {
    return `${host(link.url)} cannot be checked`
  }
  return `No link back found on ${host(link.url)}`
}

async function copySnippet() {
  try {
    await navigator.clipboard.writeText(snippet.value)
    copied.value = true
    setTimeout(() => {
      copied.value = false
    }, 1500)
  } catch {
    copied.value = false
  }
}

function save() {
  saved.value = false
  links.mutation.mutate(
    {
      website: form.website.trim(),
      fields: form.fields.map((field) => ({ name: field.name.trim(), value: field.value.trim() })),
    },
    {
      onSuccess: () => {
        reset()
        saved.value = true
      },
    },
  )
}

watch(form, () => {
  if (dirty.value) {
    saved.value = false
  }
})
</script>

<template>
  <SettingsPage page="Links" title="Links">
    <form aria-label="Links" class="flex flex-col gap-5" novalidate @submit.prevent="save">
      <div class="flex flex-col gap-1">
        <p class="flex items-center gap-1.5 text-[15px] font-semibold">
          <AppIcon name="checkmark-circle" :size="17" class="text-ok" />
          Get a green check
        </p>
        <p class="text-small leading-[1.45] text-mute">
          A link is verified when the page it points to links back to your profile. Your website and fields show on your
          profile and on other servers.
        </p>
      </div>

      <div v-if="links.query.isPending.value" role="status" aria-label="Loading" class="flex flex-col gap-3">
        <span v-for="n in 3" :key="n" class="h-12 animate-pulse rounded-xl bg-tile motion-reduce:animate-none" />
      </div>

      <template v-else-if="data">
        <FormField label="Website" for="links-website" :error="errors.website?.[0]">
          <input
            id="links-website"
            v-model="form.website"
            type="url"
            inputmode="url"
            autocomplete="url"
            placeholder="https://"
            :class="inputClass"
          />
          <p v-if="websiteState?.state" class="flex items-center gap-1.5 text-caption" data-link-status="website">
            <template v-if="websiteState.state === 'verified'">
              <AppIcon name="checkmark-circle" :size="14" class="text-ok" />
              <span class="font-semibold text-ok-ink">Verified</span>
            </template>
            <template v-else-if="websiteState.state === 'checking'">
              <AppIcon name="time-outline" :size="14" class="text-mute" />
              <span class="text-mute">Checking for a link back</span>
            </template>
            <template v-else>
              <AppIcon name="alert-circle-outline" :size="14" class="text-mute" />
              <span class="text-mute">{{ problem(websiteState) }}</span>
            </template>
          </p>
        </FormField>

        <fieldset class="flex flex-col gap-3" data-setting="Fields">
          <legend class="mb-1.5 text-small font-semibold text-mute">Fields · {{ filled }} of {{ limit }}</legend>
          <div v-for="(field, index) in form.fields" :key="index" class="flex flex-col gap-1.5" data-link-field>
            <div class="grid grid-cols-[100px_minmax(0,1fr)] gap-2 sm:grid-cols-[140px_minmax(0,1fr)]">
              <label :for="`links-name-${index}`" class="sr-only">Label {{ index + 1 }}</label>
              <input
                :id="`links-name-${index}`"
                v-model="field.name"
                type="text"
                placeholder="Label"
                :maxlength="data.name_max"
                :class="[inputClass, 'px-3']"
                :aria-invalid="!!errors[`fields.${index}.name`]"
              />
              <label :for="`links-value-${index}`" class="sr-only">Value {{ index + 1 }}</label>
              <input
                :id="`links-value-${index}`"
                v-model="field.value"
                type="text"
                inputmode="url"
                placeholder="https:// or text"
                :maxlength="data.value_max"
                :class="[inputClass, 'px-3']"
                :aria-invalid="!!errors[`fields.${index}.value`]"
              />
            </div>
            <p
              v-if="errors[`fields.${index}.name`] || errors[`fields.${index}.value`]"
              class="text-caption text-like"
              role="alert"
            >
              {{ errors[`fields.${index}.name`]?.[0] ?? errors[`fields.${index}.value`]?.[0] }}
            </p>
            <p v-else-if="savedState(index)?.state" class="flex items-center gap-1.5 text-caption" data-link-status>
              <template v-if="savedState(index)?.state === 'verified'">
                <AppIcon name="checkmark-circle" :size="14" class="text-ok" />
                <span class="font-semibold text-ok-ink">Verified</span>
              </template>
              <template v-else-if="savedState(index)?.state === 'checking'">
                <AppIcon name="time-outline" :size="14" class="text-mute" />
                <span class="text-mute">Checking for a link back</span>
              </template>
              <template v-else>
                <AppIcon name="alert-circle-outline" :size="14" class="text-mute" />
                <span class="text-mute">{{ problem(savedState(index)!) }}</span>
              </template>
            </p>
          </div>
        </fieldset>

        <div class="flex flex-col gap-2 rounded-xl bg-tile p-3" data-setting="Verify links">
          <p class="text-small leading-[1.45] text-ink-soft">Add this to the page you link to, then save:</p>
          <div class="flex items-center gap-2">
            <code class="min-w-0 flex-1 font-mono text-caption leading-[1.5] break-all" data-link-snippet>
              {{ snippet }}
            </code>
            <button
              type="button"
              class="inline-flex h-8 shrink-0 items-center gap-1.5 rounded-full border border-edge px-2.5 text-small font-semibold"
              data-link-copy
              @click="copySnippet"
            >
              <AppIcon :name="copied ? 'checkmark' : 'copy-outline'" :size="14" />
              {{ copied ? 'Copied' : 'Copy' }}
            </button>
          </div>
        </div>
      </template>

      <p v-else-if="links.query.isError.value" class="text-small text-like" role="alert">
        {{ getErrorMessage(links.query.error.value) }}
      </p>

      <p v-if="failure" class="text-small text-like" role="alert">{{ failure }}</p>

      <div v-if="data" class="flex items-center gap-3" :class="isDock ? 'flex-col' : 'justify-end'">
        <span v-if="saved" class="text-small text-mute" role="status">Saved.</span>
        <button
          type="submit"
          class="inline-flex items-center justify-center rounded-full bg-primary font-semibold text-on-primary disabled:opacity-40"
          :class="isDock ? 'h-[52px] w-full text-[16px]' : 'h-touch px-7 text-[15px]'"
          :disabled="!dirty || links.mutation.isPending.value"
          data-links-save
        >
          {{ links.mutation.isPending.value ? 'Saving' : 'Save' }}
        </button>
      </div>
    </form>
  </SettingsPage>
</template>
