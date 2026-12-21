<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import AppIcon from '@/components/AppIcon.vue'
import FormField from '@/components/FormField.vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import SwitchRow from '@/components/SwitchRow.vue'
import { useImportRemoteEmoji } from '@/composables/useAdminContent'
import { getErrorMessage } from '@/lib/http'
import type { EmojiCategory, EmojiLimits, RemoteEmojiList } from '@/types/admin'
import { emojiBytes } from '@/utils/emoji'
import { inputClass, primaryButton, secondaryButton, textButton } from '@/utils/form'
import { formatCount } from '@/utils/format'

const LIMIT = 100

const props = defineProps<{
  list: RemoteEmojiList
  categories: EmojiCategory[]
  limits: EmojiLimits
}>()

const emit = defineEmits<{
  close: []
  imported: [added: number, skipped: number]
}>()

const { t } = useI18n()
const run = useImportRemoteEmoji()

const filter = ref('')
const picked = ref<string[]>([])
const keepCategories = ref(true)
const shrink = ref(props.limits.shrink)
const category = ref('')
const error = ref('')
const skipped = ref<{ shortcode: string; reason: string }[]>([])
const copied = ref<string[]>([])

const here = (item: { shortcode: string; exists: boolean }) => item.exists || copied.value.includes(item.shortcode)
const available = computed(() => props.list.data.filter((item) => !here(item)))
const shown = computed(() => {
  const term = filter.value.trim().toLowerCase().replace(/:/g, '')
  return term
    ? props.list.data.filter(
        (item) => item.shortcode.toLowerCase().includes(term) || (item.category ?? '').toLowerCase().includes(term),
      )
    : props.list.data
})
const shownAvailable = computed(() => shown.value.filter((item) => !here(item)))
const overLimit = computed(() => picked.value.length > LIMIT)

function toggle(code: string) {
  picked.value = picked.value.includes(code) ? picked.value.filter((item) => item !== code) : [...picked.value, code]
}

function pickShown() {
  const codes = shownAvailable.value.map((item) => item.shortcode)
  picked.value = [...new Set([...picked.value, ...codes])].slice(0, LIMIT)
}

function submit() {
  if (!picked.value.length || overLimit.value || run.isPending.value) {
    return
  }
  error.value = ''
  skipped.value = []
  const sent = [...picked.value]
  run.mutate(
    {
      domain: props.list.domain,
      shortcodes: picked.value,
      category: keepCategories.value ? '' : category.value.trim(),
      keep_categories: keepCategories.value,
      shrink: shrink.value,
    },
    {
      onSuccess: (result) => {
        const missed = result.skipped.map((item) => item.shortcode)
        copied.value = [...copied.value, ...sent.filter((code) => !missed.includes(code))]
        if (!result.skipped.length) {
          emit('imported', result.added, 0)
          return
        }
        skipped.value = result.skipped
        picked.value = []
        error.value = result.added
          ? t('webui.admin.emoji_copy_modal.copied_some', { count: formatCount(result.added) }, result.added)
          : t('webui.admin.emoji_copy_modal.copied_none')
        if (result.added) {
          emit('imported', result.added, result.skipped.length)
        }
      },
      onError: (failure) => {
        error.value = getErrorMessage(failure, t('webui.admin.emoji_copy_modal.copy_error'))
      },
    },
  )
}
</script>

