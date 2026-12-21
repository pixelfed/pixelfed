<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'
import AppIcon from '@/components/AppIcon.vue'
import DropdownItem from '@/components/DropdownItem.vue'
import DropdownMenu from '@/components/DropdownMenu.vue'
import ModalShell from '@/components/ModalShell.vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import { useGroupMembership, type MembershipAction } from '@/composables/useGroups'
import { loginUrl } from '@/lib/auth'
import { appConfig } from '@/lib/config'
import { getErrorMessage } from '@/lib/http'
import type { Group } from '@/types/groups'
import { primaryButton } from '@/utils/form'

const props = withDefaults(
  defineProps<{
    group: Group
    size?: 'sm' | 'md'
    tone?: 'solid' | 'outline'
    menu?: boolean
    block?: boolean
  }>(),
  {
    size: 'md',
    tone: 'solid',
    menu: true,
    block: false,
  },
)

const { t } = useI18n()
const route = useRoute()
const membership = useGroupMembership()
const guest = appConfig.guest
const confirming = ref<MembershipAction | null>(null)
const notice = ref('')

const self = computed(() => props.group.self)
const isFounder = computed(() => self.value?.role === 'founder')
const isPrivate = computed(() => props.group.membership === 'private')
const pending = computed(() => membership.isPending.value)

const base = computed(() => [
  'inline-flex shrink-0 items-center justify-center gap-1.5 rounded-full font-semibold disabled:opacity-50',
  props.size === 'sm' ? 'h-9 px-4 text-[14px]' : 'h-touch px-[18px] text-[15px]',
  props.block ? 'w-full' : '',
])
const outline = computed(() => [...base.value, 'border-[1.5px] border-ink'])
const solid = computed(() => [...base.value, 'bg-ink text-bg'])
const joinLabel = computed(() => {
  if (isPrivate.value) {
    return props.size === 'sm'
      ? t('webui.groups.group_join_button.request_short')
      : t('webui.groups.group_join_button.request')
  }
  return props.size === 'sm' ? t('webui.groups.group_join_button.join_short') : t('webui.groups.group_join_button.join')
})
const guestLabel = computed(() =>
  isPrivate.value ? t('webui.groups.group_join_button.guest_request') : t('webui.groups.group_join_button.guest_join'),
)

function run(action: MembershipAction) {
  membership.mutate(
    { group: props.group, action },
    {
      onSuccess: () => {
        confirming.value = null
      },
      onError: (error) => {
        if (action === 'join') {
          notice.value = getErrorMessage(error, t('webui.groups.group_join_button.join_failed'))
        }
      },
    },
  )
}

function closeConfirm() {
  confirming.value = null
  membership.reset()
}
</script>

<template>
  <template v-if="self">
    <template v-if="self.is_member">
      <span v-if="!menu || isFounder" :class="outline">
        <AppIcon name="checkmark" :size="16" />
        {{ t('webui.common.joined') }}
      </span>
      <DropdownMenu v-else :label="t('webui.groups.group_join_button.membership')" :title="group.name">
        <template #trigger="{ toggle, expanded }">
          <button type="button" :class="outline" aria-haspopup="menu" :aria-expanded="expanded" @click="toggle">
            <AppIcon name="checkmark" :size="16" />
            {{ t('webui.common.joined') }}
            <AppIcon name="chevron-down" :size="14" />
          </button>
        </template>
        <DropdownItem icon="log-out-outline" tone="danger" @select="confirming = 'leave'">
          {{ t('webui.groups.group_join_button.leave_group') }}
        </DropdownItem>
      </DropdownMenu>
    </template>

    <button
      v-else-if="self.requested"
      type="button"
      :class="outline"
      :disabled="pending"
      @click="confirming = 'cancel'"
    >
      <AppIcon name="time-outline" :size="16" />
      {{ t('webui.groups.group_join_button.requested') }}
    </button>

    <span v-else-if="self.rejected" :class="[...outline, 'opacity-50']">
      {{ t('webui.groups.group_join_button.not_approved') }}
    </span>

    <button v-else type="button" :class="tone === 'solid' ? solid : outline" :disabled="pending" @click="run('join')">
      {{ joinLabel }}
    </button>
  </template>

  <a v-else-if="guest" :href="loginUrl(route.fullPath)" :class="tone === 'solid' ? solid : outline">
    {{ guestLabel }}
  </a>

  <ConfirmModal
    v-if="confirming === 'leave'"
    :title="t('webui.groups.group_join_button.leave_group')"
    :body="t('webui.groups.group_join_button.leave_body', { name: group.name })"
    :confirm-label="t('webui.common.leave')"
    :pending-label="t('webui.groups.group_join_button.leaving')"
    tone="danger"
    :pending="pending"
    :error="membership.isError.value ? getErrorMessage(membership.error.value) : ''"
    @confirm="run('leave')"
    @close="closeConfirm"
  />

  <ConfirmModal
    v-if="confirming === 'cancel'"
    :title="t('webui.groups.group_join_button.cancel_request')"
    :body="t('webui.groups.group_join_button.cancel_body')"
    :confirm-label="t('webui.groups.group_join_button.cancel_request')"
    :pending-label="t('webui.common.cancelling')"
    :pending="pending"
    :error="membership.isError.value ? getErrorMessage(membership.error.value) : ''"
    @confirm="run('cancel')"
    @close="closeConfirm"
  />

  <ModalShell v-if="notice" :label="t('webui.groups.group_join_button.could_not_join')" @close="notice = ''">
    <div class="flex w-full flex-col gap-5 rounded-tile bg-surface p-7">
      <h2 class="font-display text-title-sm">{{ t('webui.groups.group_join_button.could_not_join') }}</h2>
      <p class="text-pretty">{{ notice }}</p>
      <button type="button" :class="[primaryButton, 'self-end']" @click="notice = ''">OK</button>
    </div>
  </ModalShell>
</template>
