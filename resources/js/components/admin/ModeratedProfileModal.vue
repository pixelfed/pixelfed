<script setup lang="ts">
import { computed, ref } from 'vue'
import Avatar from '@/components/Avatar.vue'
import EmojiText from '@/components/EmojiText.vue'
import FormField from '@/components/FormField.vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import AdminSwitch from '@/components/admin/AdminSwitch.vue'
import {
  useCreateModeratedProfile,
  useDeleteModeratedProfile,
  useUpdateModeratedProfile,
} from '@/composables/useAdminFederation'
import { getErrorMessage } from '@/lib/http'
import type { ModeratedProfile } from '@/types/admin'
import { dangerButton, inputClass, primaryButton, secondaryButton, textareaClass } from '@/utils/form'

type Rule = 'blocked' | 'sensitive' | 'unlisted'

const RULES: { key: Rule; label: string; hint: string }[] = [
  {
    key: 'blocked',
    label: 'Block',
    hint: 'Removes them and their posts from this server and never fetches them again.',
  },
  { key: 'sensitive', label: 'Mark posts sensitive', hint: 'Their new posts are shown behind a warning.' },
  { key: 'unlisted', label: 'Hide from public feeds', hint: 'Their new posts stay out of public and network feeds.' },
]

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
const error = ref('')
const confirmingRemove = ref(false)

const editing = computed(() => !!props.profile)
const title = computed(() => (editing.value ? 'Profile rules' : 'Add profile rules'))
const pending = computed(() => create.isPending.value || update.isPending.value || remove.isPending.value)
const anyRule = computed(() => rules.value.blocked || rules.value.sensitive || rules.value.unlisted)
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
    (p.note ?? '') !== note.value.trim()
  )
})
const ready = computed(() => anyRule.value && dirty.value && (editing.value || account.value.trim() !== ''))

function submit() {
  if (!ready.value || pending.value) {
    return
  }
  error.value = ''
  const input = { ...rules.value, note: note.value.trim() || null }
  const handlers = {
    onSuccess: (saved: ModeratedProfile) =>
      emit('saved', saved, blocking.value ? `@${saved.acct ?? 'profile'} is blocked.` : 'Rules saved.'),
    onError: (failure: unknown) => {
      error.value = getErrorMessage(failure, 'The rules could not be saved.')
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
      error.value = getErrorMessage(failure, 'The rules could not be removed.')
    },
  })
}
</script>

<template>
  <ModalShell :label="title" panel="w-full max-w-[520px]" @close="emit('close')">
    <form class="flex max-h-full w-full flex-col overflow-hidden rounded-tile bg-surface" @submit.prevent="submit">
      <header class="flex h-16 shrink-0 items-center justify-between gap-3 border-b border-line pr-3 pl-7">
        <h2 class="truncate font-display text-title-sm">{{ title }}</h2>
        <IconButton icon="close" label="Close" @click="emit('close')" />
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
              <template v-if="profile.removed">· removed from this server</template>
            </span>
          </span>
        </div>
        <FormField v-else label="Profile" for="moderated-account">
          <input
            id="moderated-account"
            v-model="account"
            type="text"
            autocomplete="off"
            autocapitalize="off"
            spellcheck="false"
            :placeholder="`${placeholder} or a profile link`"
            :class="inputClass"
          />
        </FormField>
        <div class="flex flex-col">
          <div v-for="rule in RULES" :key="rule.key" class="flex items-center gap-3.5 border-t border-line py-3">
            <span class="flex flex-1 flex-col">
              <span class="font-semibold">{{ rule.label }}</span>
              <span class="text-small text-mute">{{ rule.hint }}</span>
            </span>
            <AdminSwitch :checked="rules[rule.key]" :label="rule.label" @toggle="rules[rule.key] = !rules[rule.key]" />
          </div>
        </div>
        <p v-if="blocking" class="m-0 rounded-[18px] bg-tile px-4 py-3 text-small" role="note">
          Blocking removes their profile, posts and follows here. This cannot be undone, even if you turn Block off
          later.
        </p>
        <FormField label="Note for staff" for="moderated-note" :count="note.length" :max="500">
          <textarea id="moderated-note" v-model="note" rows="2" maxlength="500" :class="textareaClass" />
        </FormField>
        <div v-if="profile" class="flex flex-wrap items-center gap-3 border-t border-line pt-3">
          <template v-if="confirmingRemove">
            <span class="flex-1 text-small text-ink-soft">
              Remove these rules? Warnings and feed limits on their new posts stop.
            </span>
            <button type="button" :class="secondaryButton" @click="confirmingRemove = false">Keep</button>
            <button type="button" :class="dangerButton" :disabled="pending" @click="removeRules">
              {{ remove.isPending.value ? 'Removing' : 'Remove' }}
            </button>
          </template>
          <button
            v-else
            type="button"
            class="inline-flex min-h-touch items-center text-small font-semibold text-like"
            @click="confirmingRemove = true"
          >
            Remove rules
          </button>
        </div>
      </div>
      <footer class="flex shrink-0 flex-wrap items-center justify-end gap-3 border-t border-line px-7 py-3.5">
        <span v-if="error" class="mr-auto text-caption text-like" role="alert">{{ error }}</span>
        <span v-else-if="!anyRule" class="mr-auto text-caption text-mute">Pick at least one rule.</span>
        <button type="button" :class="secondaryButton" @click="emit('close')">Cancel</button>
        <button type="submit" :class="blocking ? dangerButton : primaryButton" :disabled="!ready || pending">
          {{ create.isPending.value || update.isPending.value ? 'Saving' : blocking ? 'Block and save' : 'Save' }}
        </button>
      </footer>
    </form>
  </ModalShell>
</template>
