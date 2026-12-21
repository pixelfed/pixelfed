<script setup lang="ts">
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'
import Avatar from '@/components/Avatar.vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import SwitchRow from '@/components/SwitchRow.vue'
import { useUpdateLimits } from '@/composables/useGroupAdmin'
import { getErrorMessage } from '@/lib/http'
import type { GroupLimits } from '@/types/groups'
import type { Account } from '@/types/pixelfed'
import { primaryButton } from '@/utils/form'
const { t } = useI18n()

const props = defineProps<{
  groupId: string
  account: Account
  limits: GroupLimits | null
}>()

const emit = defineEmits<{
  close: []
}>()

const update = useUpdateLimits(() => props.groupId)

const canPost = ref(props.limits?.can_post ?? true)
const canComment = ref(props.limits?.can_comment ?? true)
const canLike = ref(props.limits?.can_like ?? true)

function submit() {
  update.mutate(
    {
      profileId: props.account.id,
      limits: { can_post: canPost.value, can_comment: canComment.value, can_like: canLike.value },
    },
    {
      onSuccess: () => emit('close'),
    },
  )
}
</script>

<template>
  <ModalShell
    :label="t('webui.groups.group_limits_modal.modal_label', { account: account.acct })"
    @close="emit('close')"
  >
    <form class="flex w-full flex-col overflow-hidden rounded-tile bg-surface" @submit.prevent="submit">
      <header class="flex items-center gap-3 border-b border-line py-3 pr-3 pl-7">
        <h2 class="flex-1 font-display text-title-sm">{{ t('webui.groups.group_limits_modal.title') }}</h2>
        <IconButton icon="close" :label="t('webui.common.close')" :size="22" @click="emit('close')" />
      </header>
      <div class="flex flex-col gap-2 px-7 py-5">
        <div class="flex items-center gap-3 pb-2">
          <Avatar :src="account.avatar" :name="account.username" :size="40" />
          <span class="flex min-w-0 flex-col leading-[1.3]">
            <span class="truncate font-semibold">{{ account.acct }}</span>
            <span class="text-small text-mute">{{ t('webui.groups.group_limits_modal.hint') }}</span>
          </span>
        </div>
        <SwitchRow v-model="canPost" :label="t('webui.groups.group_limits_modal.can_post')" />
        <div class="h-px bg-line" />
        <SwitchRow v-model="canComment" :label="t('webui.groups.group_limits_modal.can_comment')" />
        <div class="h-px bg-line" />
        <SwitchRow v-model="canLike" :label="t('webui.groups.group_limits_modal.can_like')" />
      </div>
      <footer class="flex items-center gap-3 border-t border-line px-7 py-4">
        <p v-if="update.isError.value" class="flex-1 text-caption text-like" role="alert">
          {{ getErrorMessage(update.error.value) }}
        </p>
        <span v-else class="flex-1" />
        <button type="submit" :class="primaryButton" :disabled="update.isPending.value">
          {{ update.isPending.value ? t('webui.common.saving') : t('webui.common.save') }}
        </button>
      </footer>
    </form>
  </ModalShell>
</template>
