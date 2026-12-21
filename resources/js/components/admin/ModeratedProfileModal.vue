<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import Avatar from '@/components/Avatar.vue'
import EmojiText from '@/components/EmojiText.vue'
import FormField from '@/components/FormField.vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import AdminSwitch from '@/components/admin/AdminSwitch.vue'
import SensitiveLabelsFields from '@/components/admin/SensitiveLabelsFields.vue'
import {
  useCreateModeratedProfile,
  useDeleteModeratedProfile,
  useUpdateModeratedProfile,
} from '@/composables/useAdminFederation'
import { getErrorMessage } from '@/lib/http'
import type { ModeratedProfile } from '@/types/admin'
import type { SensitiveLabel } from '@/types/pixelfed'
import { dangerButton, inputClass, primaryButton, secondaryButton, textareaClass } from '@/utils/form'
import { sameSensitiveLabels } from '@/utils/sensitiveProfile'

type Rule = 'blocked' | 'sensitive' | 'unlisted'

const props = withDefaults(
  defineProps<{
    profile?: ModeratedProfile | null
    domain?: string
  }>(),
  {
    profile: null,
    domain: '',
  },
)

const emit = defineEmits<{
  close: []
  saved: [profile: ModeratedProfile, message: string]
  removed: [profile: ModeratedProfile]
}>()

const { t } = useI18n()
const RULES = computed<{ key: Rule; label: string; hint: string }[]>(() => [
  {
    key: 'blocked',
    label: t('webui.common.block'),
    hint: t('webui.admin.moderated_profile_modal.rule_blocked_hint'),
  },
  {
    key: 'sensitive',
    label: t('webui.admin.moderated_profile_modal.rule_sensitive'),
    hint: t('webui.admin.moderated_profile_modal.rule_sensitive_hint'),
  },
  {
    key: 'unlisted',
    label: t('webui.admin.moderated_profile_modal.rule_unlisted'),
    hint: t('webui.admin.moderated_profile_modal.rule_unlisted_hint'),
  },
])
const create = useCreateModeratedProfile()
const update = useUpdateModeratedProfile()
const remove = useDeleteModeratedProfile()

const account = ref('')
const rules = ref<Record<Rule, boolean>>({
  blocked: props.profile?.blocked ?? false,
  sensitive: props.profile?.sensitive ?? !props.profile,
  unlisted: props.profile?.unlisted ?? false,
})
const note = ref(props.profile?.note ?? '')
const labeled = ref(!!props.profile?.sensitive_profile)
const labels = ref<SensitiveLabel[]>([...(props.profile?.sensitive_profile?.labels ?? [])])
const labelNote = ref(props.profile?.sensitive_profile?.note ?? '')
const error = ref('')
const confirmingRemove = ref(false)

const editing = computed(() => !!props.profile)
const title = computed(() =>
  editing.value
    ? t('webui.admin.moderated_profile_modal.title_edit')
    : t('webui.admin.moderated_profile_modal.title_add'),
)
const pending = computed(() => create.isPending.value || update.isPending.value || remove.isPending.value)
const anyRule = computed(() => rules.value.blocked || rules.value.sensitive || rules.value.unlisted || labeled.value)
const labelsMissing = computed(() => {
  if (!labeled.value || rules.value.blocked) {
    return ''
  }
  if (labels.value.length === 0) {
    return t('webui.admin.moderated_profile_modal.labels_missing')
  }
  return labels.value.includes('other') && !labelNote.value.trim()
    ? t('webui.admin.moderated_profile_modal.other_missing')
    : ''
})
const labelsDirty = computed(() => {
  const current = props.profile?.sensitive_profile ?? null
  if (!labeled.value || rules.value.blocked) {
    return !!current
  }
  if (!current) {
    return true
  }
  return !sameSensitiveLabels(labels.value, current.labels) || (current.note ?? '') !== noteFor(labels.value)
})
const blocking = computed(() => rules.value.blocked && !props.profile?.blocked)
const placeholder = computed(() => (props.domain ? `@name@${props.domain}` : '@name@server.example'))
const dirty = computed(() => {
  const p = props.profile
  if (!p) {
    return true
  }
  return (
    p.blocked !== rules.value.blocked ||
    p.sensitive !== rules.value.sensitive ||
    p.unlisted !== rules.value.unlisted ||
    (p.note ?? '') !== note.value.trim() ||
    labelsDirty.value
  )
})
const ready = computed(
  () => anyRule.value && dirty.value && !labelsMissing.value && (editing.value || account.value.trim() !== ''),
)

