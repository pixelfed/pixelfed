<script setup lang="ts">
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import FormField from '@/components/FormField.vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import SegmentedTabs from '@/components/SegmentedTabs.vue'
import SwitchRow from '@/components/SwitchRow.vue'
import { useCreateSignupRules } from '@/composables/useAdminSignups'
import { getErrorData, getErrorMessage } from '@/lib/http'
import type { SignupExpiry, SignupMatchType, SignupRuleCreated, SignupRuleType } from '@/types/admin'
import { RULE_TYPE_LABELS, SIGNUP_EXPIRY_OPTIONS, SIGNUP_MATCH_HINTS, SIGNUP_RULE_FIELDS } from '@/utils/admin'
import { inputClass, primaryButton, secondaryButton, selectClass, textareaClass } from '@/utils/form'
import { pluralize } from '@/utils/format'

const props = withDefaults(
  defineProps<{
    types: SignupRuleType[]
    exactTypes: SignupRuleType[]
    loginTypes: SignupRuleType[]
    initialType?: SignupRuleType
    initialPatterns?: string
  }>(),
  {
    initialType: 'email_domain',
    initialPatterns: '',
  },
)

const emit = defineEmits<{
  close: []
  added: [count: number]
}>()

const MATCH_OPTIONS: { key: SignupMatchType; label: string }[] = [
  { key: 'exact', label: 'Exact' },
  { key: 'wildcard', label: 'Wildcard' },
  { key: 'regex', label: 'Regex' },
]

const create = useCreateSignupRules()

const type = ref<SignupRuleType>(props.initialType)
const matchType = ref<SignupMatchType>('exact')
const patterns = ref(props.initialPatterns)
const note = ref('')
const expires = ref<SignupExpiry>('never')
const blockLogins = ref(false)
const error = ref('')
const rejected = ref<{ pattern: string; error: string }[]>([])
const addedSoFar = ref(0)
const patternsEl = ref<HTMLTextAreaElement | null>(null)

const lines = computed(() =>
  patterns.value
    .split(/\r\n|\r|\n/)
    .map((line) => line.trim())
    .filter((line) => line !== '' && !line.startsWith('#')),
)
const exact = computed(() => props.exactTypes.includes(type.value))
const canBlockLogins = computed(() => props.loginTypes.includes(type.value))
const field = computed(() => SIGNUP_RULE_FIELDS[type.value])
const hint = computed(() => (exact.value ? field.value.hint : SIGNUP_MATCH_HINTS[matchType.value] || field.value.hint))
const submitLabel = computed(() =>
  lines.value.length > 1 ? `Add ${pluralize(lines.value.length, 'rule', 'rules')}` : 'Add rule',
)

watch(type, () => {
  if (exact.value) {
    matchType.value = 'exact'
  }
  if (!canBlockLogins.value) {
    blockLogins.value = false
  }
})

function submit() {
  if (!lines.value.length || create.isPending.value) {
    return
  }
  error.value = ''
  rejected.value = []
  create.mutate(
    {
      type: type.value,
      match_type: exact.value ? 'exact' : matchType.value,
      patterns: lines.value.join('\n'),
      note: note.value.trim(),
      expires: expires.value,
      block_logins: canBlockLogins.value && blockLogins.value,
    },
    {
      onSuccess: (result) => {
        addedSoFar.value += result.added
        if (!result.rejected.length) {
          emit('added', addedSoFar.value)
          return
        }
        rejected.value = result.rejected
        patterns.value = result.rejected.map((item) => item.pattern).join('\n')
        error.value = `Added ${pluralize(result.added, 'rule', 'rules')}. Fix the ones below and try again.`
      },
      onError: (failure) => {
        const data = getErrorData<SignupRuleCreated & { message: string }>(failure)
        rejected.value = data.rejected ?? []
        error.value = getErrorMessage(failure, 'The rule could not be added.')
      },
    },
  )
}

function close() {
  if (addedSoFar.value > 0) {
    emit('added', addedSoFar.value)
  } else {
    emit('close')
  }
}

onMounted(() => {
  if (props.initialPatterns) {
    nextTick(() => patternsEl.value?.focus())
  }
})
</script>

<template>
  <ModalShell label="Add a signup rule" panel="w-full max-w-[560px]" @close="close">
    <form class="flex max-h-full w-full flex-col overflow-hidden rounded-tile bg-surface" @submit.prevent="submit">
      <header class="flex h-16 shrink-0 items-center justify-between gap-3 border-b border-line pr-3 pl-7">
        <h2 class="truncate font-display text-title-sm">Add a signup rule</h2>
        <IconButton icon="close" label="Close" @click="close" />
      </header>
      <div class="flex min-h-0 flex-col gap-4 overflow-y-auto px-7 py-5">
        <p class="m-0 text-body text-ink-soft">Signups that match are stopped before an account is created.</p>
        <div class="grid gap-3 sm:grid-cols-2">
          <FormField label="Block by" for="rule-type">
            <select id="rule-type" v-model="type" :class="selectClass">
              <option v-for="option in types" :key="option" :value="option">{{ RULE_TYPE_LABELS[option] }}</option>
            </select>
          </FormField>
          <FormField label="Ends" for="rule-expires">
            <select id="rule-expires" v-model="expires" :class="selectClass">
              <option v-for="option in SIGNUP_EXPIRY_OPTIONS" :key="option.key" :value="option.key">
                {{ option.label }}
              </option>
            </select>
          </FormField>
        </div>
        <SegmentedTabs v-if="!exact" v-model="matchType" :options="MATCH_OPTIONS" label="How to match" variant="pill" />
        <FormField label="Patterns, one per line" for="rule-patterns">
          <textarea
            id="rule-patterns"
            ref="patternsEl"
            v-model="patterns"
            rows="5"
            spellcheck="false"
            autocomplete="off"
            :placeholder="field.placeholder"
            :class="textareaClass"
            class="resize-y font-mono text-[14px]"
          />
        </FormField>
        <p class="-mt-2 text-small text-mute">{{ hint }}</p>
        <FormField label="Note" for="rule-note">
          <input
            id="rule-note"
            v-model="note"
            type="text"
            maxlength="490"
            placeholder="Why this rule exists, for other staff"
            :class="inputClass"
          />
        </FormField>
        <SwitchRow
          v-if="canBlockLogins"
          v-model="blockLogins"
          label="Stop sign ins too"
          hint="Existing accounts that match cannot sign in. Admins can always sign in."
        />
        <div v-if="rejected.length" class="flex flex-col gap-1.5 rounded-[18px] bg-tile px-[18px] py-3.5" role="alert">
          <span class="text-small font-semibold"
            >{{ pluralize(rejected.length, 'pattern was', 'patterns were') }} not added</span
          >
          <ul class="m-0 flex list-none flex-col gap-1 p-0 text-small">
            <li v-for="item in rejected" :key="item.pattern" class="break-words">
              <span class="font-mono font-semibold">{{ item.pattern }}</span>
              <span class="text-mute"> {{ item.error }}</span>
            </li>
          </ul>
        </div>
      </div>
      <footer class="flex shrink-0 flex-wrap items-center justify-end gap-3 border-t border-line px-7 py-3.5">
        <span v-if="error" class="mr-auto text-caption text-like" role="alert">{{ error }}</span>
        <button type="button" :class="secondaryButton" @click="close">{{ addedSoFar ? 'Done' : 'Cancel' }}</button>
        <button type="submit" :class="primaryButton" :disabled="!lines.length || create.isPending.value">
          {{ create.isPending.value ? 'Adding' : submitLabel }}
        </button>
      </footer>
    </form>
  </ModalShell>
</template>
