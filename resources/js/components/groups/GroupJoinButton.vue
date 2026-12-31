<script setup lang="ts">
import { computed, ref } from 'vue'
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
const solid = computed(() => [...base.value, 'bg-primary text-on-primary'])
const joinLabel = computed(() => {
  if (isPrivate.value) {
    return props.size === 'sm' ? 'Request' : 'Request to join'
  }
  return props.size === 'sm' ? 'Join' : 'Join group'
})
const guestLabel = computed(() => (isPrivate.value ? 'Log in to ask to join' : 'Log in to join'))

function run(action: MembershipAction) {
  membership.mutate(
    { group: props.group, action },
    {
      onSuccess: () => {
        confirming.value = null
      },
      onError: (error) => {
        if (action === 'join') {
          notice.value = getErrorMessage(error, 'You cannot join this group right now.')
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
        Joined
      </span>
      <DropdownMenu v-else label="Membership" :title="group.name">
        <template #trigger="{ toggle, expanded }">
          <button type="button" :class="outline" aria-haspopup="menu" :aria-expanded="expanded" @click="toggle">
            <AppIcon name="checkmark" :size="16" />
            Joined
            <AppIcon name="chevron-down" :size="14" />
          </button>
        </template>
        <DropdownItem icon="log-out-outline" tone="danger" @select="confirming = 'leave'">Leave group</DropdownItem>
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
      Requested
    </button>

    <span v-else-if="self.rejected" :class="[...outline, 'opacity-50']">Not approved</span>

    <button v-else type="button" :class="tone === 'solid' ? solid : outline" :disabled="pending" @click="run('join')">
      {{ joinLabel }}
    </button>
  </template>

  <a v-else-if="guest" :href="loginUrl(route.fullPath)" :class="tone === 'solid' ? solid : outline">
    {{ guestLabel }}
  </a>

  <ConfirmModal
    v-if="confirming === 'leave'"
    title="Leave group"
    :body="`You will stop seeing posts from ${group.name} in your groups feed. You can join again after 24 hours.`"
    confirm-label="Leave"
    pending-label="Leaving"
    tone="danger"
    :pending="pending"
    :error="membership.isError.value ? getErrorMessage(membership.error.value) : ''"
    @confirm="run('leave')"
    @close="closeConfirm"
  />

  <ConfirmModal
    v-if="confirming === 'cancel'"
    title="Cancel request"
    body="The admins of this group will no longer see your request. You can ask again after 24 hours."
    confirm-label="Cancel request"
    pending-label="Cancelling"
    :pending="pending"
    :error="membership.isError.value ? getErrorMessage(membership.error.value) : ''"
    @confirm="run('cancel')"
    @close="closeConfirm"
  />

  <ModalShell v-if="notice" label="Could not join" @close="notice = ''">
    <div class="flex w-full flex-col gap-5 rounded-tile bg-surface p-7">
      <h2 class="font-display text-title-sm">Could not join</h2>
      <p class="text-pretty">{{ notice }}</p>
      <button type="button" :class="[primaryButton, 'self-end']" @click="notice = ''">OK</button>
    </div>
  </ModalShell>
</template>
