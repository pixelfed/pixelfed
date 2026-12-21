<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import AdminSwitchRow from '@/components/admin/AdminSwitchRow.vue'
import FormField from '@/components/FormField.vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import {
  useAllOnboardingTemplates,
  useDeleteOnboardingTemplate,
  useOrderOnboardingTemplates,
  useSaveOnboardingTemplate,
} from '@/composables/useAdminTools'
import { getErrorMessage, getValidationErrors } from '@/lib/http'
import type { OnboardingTemplate } from '@/types/admin'
import { inputClass, primaryButton, secondaryButton, textareaClass } from '@/utils/form'

const emit = defineEmits<{ close: [] }>()

const { t } = useI18n()
const templates = useAllOnboardingTemplates(true)
const save = useSaveOnboardingTemplate()
const remove = useDeleteOnboardingTemplate()
const order = useOrderOnboardingTemplates()

const editing = ref<OnboardingTemplate | 'new' | null>(null)
const name = ref('')
const description = ref('')
const content = ref('')
const active = ref(true)
const error = ref('')
const fieldErrors = ref<Record<string, string>>({})
const confirmingDelete = ref(false)
const notice = ref('')

const rows = computed(() => templates.data.value ?? [])
const busy = computed(() => save.isPending.value || remove.isPending.value || order.isPending.value)
const ready = computed(() => name.value.trim().length > 0 && content.value.trim().length >= 5)

function open(template: OnboardingTemplate | 'new') {
  editing.value = template
  const current = template === 'new' ? null : template
  name.value = current?.name ?? ''
  description.value = current?.description ?? ''
  content.value = current?.content ?? ''
  active.value = current?.active ?? true
  error.value = ''
  fieldErrors.value = {}
  confirmingDelete.value = false
}

function submit() {
  if (!ready.value || busy.value || !editing.value) {
    return
  }
  const id = editing.value === 'new' ? null : editing.value.id
  error.value = ''
  fieldErrors.value = {}
  save.mutate(
    {
      id,
      input: {
        name: name.value.trim(),
        description: description.value.trim() || null,
        content: content.value.trim(),
        active: active.value,
      },
    },
    {
      onSuccess: (saved) => {
        notice.value = id
          ? t('webui.admin.onboarding_templates_modal.saved_notice', { name: saved.name })
          : t('webui.admin.onboarding_templates_modal.added_notice', { name: saved.name })
        editing.value = null
      },
      onError: (failure) => {
        const errors = getValidationErrors(failure)
        fieldErrors.value = Object.fromEntries(Object.entries(errors).map(([key, value]) => [key, value[0] ?? '']))
        error.value = Object.keys(fieldErrors.value).length
          ? ''
          : getErrorMessage(failure, t('webui.admin.onboarding_templates_modal.save_failed'))
      },
    },
  )
}

function deleteIt() {
  const target = editing.value
  if (!target || target === 'new' || busy.value) {
    return
  }
  remove.mutate(target.id, {
    onSuccess: () => {
      notice.value = t('webui.admin.onboarding_templates_modal.deleted_notice', { name: target.name })
      editing.value = null
    },
    onError: (failure) =>
      (error.value = getErrorMessage(failure, t('webui.admin.onboarding_templates_modal.delete_failed'))),
  })
}

function move(index: number, by: -1 | 1) {
  const ids = rows.value.map((row) => row.id)
  const target = index + by
  if (target < 0 || target >= ids.length || busy.value) {
    return
  }
  ;[ids[index], ids[target]] = [ids[target], ids[index]]
  order.mutate(ids, {
    onError: (failure) =>
      (notice.value = getErrorMessage(failure, t('webui.admin.onboarding_templates_modal.order_failed'))),
  })
}
</script>

