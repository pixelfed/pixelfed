<script setup lang="ts">
import { computed, ref } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import DropdownItem from '@/components/DropdownItem.vue'
import DropdownMenu from '@/components/DropdownMenu.vue'
import KitMosaic from '@/components/KitMosaic.vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import { useLeaveStarterKit } from '@/composables/useStarterKits'
import { useToast } from '@/composables/useToast'
import { getErrorMessage } from '@/lib/http'
import type { NotificationStarterKit } from '@/types/pixelfed'
import { kitRoute } from '@/utils/starterKits'

const props = defineProps<{
  kit: NotificationStarterKit
  curator: string
  variant: 'rail' | 'dock'
}>()

const emit = defineEmits<{
  removed: []
}>()

const toast = useToast()
const leave = useLeaveStarterKit()
const confirming = ref(false)

const name = computed(() => props.kit.name?.trim() || 'Untitled')
const route = computed(() => kitRoute(props.kit))
const original = computed(() => (props.kit.remote ? (props.kit.remote_url ?? props.kit.url) : null))
const canLeave = computed(() => (props.kit.remote ? !!props.kit.feature_id : !!props.kit.id && !!props.kit.item_id))

function ask() {
  leave.reset()
  confirming.value = true
}

function confirmLeave() {
  leave.mutate(
    props.kit.remote
      ? { kitId: props.kit.id, featureId: props.kit.feature_id ?? null }
      : { kitId: props.kit.id, itemId: props.kit.item_id },
    {
      onSuccess: () => {
        confirming.value = false
        emit('removed')
        toast.show({ message: `Removed from ${name.value}`, icon: 'checkmark-circle' })
      },
    },
  )
}
</script>

<template>
  <span class="flex shrink-0 items-center gap-1.5 pl-2">
    <RouterLink
      v-if="route"
      :to="route"
      :aria-label="`Open ${name}`"
      data-kit-notification-cover
      class="block shrink-0"
    >
      <KitMosaic :faces="kit.faces" :size="variant === 'dock' ? 56 : 44" class="rounded-lg!" />
    </RouterLink>
    <a
      v-else-if="original"
      :href="original"
      target="_blank"
      rel="noopener noreferrer nofollow"
      :aria-label="`Open ${name} on ${kit.domain}`"
      data-kit-notification-cover
      class="block shrink-0"
    >
      <KitMosaic :faces="kit.faces" :size="variant === 'dock' ? 56 : 44" class="rounded-lg!" />
    </a>

    <DropdownMenu label="Starter kit options" :title="`Added to ${name}`">
      <template #trigger="{ toggle, expanded }">
        <button
          type="button"
          aria-label="Starter kit options"
          aria-haspopup="menu"
          :aria-expanded="expanded"
          class="relative flex size-8 items-center justify-center rounded-full text-mute before:absolute before:-inset-1.5 before:content-[''] hover:bg-hover hover:text-ink"
          :class="expanded ? 'bg-hover text-ink' : ''"
          @click="toggle"
        >
          <AppIcon name="ellipsis-horizontal" :size="20" />
        </button>
      </template>

      <DropdownItem v-if="route" icon="people-outline" :to="route">Open starter kit</DropdownItem>
      <DropdownItem v-if="original" icon="open-outline" :href="original" external>
        Open on {{ kit.domain }}
      </DropdownItem>
      <DropdownItem v-if="canLeave" icon="remove-circle-outline" tone="danger" @select="ask">
        Remove me from it
      </DropdownItem>
    </DropdownMenu>
  </span>

  <ConfirmModal
    v-if="confirming"
    title="Remove me from this starter kit"
    :body="`You'll be taken out of “${name}”, and ${curator} can't add you again.`"
    confirm-label="Remove"
    pending-label="Removing"
    tone="danger"
    :pending="leave.isPending.value"
    :error="leave.isError.value ? getErrorMessage(leave.error.value) : ''"
    @confirm="confirmLeave"
    @close="confirming = false"
  />
</template>
