<script setup lang="ts">
import { useMutation, useQueryClient } from '@tanstack/vue-query'
import { computed, ref } from 'vue'
import { keys } from '@/api/keys'
import { blockAccount, muteAccount, unblockAccount, unmuteAccount } from '@/api/relationships'
import DropdownItem from '@/components/DropdownItem.vue'
import DropdownMenu from '@/components/DropdownMenu.vue'
import AppIcon from '@/components/AppIcon.vue'
import IconButton from '@/components/IconButton.vue'
import MoreMenu from '@/components/MoreMenu.vue'
import ReportModal from '@/components/ReportModal.vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import { useRelationship } from '@/composables/useFollow'
import { useSession } from '@/composables/useSession'
import { useToast } from '@/composables/useToast'
import { getErrorMessage } from '@/lib/http'
import type { Account, Relationship } from '@/types/pixelfed'
import { remoteOrigin } from '@/utils/origin'

const props = withDefaults(
  defineProps<{
    account: Account
    isSelf?: boolean
    bordered?: boolean
    placement?: 'bottom-end' | 'bottom-center'
  }>(),
  {
    isSelf: false,
    bordered: false,
    placement: 'bottom-end',
  },
)

const queryClient = useQueryClient()
const { user } = useSession()
const toast = useToast()

const dropdown = ref<InstanceType<typeof DropdownMenu> | null>(null)
const copied = ref(false)
const selfOpen = ref(false)
const reporting = ref(false)
const confirmBlock = ref(false)

const signedIn = computed(() => !!user.value)
const origin = computed(() => remoteOrigin(props.account.url))
const relationship = useRelationship(
  () => props.account.id,
  () => signedIn.value && !props.isSelf,
)
const muting = computed(() => !!relationship.data.value?.muting)
const blocking = computed(() => !!relationship.data.value?.blocking)
const canShare = typeof navigator !== 'undefined' && typeof navigator.share === 'function'

function saveRelationship(next: Relationship) {
  queryClient.setQueryData(keys.relationship(props.account.id), next)
  queryClient.invalidateQueries({ queryKey: keys.profiles() })
}

const mute = useMutation({
  mutationFn: () => (muting.value ? unmuteAccount(props.account.id) : muteAccount(props.account.id)),
  onSuccess: (next) => {
    saveRelationship(next)
    toast.show({ message: next.muting ? `Muted ${props.account.acct}` : `Unmuted ${props.account.acct}` })
  },
  onError: () => toast.show({ message: 'That did not work. Try again.' }),
})

const block = useMutation({
  mutationFn: () => (blocking.value ? unblockAccount(props.account.id) : blockAccount(props.account.id)),
  onSuccess: (next) => {
    saveRelationship(next)
    confirmBlock.value = false
    toast.show({ message: next.blocking ? `Blocked ${props.account.acct}` : `Unblocked ${props.account.acct}` })
  },
})

function closeMenus() {
  dropdown.value?.close()
  selfOpen.value = false
}

async function copyLink() {
  try {
    await navigator.clipboard.writeText(props.account.url)
    copied.value = true
    setTimeout(() => {
      copied.value = false
      closeMenus()
    }, 900)
  } catch {
    closeMenus()
  }
}

async function share() {
  try {
    await navigator.share({ title: props.account.display_name || props.account.acct, url: props.account.url })
  } catch {}
}

function onBlock() {
  if (blocking.value) {
    block.mutate()
  } else {
    block.reset()
    confirmBlock.value = true
  }
}
</script>

<template>
  <div v-if="isSelf" class="relative">
    <IconButton
      icon="ellipsis-horizontal"
      label="More"
      :size="20"
      aria-haspopup="menu"
      :aria-expanded="selfOpen"
      :class="bordered ? 'border-[1.5px] border-ink' : ''"
      @click="selfOpen = !selfOpen"
    />
    <MoreMenu v-if="selfOpen" :placement="placement" @close="selfOpen = false">
      <template #top="{ item, close }">
        <RouterLink :to="{ name: 'settings', hash: '#profile-layout' }" role="menuitem" :class="item" @click="close">
          <AppIcon name="grid-outline" :size="22" />
          Change layout
        </RouterLink>
        <button type="button" role="menuitem" :class="item" @click="copyLink">
          <AppIcon name="link-outline" :size="22" />
          {{ copied ? 'Link copied' : 'Copy link' }}
        </button>
      </template>
    </MoreMenu>
  </div>

  <DropdownMenu v-else ref="dropdown" label="Profile options" :title="account.acct">
    <template #trigger="{ toggle, expanded }">
      <IconButton
        icon="ellipsis-horizontal"
        label="More options"
        :size="20"
        aria-haspopup="menu"
        :aria-expanded="expanded"
        :class="bordered ? 'border-[1.5px] border-ink' : ''"
        @click="toggle"
      />
    </template>

    <DropdownItem icon="link-outline" keep-open @select="copyLink">
      {{ copied ? 'Link copied' : 'Copy link' }}
    </DropdownItem>
    <DropdownItem v-if="canShare" icon="share-outline" @select="share">Share profile</DropdownItem>
    <DropdownItem v-if="origin" icon="earth-outline" :href="origin.url" :sub="origin.host" external>
      View original profile
    </DropdownItem>
    <template v-if="signedIn">
      <DropdownItem icon="volume-mute-outline" divided :disabled="mute.isPending.value" @select="mute.mutate()">
        {{ muting ? 'Unmute' : 'Mute' }}
      </DropdownItem>
      <DropdownItem icon="ban-outline" tone="danger" :disabled="block.isPending.value" @select="onBlock">
        {{ blocking ? 'Unblock' : 'Block' }}
      </DropdownItem>
      <DropdownItem icon="flag-outline" tone="danger" @select="reporting = true">Report</DropdownItem>
    </template>
  </DropdownMenu>

  <ConfirmModal
    v-if="confirmBlock"
    :title="`Block ${account.acct}?`"
    body="They will not be able to follow you or see your posts, and you will not see theirs. They will not be told."
    confirm-label="Block"
    pending-label="Blocking"
    tone="danger"
    :pending="block.isPending.value"
    :error="block.isError.value ? getErrorMessage(block.error.value) : ''"
    @confirm="block.mutate()"
    @close="confirmBlock = false"
  />

  <ReportModal
    v-if="reporting"
    object-type="user"
    :object-id="account.id"
    :name="account.acct"
    @close="reporting = false"
  />
</template>