<template>
  <ModalShell
    :label="t('webui.admin.onboarding_templates_modal.title')"
    panel="w-full max-w-[680px]"
    @close="emit('close')"
  >
    <div class="flex max-h-full w-full flex-col overflow-hidden rounded-tile bg-surface">
      <header class="flex h-16 shrink-0 items-center justify-between gap-3 border-b border-line pr-3 pl-7">
        <h2 class="truncate font-display text-title-sm">
          {{
            editing === 'new'
              ? t('webui.admin.onboarding_templates_modal.new_template')
              : editing
                ? t('webui.admin.onboarding_templates_modal.edit_title', { name: editing.name })
                : t('webui.admin.onboarding_templates_modal.title')
          }}
        </h2>
        <IconButton icon="close" :label="t('webui.common.close')" @click="emit('close')" />
      </header>

      <form v-if="editing" class="flex min-h-0 flex-col overflow-hidden" @submit.prevent="submit">
        <div class="flex min-h-0 flex-col gap-4 overflow-y-auto px-7 py-5">
          <FormField
            :label="t('webui.common.name')"
            for="tpl-name"
            :error="fieldErrors.name"
            :count="name.length"
            :max="30"
          >
            <input id="tpl-name" v-model="name" type="text" maxlength="30" :class="inputClass" />
          </FormField>
          <FormField
            :label="t('webui.admin.onboarding_templates_modal.description_label')"
            for="tpl-description"
            :error="fieldErrors.description"
          >
            <input id="tpl-description" v-model="description" type="text" maxlength="1000" :class="inputClass" />
          </FormField>
          <FormField
            :label="t('webui.common.message')"
            for="tpl-content"
            :error="fieldErrors.content"
            :count="content.length"
            :max="3000"
          >
            <textarea id="tpl-content" v-model="content" rows="7" maxlength="3000" :class="textareaClass" />
          </FormField>
          <div class="flex flex-col">
            <AdminSwitchRow
              v-model="active"
              :label="t('webui.admin.onboarding_templates_modal.offer_label')"
              :hint="t('webui.admin.onboarding_templates_modal.offer_hint')"
            />
          </div>
          <div v-if="editing !== 'new'" class="flex flex-wrap items-center gap-3 border-t border-line pt-3">
            <template v-if="confirmingDelete">
              <span class="flex-1 text-small text-ink-soft">
                {{ t('webui.admin.onboarding_templates_modal.delete_confirm') }}
              </span>
              <button type="button" :class="secondaryButton" @click="confirmingDelete = false">
                {{ t('webui.admin.onboarding_templates_modal.keep') }}
              </button>
              <button
                type="button"
                class="h-touch rounded-full bg-like px-6 text-[15px] font-semibold text-white disabled:opacity-40"
                :disabled="busy"
                @click="deleteIt"
              >
                {{ remove.isPending.value ? t('webui.common.deleting') : t('webui.common.delete') }}
              </button>
            </template>
            <button
              v-else
              type="button"
              class="inline-flex min-h-touch items-center text-small font-semibold text-like"
              @click="confirmingDelete = true"
            >
              {{ t('webui.admin.onboarding_templates_modal.delete_template') }}
            </button>
          </div>
        </div>
        <footer class="flex shrink-0 flex-wrap items-center justify-end gap-3 border-t border-line px-7 py-3.5">
          <span v-if="error" class="mr-auto text-caption text-like" role="alert">{{ error }}</span>
          <button type="button" :class="secondaryButton" @click="editing = null">{{ t('webui.common.back') }}</button>
          <button type="submit" :class="primaryButton" :disabled="!ready || busy">
            {{
              save.isPending.value
                ? t('webui.common.saving')
                : editing === 'new'
                  ? t('webui.common.add')
                  : t('webui.common.save')
            }}
          </button>
        </footer>
      </form>

      <template v-else>
        <div class="flex min-h-0 flex-col gap-3 overflow-y-auto px-7 py-5">
          <p class="m-0 text-small text-mute">
            {{ t('webui.admin.onboarding_templates_modal.intro') }}
          </p>
          <p v-if="notice" role="status" class="m-0 rounded-full bg-tile px-4 py-2 text-small font-semibold">
            {{ notice }}
          </p>
          <div v-if="templates.isPending.value" class="flex flex-col gap-2" aria-busy="true">
            <div v-for="n in 3" :key="n" class="h-[64px] rounded-[16px] bg-tile" />
          </div>
          <p v-else-if="!rows.length" class="m-0 rounded-[20px] bg-tile px-5 py-6 text-body text-mute">
            {{ t('webui.admin.onboarding_templates_modal.empty') }}
          </p>
          <ul
            v-else
            class="m-0 flex list-none flex-col p-0"
            :aria-label="t('webui.admin.onboarding_templates_modal.list_label')"
          >
            <li
              v-for="(template, index) in rows"
              :key="template.id"
              class="flex items-center gap-2 border-b border-line py-3"
            >
              <span class="flex min-w-0 flex-1 flex-col leading-tight">
                <span class="flex items-center gap-2">
                  <span class="truncate font-semibold">{{ template.name }}</span>
                  <span
                    v-if="!template.active"
                    class="shrink-0 rounded-full bg-tile px-2 text-[11px] font-semibold text-mute"
                  >
                    {{ t('webui.common.off') }}
                  </span>
                </span>
                <span class="line-clamp-2 text-small text-mute">{{ template.description || template.content }}</span>
              </span>
              <span class="flex shrink-0 items-center">
                <IconButton
                  icon="chevron-down"
                  :label="t('webui.admin.onboarding_templates_modal.move_up', { name: template.name })"
                  :size="18"
                  class="rotate-180"
                  :disabled="index === 0 || busy"
                  @click="move(index, -1)"
                />
                <IconButton
                  icon="chevron-down"
                  :label="t('webui.admin.onboarding_templates_modal.move_down', { name: template.name })"
                  :size="18"
                  :disabled="index === rows.length - 1 || busy"
                  @click="move(index, 1)"
                />
              </span>
              <button
                type="button"
                class="h-9 shrink-0 rounded-full bg-tile px-4 text-caption font-semibold"
                :aria-label="t('webui.admin.onboarding_templates_modal.edit_title', { name: template.name })"
                @click="open(template)"
              >
                {{ t('webui.common.edit') }}
              </button>
            </li>
          </ul>
        </div>
        <footer class="flex shrink-0 flex-wrap items-center justify-end gap-3 border-t border-line px-7 py-3.5">
          <button type="button" :class="secondaryButton" @click="emit('close')">{{ t('webui.common.done') }}</button>
          <button type="button" :class="primaryButton" @click="open('new')">
            {{ t('webui.admin.onboarding_templates_modal.new_template') }}
          </button>
        </footer>
      </template>
    </div>
  </ModalShell>
</template>
