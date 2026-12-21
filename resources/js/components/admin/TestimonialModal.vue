<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import Avatar from '@/components/Avatar.vue'
import EmojiText from '@/components/EmojiText.vue'
import FormField from '@/components/FormField.vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import { useCreateTestimonial, useDeleteTestimonial, useUpdateTestimonial } from '@/composables/useAdminFederation'
import { getErrorMessage } from '@/lib/http'
import type { DirectoryTestimonial } from '@/types/admin'
import { dangerButton, inputClass, primaryButton, secondaryButton, textareaClass } from '@/utils/form'

const props = withDefaults(
  defineProps<{
    testimonial?: DirectoryTestimonial | null
  }>(),
  {
    testimonial: null,
  },
)

const emit = defineEmits<{
  close: []
  saved: [message: string]
}>()

const { t } = useI18n()
const create = useCreateTestimonial()
const update = useUpdateTestimonial()
const remove = useDeleteTestimonial()

const username = ref('')
const body = ref(props.testimonial?.body ?? '')
const error = ref('')
const confirmingRemove = ref(false)

const editing = computed(() => !!props.testimonial)
const title = computed(() =>
  editing.value ? t('webui.admin.testimonial_modal.title_edit') : t('webui.admin.testimonial_modal.title_add'),
)
const pending = computed(() => create.isPending.value || update.isPending.value || remove.isPending.value)
const ready = computed(
  () =>
    body.value.trim().length >= 5 &&
    body.value.length <= 500 &&
    (editing.value ? body.value.trim() !== props.testimonial?.body : username.value.trim() !== ''),
)

function submit() {
  if (!ready.value || pending.value) {
    return
  }
  error.value = ''
  const handlers = {
    onSuccess: () =>
      emit(
        'saved',
        editing.value
          ? t('webui.admin.testimonial_modal.saved_notice')
          : t('webui.admin.testimonial_modal.added_notice'),
      ),
    onError: (failure: unknown) => {
      error.value = getErrorMessage(failure, t('webui.admin.testimonial_modal.save_failed'))
    },
  }
  if (props.testimonial) {
    update.mutate({ profileId: props.testimonial.profile_id, body: body.value.trim() }, handlers)
  } else {
    create.mutate({ username: username.value.trim().replace(/^@/, ''), body: body.value.trim() }, handlers)
  }
}

function removeIt() {
  const testimonial = props.testimonial
  if (!testimonial || pending.value) {
    return
  }
  remove.mutate(testimonial.profile_id, {
    onSuccess: () => emit('saved', t('webui.admin.testimonial_modal.removed_notice')),
    onError: (failure) => {
      error.value = getErrorMessage(failure, t('webui.admin.testimonial_modal.remove_failed'))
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
        <div v-if="testimonial" class="flex items-center gap-3">
          <Avatar :src="testimonial.avatar" :name="testimonial.username" :size="40" />
          <span class="flex min-w-0 flex-col leading-tight">
            <span class="truncate font-semibold">
              <EmojiText v-if="testimonial.name" :text="testimonial.name" :emojis="testimonial.emojis" />
              <template v-else>{{ testimonial.username }}</template>
            </span>
            <span class="truncate text-small text-mute">@{{ testimonial.username }}</span>
          </span>
        </div>
        <FormField v-else :label="t('webui.admin.testimonial_modal.username_label')" for="testimonial-username">
          <input
            id="testimonial-username"
            v-model="username"
            type="text"
            autocomplete="off"
            autocapitalize="off"
            spellcheck="false"
            placeholder="@username"
            :class="inputClass"
          />
        </FormField>
        <FormField
          :label="t('webui.admin.testimonial_modal.body_label')"
          for="testimonial-body"
          :count="body.length"
          :max="500"
        >
          <textarea
            id="testimonial-body"
            v-model="body"
            rows="4"
            maxlength="500"
            :placeholder="t('webui.admin.testimonial_modal.body_placeholder')"
            :class="textareaClass"
          />
        </FormField>
        <div v-if="testimonial" class="flex flex-wrap items-center gap-3 border-t border-line pt-3">
          <template v-if="confirmingRemove">
            <span class="flex-1 text-small text-ink-soft">{{ t('webui.admin.testimonial_modal.remove_confirm') }}</span>
            <button type="button" :class="secondaryButton" @click="confirmingRemove = false">
              {{ t('webui.admin.testimonial_modal.keep') }}
            </button>
            <button type="button" :class="dangerButton" :disabled="pending" @click="removeIt">
              {{ remove.isPending.value ? t('webui.common.removing') : t('webui.common.remove') }}
            </button>
          </template>
          <button
            v-else
            type="button"
            class="inline-flex min-h-touch items-center text-small font-semibold text-like"
            @click="confirmingRemove = true"
          >
            {{ t('webui.admin.testimonial_modal.remove_testimonial') }}
          </button>
        </div>
      </div>
      <footer class="flex shrink-0 flex-wrap items-center justify-end gap-3 border-t border-line px-7 py-3.5">
        <span v-if="error" class="mr-auto text-caption text-like" role="alert">{{ error }}</span>
        <button type="button" :class="secondaryButton" @click="emit('close')">{{ t('webui.common.cancel') }}</button>
        <button type="submit" :class="primaryButton" :disabled="!ready || pending">
          {{
            create.isPending.value || update.isPending.value
              ? t('webui.common.saving')
              : editing
                ? t('webui.common.save')
                : t('webui.common.add')
          }}
        </button>
      </footer>
    </form>
  </ModalShell>
</template>