function noteFor(picked: SensitiveLabel[]): string {
  return picked.includes('other') ? labelNote.value.trim() : ''
}

function toggleRule(key: Rule) {
  if (key === 'sensitive' && labeled.value && !rules.value.blocked) {
    return
  }
  rules.value[key] = !rules.value[key]
}

function toggleLabeled() {
  labeled.value = !labeled.value
  if (labeled.value) {
    rules.value.sensitive = true
  }
}

function submit() {
  if (!ready.value || pending.value) {
    return
  }
  error.value = ''
  const label = labeled.value && !rules.value.blocked
  const input = {
    ...rules.value,
    sensitive: rules.value.sensitive || label,
    note: note.value.trim() || null,
    sensitive_profile: label,
    ...(label ? { labels: labels.value, label_note: noteFor(labels.value) || null } : {}),
  }
  const handlers = {
    onSuccess: (saved: ModeratedProfile) =>
      emit(
        'saved',
        saved,
        blocking.value
          ? t('webui.admin.moderated_profile_modal.blocked_notice', {
              name: saved.acct ?? t('webui.admin.moderated_profile_modal.fallback_name'),
            })
          : t('webui.admin.moderated_profile_modal.saved_notice'),
      ),
    onError: (failure: unknown) => {
      error.value = getErrorMessage(failure, t('webui.admin.moderated_profile_modal.save_failed'))
    },
  }
  if (props.profile) {
    update.mutate({ id: props.profile.id, input }, handlers)
  } else {
    create.mutate({ ...input, account: account.value.trim() }, handlers)
  }
}

function removeRules() {
  const profile = props.profile
  if (!profile || pending.value) {
    return
  }
  error.value = ''
  remove.mutate(profile, {
    onSuccess: () => emit('removed', profile),
    onError: (failure) => {
      error.value = getErrorMessage(failure, t('webui.admin.moderated_profile_modal.remove_failed'))
    },
  })
}
</script>