<template>
  <ModalShell
    :label="t('webui.admin.emoji_copy_modal.title', { domain: list.domain })"
    panel="w-full max-w-[720px]"
    @close="emit('close')"
  >
    <form class="flex max-h-full w-full flex-col overflow-hidden rounded-tile bg-surface" @submit.prevent="submit">
      <header class="flex h-16 shrink-0 items-center justify-between gap-3 border-b border-line pr-3 pl-7">
        <h2 class="truncate font-display text-title-sm">
          {{ t('webui.admin.emoji_copy_modal.title', { domain: list.domain }) }}
        </h2>
        <IconButton icon="close" :label="t('webui.common.close')" @click="emit('close')" />
      </header>
      <div class="flex min-h-0 flex-col gap-4 overflow-y-auto px-7 py-5">
        <p class="m-0 text-body text-ink-soft">
          {{
            t('webui.admin.emoji_copy_modal.intro', {
              domain: list.domain,
              total: formatCount(list.total),
              available: formatCount(available.length),
              limit: LIMIT,
            })
          }}
        </p>
        <div class="flex flex-wrap items-center gap-2.5">
          <label
            class="flex h-10 min-w-0 flex-1 items-center gap-2 rounded-full border border-edge px-3.5 text-mute focus-within:border-ink"
          >
            <AppIcon name="search-outline" :size="16" />
            <span class="sr-only">{{ t('webui.admin.emoji_copy_modal.filter_label') }}</span>
            <input
              v-model="filter"
              type="text"
              autocomplete="off"
              spellcheck="false"
              :placeholder="t('webui.admin.emoji_copy_modal.filter_placeholder')"
              class="min-w-0 flex-1 bg-transparent text-[14px] text-ink outline-none placeholder:text-mute"
            />
          </label>
          <button type="button" :class="textButton" :disabled="!shownAvailable.length" @click="pickShown">
            {{ filter ? t('webui.admin.emoji_copy_modal.pick_these') : t('webui.admin.emoji_copy_modal.pick_all') }}
          </button>
          <button type="button" :class="textButton" :disabled="!picked.length" @click="picked = []">
            {{ t('webui.common.clear') }}
          </button>
        </div>
        <ul
          :aria-label="t('webui.admin.emoji_copy_modal.list_label')"
          class="m-0 grid max-h-[340px] list-none grid-cols-[repeat(auto-fill,minmax(96px,1fr))] gap-1.5 overflow-y-auto p-0"
        >
          <li v-for="item in shown" :key="item.shortcode">
            <button
              type="button"
              role="checkbox"
              :aria-checked="picked.includes(item.shortcode)"
              :aria-label="
                here(item)
                  ? t('webui.admin.emoji_copy_modal.already_label', { emoji: `:${item.shortcode}:` })
                  : `:${item.shortcode}:`
              "
              :disabled="here(item)"
              class="flex w-full flex-col items-center gap-1.5 rounded-[18px] px-1.5 pt-3 pb-2"
              :class="
                here(item)
                  ? 'opacity-40'
                  : picked.includes(item.shortcode)
                    ? 'bg-surface shadow-[inset_0_0_0_2px_var(--color-ink)]'
                    : 'bg-tile hover:bg-screen'
              "
              @click="toggle(item.shortcode)"
            >
              <img :src="item.url" alt="" loading="lazy" class="size-9 object-contain" />
              <span class="max-w-full truncate text-caption font-semibold">:{{ item.shortcode }}:</span>
              <span class="max-w-full truncate text-[11px] text-mute">
                {{
                  here(item)
                    ? t('webui.admin.emoji_copy_modal.already_here')
                    : (item.category ?? t('webui.admin.emoji_copy_modal.no_category'))
                }}
              </span>
            </button>
          </li>
        </ul>
        <p v-if="!shown.length" class="m-0 text-body text-mute">{{ t('webui.admin.emoji_copy_modal.no_match') }}</p>
        <SwitchRow
          v-model="keepCategories"
          :label="t('webui.admin.emoji_copy_modal.keep_categories')"
          :hint="t('webui.admin.emoji_copy_modal.keep_categories_hint')"
        />
        <SwitchRow
          v-model="shrink"
          :label="t('webui.admin.emoji_copy_modal.shrink')"
          :hint="
            shrink
              ? t(
                  limits.webp_local
                    ? 'webui.admin.emoji_copy_modal.shrink_hint_webp'
                    : 'webui.admin.emoji_copy_modal.shrink_hint_recompress',
                  {
                    size: limits.shrink_size,
                    max: emojiBytes(limits.intake),
                  },
                )
              : t('webui.admin.emoji_copy_modal.originals_hint', { max: emojiBytes(limits.ceiling) })
          "
        />
        <FormField
          v-if="!keepCategories"
          :label="t('webui.admin.emoji_copy_modal.category_label')"
          for="emoji-copy-category"
        >
          <input
            id="emoji-copy-category"
            v-model="category"
            type="text"
            list="emoji-copy-categories"
            maxlength="60"
            :placeholder="t('webui.admin.emoji_copy_modal.no_category')"
            :class="inputClass"
          />
          <datalist id="emoji-copy-categories">
            <option v-for="item in categories" :key="item.id" :value="item.name" />
          </datalist>
        </FormField>
        <div v-if="skipped.length" class="flex flex-col gap-1 rounded-[18px] bg-tile px-[18px] py-3.5" role="alert">
          <span class="text-small font-semibold">{{ t('webui.admin.emoji_copy_modal.not_copied') }}</span>
          <ul class="m-0 list-none p-0 text-small">
            <li v-for="item in skipped" :key="item.shortcode">
              <span class="font-semibold">:{{ item.shortcode }}:</span>
              <span class="text-mute">{{ item.reason }}</span>
            </li>
          </ul>
        </div>
      </div>
      <footer class="flex shrink-0 flex-wrap items-center justify-end gap-3 border-t border-line px-7 py-3.5">
        <span v-if="error || overLimit" class="mr-auto text-caption text-like" role="alert">
          {{ overLimit ? t('webui.admin.emoji_copy_modal.over_limit', { limit: LIMIT }) : error }}
        </span>
        <button type="button" :class="secondaryButton" @click="emit('close')">
          {{ skipped.length ? t('webui.common.done') : t('webui.common.cancel') }}
        </button>
        <button type="submit" :class="primaryButton" :disabled="!picked.length || overLimit || run.isPending.value">
          {{
            run.isPending.value
              ? t('webui.admin.emoji_copy_modal.copying')
              : picked.length
                ? t('webui.admin.emoji_copy_modal.copy_count', { count: formatCount(picked.length) }, picked.length)
                : t('webui.common.copy')
          }}
        </button>
      </footer>
    </form>
  </ModalShell>
</template>
