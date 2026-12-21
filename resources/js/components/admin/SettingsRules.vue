<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import IconButton from '@/components/IconButton.vue'

const props = defineProps<{
  max: number
  suggestions: string[]
}>()

const { t } = useI18n()
const rules = defineModel<string[]>({ required: true })

const draft = ref('')

const full = computed(() => rules.value.length >= props.max)
const unused = computed(() =>
  props.suggestions
    .filter((rule) => !rules.value.some((item) => item.trim().toLowerCase() === rule.trim().toLowerCase()))
    .slice(0, 6),
)
const draftValid = computed(() => draft.value.trim().length >= 5 && draft.value.trim().length <= 1000)

function add(text: string) {
  const rule = text.trim()
  if (rule.length < 5 || full.value) {
    return
  }
  rules.value = [...rules.value, rule]
}

function addDraft() {
  if (!draftValid.value) {
    return
  }
  add(draft.value)
  draft.value = ''
}

function update(index: number, value: string) {
  rules.value = rules.value.map((rule, i) => (i === index ? value : rule))
}

function remove(index: number) {
  rules.value = rules.value.filter((_, i) => i !== index)
}

function move(index: number, by: number) {
  const target = index + by
  if (target < 0 || target >= rules.value.length) {
    return
  }
  const next = [...rules.value]
  const [item] = next.splice(index, 1)
  next.splice(target, 0, item)
  rules.value = next
}
</script>

<template>
  <div class="flex flex-col gap-2.5">
    <ol
      v-if="rules.length"
      class="m-0 flex list-none flex-col gap-2 p-0"
      :aria-label="t('webui.admin.settings_rules.list_label')"
    >
      <li v-for="(rule, index) in rules" :key="index" class="flex flex-wrap items-start gap-2">
        <span class="mt-3 w-6 shrink-0 text-right text-small font-semibold text-mute tabular-nums">
          {{ index + 1 }}
        </span>
        <textarea
          :value="rule"
          rows="1"
          maxlength="1000"
          :aria-label="t('webui.admin.settings_rules.rule_label', { number: index + 1 })"
          class="block field-sizing-content min-h-12 min-w-[200px] flex-1 resize-none rounded-xl border border-edge bg-surface px-3.5 py-3 text-[15px] leading-[1.4] outline-none focus-visible:border-ink"
          :aria-invalid="rule.trim().length < 5"
          @input="update(index, ($event.target as HTMLTextAreaElement).value)"
        />
        <span class="ml-auto flex shrink-0 items-center">
          <IconButton
            icon="chevron-down"
            :label="t('webui.admin.settings_rules.move_up', { number: index + 1 })"
            :size="18"
            class="rotate-180 disabled:opacity-30"
            :disabled="index === 0"
            @click="move(index, -1)"
          />
          <IconButton
            icon="chevron-down"
            :label="t('webui.admin.settings_rules.move_down', { number: index + 1 })"
            :size="18"
            class="disabled:opacity-30"
            :disabled="index === rules.length - 1"
            @click="move(index, 1)"
          />
          <IconButton
            icon="close"
            :label="t('webui.admin.settings_rules.remove', { number: index + 1 })"
            :size="18"
            @click="remove(index)"
          />
        </span>
      </li>
    </ol>
    <p v-else class="m-0 rounded-[14px] bg-surface px-4 py-3 text-small text-mute">
      {{ t('webui.admin.settings_rules.empty') }}
    </p>
    <form v-if="!full" class="flex items-start gap-2 pl-8" @submit.prevent="addDraft">
      <label class="sr-only" for="settings-new-rule">{{ t('webui.admin.settings_rules.new_label') }}</label>
      <input
        id="settings-new-rule"
        v-model="draft"
        type="text"
        maxlength="1000"
        :placeholder="t('webui.admin.settings_rules.new_placeholder')"
        class="h-12 min-w-0 flex-1 rounded-xl border border-edge bg-surface px-3.5 text-[15px] outline-none placeholder:text-mute focus-visible:border-ink"
      />
      <button
        type="submit"
        class="inline-flex h-12 shrink-0 items-center rounded-full bg-surface px-5 text-[15px] font-semibold disabled:opacity-40"
        :disabled="!draftValid"
      >
        {{ t('webui.common.add') }}
      </button>
    </form>
    <p v-else class="m-0 pl-8 text-small text-mute">{{ t('webui.admin.settings_rules.full', { max }) }}</p>
    <div v-if="unused.length && !full" class="flex flex-col gap-1.5 pl-8">
      <span class="text-caption font-semibold text-mute">{{ t('webui.admin.settings_rules.suggested') }}</span>
      <div class="flex flex-wrap gap-1.5">
        <button
          v-for="rule in unused"
          :key="rule"
          type="button"
          class="rounded-full bg-surface px-3 py-1.5 text-left text-small font-semibold text-accent"
          @click="add(rule)"
        >
          + {{ rule }}
        </button>
      </div>
    </div>
  </div>
</template>