<template>
  <ModalShell :label="title" panel="w-full max-w-[520px]" @close="emit('close')">
    <form class="flex max-h-full w-full flex-col overflow-hidden rounded-tile bg-surface" @submit.prevent="submit">
      <header class="flex h-16 shrink-0 items-center justify-between gap-3 border-b border-line pr-3 pl-7">
        <h2 class="truncate font-display text-title-sm">{{ title }}</h2>
        <IconButton icon="close" :label="t('webui.common.close')" @click="emit('close')" />
      </header>
      <div class="flex min-h-0 flex-col gap-4 overflow-y-auto px-7 py-5">
        <div v-if="profile" class="flex items-center gap-3">
          <Avatar :src="profile.avatar" :name="profile.acct ?? ''" :size="44" />
          <span class="flex min-w-0 flex-col leading-tight">
            <span class="truncate font-semibold">
              <EmojiText v-if="profile.name" :text="profile.name" :emojis="profile.emojis" />
              <template v-else>{{ profile.acct || profile.url }}</template>
            </span>
            <span class="truncate text-small text-mute">
              @{{ profile.acct ?? profile.domain }}
              <template v-if="profile.removed">{{ t('webui.admin.moderated_profile_modal.removed_here') }}</template>
            </span>
          </span>
        </div>
        <FormField v-else :label="t('webui.common.profile')" for="moderated-account">
          <input
            id="moderated-account"
            v-model="account"
            type="text"
            autocomplete="off"
            autocapitalize="off"
            spellcheck="false"
            :placeholder="t('webui.admin.moderated_profile_modal.placeholder', { handle: placeholder })"
            :class="inputClass"
          />
        </FormField>
        <div class="flex flex-col">
          <div v-for="rule in RULES" :key="rule.key" class="flex items-center gap-3.5 border-t border-line py-3">
            <span class="flex flex-1 flex-col">
              <span class="font-semibold">{{ rule.label }}</span>
              <span class="text-small text-mute">
                {{
                  rule.key === 'sensitive' && labeled && !rules.blocked
                    ? t('webui.admin.moderated_profile_modal.sensitive_locked')
                    : rule.hint
                }}
              </span>
            </span>
            <AdminSwitch
              :checked="rules[rule.key] || (rule.key === 'sensitive' && labeled && !rules.blocked)"
              :label="rule.label"
              :disabled="rule.key === 'sensitive' && labeled && !rules.blocked"
              @toggle="toggleRule(rule.key)"
            />
          </div>
          <div v-if="!rules.blocked" class="flex flex-col gap-3 border-t border-line py-3" data-sensitive-rule>
            <div class="flex items-center gap-3.5">
              <span class="flex flex-1 flex-col">
                <span class="font-semibold">{{ t('webui.admin.moderated_profile_modal.sensitive_profile') }}</span>
                <span class="text-small text-mute">
                  {{ t('webui.admin.moderated_profile_modal.sensitive_profile_hint') }}
                </span>
              </span>
              <AdminSwitch
                :checked="labeled"
                :label="t('webui.admin.moderated_profile_modal.sensitive_profile')"
                @toggle="toggleLabeled"
              />
            </div>
            <SensitiveLabelsFields
              v-if="labeled"
              v-model:labels="labels"
              v-model:note="labelNote"
              id-prefix="moderated-labels"
            />
          </div>
        </div>
        <p v-if="blocking" class="m-0 rounded-[18px] bg-tile px-4 py-3 text-small" role="note">
          {{ t('webui.admin.moderated_profile_modal.block_warning') }}
        </p>
        <FormField
          :label="t('webui.admin.moderated_profile_modal.note_label')"
          for="moderated-note"
          :count="note.length"
          :max="500"
        >
          <textarea id="moderated-note" v-model="note" rows="2" maxlength="500" :class="textareaClass" />
        </FormField>
        <div v-if="profile" class="flex flex-wrap items-center gap-3 border-t border-line pt-3">
          <template v-if="confirmingRemove">
            <span class="flex-1 text-small text-ink-soft">
              {{ t('webui.admin.moderated_profile_modal.remove_confirm') }}
            </span>
            <button type="button" :class="secondaryButton" @click="confirmingRemove = false">
              {{ t('webui.admin.moderated_profile_modal.keep') }}
            </button>
            <button type="button" :class="dangerButton" :disabled="pending" @click="removeRules">
              {{ remove.isPending.value ? t('webui.common.removing') : t('webui.common.remove') }}
            </button>
          </template>
          <button
            v-else
            type="button"
            class="inline-flex min-h-touch items-center text-small font-semibold text-like"
            @click="confirmingRemove = true"
          >
            {{ t('webui.admin.moderated_profile_modal.remove_rules') }}
          </button>
        </div>
      </div>
      <footer class="flex shrink-0 flex-wrap items-center justify-end gap-3 border-t border-line px-7 py-3.5">
        <span v-if="error" class="mr-auto text-caption text-like" role="alert">{{ error }}</span>
        <span v-else-if="!anyRule" class="mr-auto text-caption text-mute">
          {{ t('webui.admin.moderated_profile_modal.pick_rule') }}
        </span>
        <span v-else-if="labelsMissing" class="mr-auto text-caption text-mute">{{ labelsMissing }}</span>
        <button type="button" :class="secondaryButton" @click="emit('close')">{{ t('webui.common.cancel') }}</button>
        <button type="submit" :class="blocking ? dangerButton : primaryButton" :disabled="!ready || pending">
          {{
            create.isPending.value || update.isPending.value
              ? t('webui.common.saving')
              : blocking
                ? t('webui.admin.moderated_profile_modal.block_and_save')
                : t('webui.common.save')
          }}
        </button>
      </footer>
    </form>
  </ModalShell>
</template>
