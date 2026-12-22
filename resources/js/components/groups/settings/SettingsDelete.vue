<script setup lang="ts">
import { computed, ref } from 'vue'
import { I18nT, useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import { useDeleteGroup } from '@/composables/useGroupAdmin'
import { getErrorMessage } from '@/lib/http'
import type { Group } from '@/types/groups'
import { inputClass } from '@/utils/form'
import { formatCount } from '@/utils/format'
const { t } = useI18n()

const props = defineProps<{
  group: Group
}>()

const router = useRouter()
const remove = useDeleteGroup()
const typed = ref('')

const matches = computed(() => typed.value.trim() === props.group.name)

function submit() {
  if (!matches.value || remove.isPending.value) {
    return
  }
  remove.mutate(
    { id: props.group.id, name: typed.value.trim() },
    {
      onSuccess: () => {
        router.replace({ name: 'groups' })
      },
    },
  )
}
</script>

<template>
  <form class="flex flex-col gap-5" @submit.prevent="submit">
    <div class="flex flex-col gap-2 rounded-tile border border-like/40 px-5 py-4">
      <p class="font-semibold">{{ t('webui.groups.settings_delete.warning_title') }}</p>
      <p class="text-[15px] text-pretty text-ink-soft">
        {{
          t(
            'webui.groups.settings_delete.warning_text',
            { name: group.name, count: formatCount(group.member_count) },
            group.member_count,
          )
        }}
      </p>
    </div>

    <label class="flex flex-col gap-2">
      <I18nT
        keypath="webui.groups.settings_delete.confirm_label"
        tag="span"
        scope="global"
        class="text-small font-semibold text-mute"
      >
        <template #name>
          <strong class="text-ink">{{ group.name }}</strong>
        </template>
      </I18nT>
      <input v-model="typed" type="text" autocomplete="off" :class="inputClass" />
    </label>

    <p v-if="remove.isError.value" class="text-small text-like" role="alert">
      {{ getErrorMessage(remove.error.value, t('webui.groups.settings_delete.delete_failed')) }}
    </p>

    <button
      type="submit"
      class="inline-flex h-touch items-center self-start rounded-full bg-like px-5 text-[15px] font-semibold text-white disabled:opacity-40"
      :disabled="!matches || remove.isPending.value"
    >
      {{ remove.isPending.value ? t('webui.common.deleting') : t('webui.groups.settings_delete.delete') }}
    </button>
  </form>
</template>
