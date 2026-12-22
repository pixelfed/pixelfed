<script setup lang="ts">
import { computed, nextTick, ref, useId } from 'vue'
import { useI18n } from 'vue-i18n'
import AppIcon from '@/components/AppIcon.vue'
import SwitchRow from '@/components/SwitchRow.vue'
import type { GroupPollDraft } from '@/types/groups'
import { POLL_LENGTHS, POLL_MAX_OPTIONS, POLL_MIN_OPTIONS, POLL_OPTION_MAX, POLL_VOTERS } from '@/utils/groupPolls'

const poll = defineModel<GroupPollDraft>({ required: true })

const emit = defineEmits<{
  remove: []
}>()

const { t } = useI18n()
const uid = useId()
const list = ref<HTMLElement | null>(null)
const hint = computed(() => {
  const found = POLL_VOTERS.find((option) => option.value === poll.value.voters)
  return found ? t(found.hint) : ''
})

function setOption(index: number, value: string) {
  poll.value.options = poll.value.options.map((option, i) => (i === index ? value : option))
}

async function addOption() {
  if (poll.value.options.length >= POLL_MAX_OPTIONS) {
    return
  }
  poll.value.options = [...poll.value.options, '']
  await nextTick()
  list.value?.querySelectorAll<HTMLInputElement>('input[data-poll-answer]')[poll.value.options.length - 1]?.focus()
}

function removeOption(index: number) {
  poll.value.options = poll.value.options.filter((_, i) => i !== index)
}
</script>

<template>
  <fieldset class="flex flex-col gap-3 @md:pl-[50px]" data-group-poll-editor>
    <legend class="sr-only">{{ t('webui.groups.group_poll_editor.legend') }}</legend>
    <div ref="list" class="flex flex-col gap-2">
      <div v-for="(option, index) in poll.options" :key="index" class="flex items-center gap-2">
        <label
          class="flex h-11 min-w-0 flex-1 items-center gap-2 rounded-xl border border-edge bg-bg px-3.5 focus-within:border-ink"
        >
          <span class="sr-only">{{ t('webui.groups.group_poll_editor.answer', { number: index + 1 }) }}</span>
          <input
            :value="option"
            type="text"
            :maxlength="POLL_OPTION_MAX"
            :placeholder="t('webui.groups.group_poll_editor.answer', { number: index + 1 })"
            class="min-w-0 flex-1 bg-transparent text-[15px] outline-none placeholder:text-mute"
            data-poll-answer
            @input="setOption(index, ($event.target as HTMLInputElement).value)"
            @keydown.enter.prevent="addOption"
          />
          <span class="shrink-0 text-micro text-mute tabular-nums" aria-hidden="true">
            {{ [...option].length }}/{{ POLL_OPTION_MAX }}
          </span>
        </label>
        <button
          v-if="poll.options.length > POLL_MIN_OPTIONS"
          type="button"
          class="flex size-9 shrink-0 items-center justify-center rounded-full text-mute hover:bg-screen hover:text-ink"
          :aria-label="t('webui.groups.group_poll_editor.remove_answer', { number: index + 1 })"
          @click="removeOption(index)"
        >
          <AppIcon name="close-circle" :size="20" />
        </button>
      </div>
      <button
        v-if="poll.options.length < POLL_MAX_OPTIONS"
        type="button"
        class="flex min-h-9 items-center gap-2 self-start text-[14px] font-semibold text-accent"
        data-poll-add-answer
        @click="addOption"
      >
        <AppIcon name="add-circle-outline" :size="19" />
        {{ t('webui.groups.group_poll_editor.add_answer') }}
        <span class="font-normal text-mute">
          {{ t('webui.groups.group_poll_editor.up_to', { count: POLL_MAX_OPTIONS }) }}
        </span>
      </button>
    </div>

    <div class="flex flex-col border-t border-line">
      <label class="flex min-h-12 items-center gap-3 border-b border-line text-[15px]">
        <AppIcon name="time-outline" :size="20" />
        <span class="flex-1">{{ t('webui.groups.group_poll_editor.length') }}</span>
        <span class="relative flex items-center">
          <select
            v-model.number="poll.expiresIn"
            class="cursor-pointer appearance-none bg-transparent py-2 pr-6 text-right font-semibold text-mute outline-none focus-visible:text-ink"
            data-poll-length
          >
            <option v-for="length in POLL_LENGTHS" :key="length.value" :value="length.value">
              {{ t(length.label, { count: length.count }, length.count) }}
            </option>
          </select>
          <AppIcon name="chevron-down" :size="15" class="pointer-events-none absolute right-0 text-mute" />
        </span>
      </label>
      <SwitchRow
        v-model="poll.multiple"
        :label="t('webui.groups.group_poll_editor.multiple')"
        class="border-b border-line"
      />
      <div class="flex flex-col gap-2 py-3" role="radiogroup" :aria-labelledby="`${uid}-voters`" data-poll-voters>
        <span :id="`${uid}-voters`" class="flex items-center gap-3 text-[15px]">
          <AppIcon name="people-outline" :size="20" />
          {{ t('webui.groups.group_poll_editor.voters_label') }}
        </span>
        <div class="flex rounded-xl bg-screen p-[3px]">
          <label
            v-for="option in POLL_VOTERS"
            :key="option.value"
            class="flex h-9 flex-1 cursor-pointer items-center justify-center gap-1.5 rounded-[9px] text-[13px] font-semibold has-focus-visible:ring-2 has-focus-visible:ring-accent"
            :class="poll.voters === option.value ? 'bg-bg text-ink shadow-sm' : 'text-mute hover:text-ink'"
          >
            <input v-model="poll.voters" type="radio" :value="option.value" :name="`${uid}-voters`" class="sr-only" />
            <AppIcon :name="option.icon" :size="15" />
            {{ t(option.label) }}
          </label>
        </div>
        <p class="text-caption text-mute" aria-live="polite">{{ hint }}</p>
      </div>
    </div>

    <button
      type="button"
      class="flex min-h-9 items-center gap-2 self-start text-[14px] font-semibold text-like"
      data-poll-remove
      @click="emit('remove')"
    >
      <AppIcon name="trash-outline" :size="17" />
      {{ t('webui.groups.group_poll_editor.remove_poll') }}
    </button>
  </fieldset>
</template>
