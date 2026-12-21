<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import FormField from '@/components/FormField.vue'
import type { SensitiveLabel } from '@/types/pixelfed'
import { inputClass } from '@/utils/form'
import { SENSITIVE_LABELS, SENSITIVE_NOTE_MAX } from '@/utils/sensitiveProfile'

const props = defineProps<{
  idPrefix: string
}>()

const { t } = useI18n()
const labels = defineModel<SensitiveLabel[]>('labels', { required: true })
const note = defineModel<string>('note', { required: true })

const otherOn = computed(() => labels.value.includes('other'))
const noteId = computed(() => `${props.idPrefix}-other`)

function toggle(key: SensitiveLabel) {
  labels.value = labels.value.includes(key) ? labels.value.filter((item) => item !== key) : [...labels.value, key]
}
</script>

<template>
  <fieldset class="flex flex-col gap-3" data-sensitive-labels>
    <legend class="mb-2 text-small font-semibold">{{ t('webui.admin.sensitive_labels_fields.legend') }}</legend>
    <div class="grid grid-cols-1 gap-2 min-[420px]:grid-cols-2">
      <label
        v-for="item in SENSITIVE_LABELS"
        :key="item.key"
        class="flex min-h-touch cursor-pointer items-center gap-3 rounded-[14px] border border-line px-3.5"
        :class="labels.includes(item.key) && 'border-ink'"
      >
        <input
          type="checkbox"
          class="size-[18px] accent-[var(--color-ink)]"
          :checked="labels.includes(item.key)"
          :data-label="item.key"
          @change="toggle(item.key)"
        />
        <span class="font-semibold">{{ item.label }}</span>
      </label>
    </div>
    <FormField
      v-if="otherOn"
      :label="t('webui.admin.sensitive_labels_fields.note_label')"
      :for="noteId"
      :count="note.length"
      :max="SENSITIVE_NOTE_MAX"
    >
      <input
        :id="noteId"
        v-model="note"
        type="text"
        autocomplete="off"
        :maxlength="SENSITIVE_NOTE_MAX"
        :placeholder="t('webui.admin.sensitive_labels_fields.note_placeholder')"
        :class="inputClass"
      />
      <span class="text-caption text-mute">{{ t('webui.admin.sensitive_labels_fields.note_hint') }}</span>
    </FormField>
  </fieldset>
</template>
