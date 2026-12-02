<script setup lang="ts">
import { computed, ref } from 'vue'
import FormField from '@/components/FormField.vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import { useUpdateUserDetails } from '@/composables/useAdminTools'
import { getErrorMessage, getValidationErrors } from '@/lib/http'
import type { AdminUserDetail } from '@/types/admin'
import { inputClass, primaryButton, secondaryButton, textareaClass } from '@/utils/form'

const props = defineProps<{ user: AdminUserDetail }>()

const emit = defineEmits<{
  close: []
  saved: [message: string]
}>()

const update = useUpdateUserDetails()

const name = ref(props.user.details.name)
const email = ref('')
const bio = ref(props.user.details.bio)
const website = ref(props.user.details.website)
const error = ref('')
const fieldErrors = ref<Record<string, string>>({})

const changed = computed(
  () =>
    name.value.trim() !== props.user.details.name ||
    email.value.trim() !== '' ||
    bio.value.trim() !== props.user.details.bio ||
    website.value.trim() !== props.user.details.website,
)

function submit() {
  if (!changed.value || update.isPending.value || !name.value.trim()) {
    return
  }
  error.value = ''
  fieldErrors.value = {}
  update.mutate(
    {
      id: props.user.id,
      input: {
        name: name.value.trim(),
        email: email.value.trim() || null,
        bio: bio.value.trim(),
        website: website.value.trim(),
      },
    },
    {
      onSuccess: () => emit('saved', `@${props.user.username} is updated.`),
      onError: (failure) => {
        const errors = getValidationErrors(failure)
        fieldErrors.value = Object.fromEntries(Object.entries(errors).map(([key, value]) => [key, value[0] ?? '']))
        error.value = Object.keys(fieldErrors.value).length
          ? ''
          : getErrorMessage(failure, 'The changes could not be saved.')
      },
    },
  )
}
</script>

<template>
  <ModalShell :label="`Edit @${user.username}`" panel="w-full max-w-[560px]" @close="emit('close')">
    <form class="flex max-h-full w-full flex-col overflow-hidden rounded-tile bg-surface" @submit.prevent="submit">
      <header class="flex h-16 shrink-0 items-center justify-between gap-3 border-b border-line pr-3 pl-7">
        <h2 class="truncate font-display text-title-sm">Edit @{{ user.username }}</h2>
        <IconButton icon="close" label="Close" @click="emit('close')" />
      </header>
      <div class="flex min-h-0 flex-col gap-4 overflow-y-auto px-7 py-5">
        <p class="m-0 text-small text-mute">
          Changes show on their profile right away. The username can't be changed here because other servers know the
          account by it.
        </p>
        <FormField label="Display name" for="ue-name" :error="fieldErrors.name">
          <input id="ue-name" v-model="name" type="text" maxlength="60" :class="inputClass" />
        </FormField>
        <FormField label="New email" for="ue-email" :error="fieldErrors.email">
          <input
            id="ue-email"
            v-model="email"
            type="email"
            autocomplete="off"
            :placeholder="user.email ? `Now ${user.email}` : 'No email yet'"
            :class="inputClass"
          />
        </FormField>
        <FormField label="Bio" for="ue-bio" :error="fieldErrors.bio" :count="bio.length">
          <textarea id="ue-bio" v-model="bio" rows="4" maxlength="500" :class="textareaClass" />
        </FormField>
        <FormField label="Website" for="ue-website" :error="fieldErrors.website">
          <input id="ue-website" v-model="website" type="url" placeholder="https://" :class="inputClass" />
        </FormField>
      </div>
      <footer class="flex shrink-0 flex-wrap items-center justify-end gap-3 border-t border-line px-7 py-3.5">
        <span v-if="error" class="mr-auto text-caption text-like" role="alert">{{ error }}</span>
        <button type="button" :class="secondaryButton" @click="emit('close')">Cancel</button>
        <button type="submit" :class="primaryButton" :disabled="!changed || !name.trim() || update.isPending.value">
          {{ update.isPending.value ? 'Saving' : 'Save' }}
        </button>
      </footer>
    </form>
  </ModalShell>
</template>
