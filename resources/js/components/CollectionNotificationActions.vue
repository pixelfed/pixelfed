<script setup lang="ts">
import { useQueryClient } from '@tanstack/vue-query'
import { computed, ref } from 'vue'
import { keys } from '@/api/keys'
import AppIcon from '@/components/AppIcon.vue'
import CollectionCover from '@/components/CollectionCover.vue'
import DropdownItem from '@/components/DropdownItem.vue'
import DropdownMenu from '@/components/DropdownMenu.vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import { useRemoveFromCollections } from '@/composables/useCollections'
import { useFeedSettings } from '@/composables/useFeedSettings'
import { useToast } from '@/composables/useToast'
import { getErrorMessage } from '@/lib/http'
import type { CollectionThumbnail, NotificationCollection } from '@/types/pixelfed'

const props = defineProps<{
  collection: NotificationCollection
  statusId: string
  variant: 'rail' | 'dock'
}>()

const emit = defineEmits<{
  removed: []
}>()

const queryClient = useQueryClient()
const toast = useToast()
const { settings } = useFeedSettings()
const remove = useRemoveFromCollections(() => props.statusId)

const confirming = ref(false)

const title = computed(() => props.collection.title?.trim() || 'Untitled')
const route = computed(() => ({ name: 'collection', params: { id: props.collection.id } }))
const previews = computed<CollectionThumbnail[]>(() => props.collection.previews ?? [])
const first = computed(() => previews.value[0] ?? null)
const hidden = computed(() => props.collection.sensitive || (settings.value.blurSensitive && !!first.value?.sensitive))
const mosaic = computed(() => previews.value.length >= 4 && !(props.collection.sensitive && hidden.value))
const body = computed(() =>
  props.collection.remote && props.collection.domain
    ? `Your post will be removed from “${title.value}” here, and ${props.collection.domain} will be asked to remove it too. That collection can't add it again.`
    : `Your post will be removed from “${title.value}”, and that collection can't add it again.`,
)

function cellHidden(thumb: CollectionThumbnail): boolean {
  return props.collection.sensitive || (settings.value.blurSensitive && !!thumb.sensitive)
}

function ask() {
  remove.reset()
  confirming.value = true
}

function confirmRemove() {
  remove.mutate(
    { id: props.collection.id },
    {
      onSuccess: () => {
        confirming.value = false
        emit('removed')
        toast.show({ message: `Removed from ${title.value}`, icon: 'checkmark-circle' })
        queryClient.invalidateQueries({ queryKey: keys.notifications() })
      },
    },
  )
}
</script>

<template>
  <span class="flex shrink-0 items-center gap-1.5 pl-2">
    <RouterLink
      :to="route"
      :aria-label="`Open ${title}`"
      data-collection-notification-cover
      class="relative block shrink-0 overflow-hidden rounded-lg bg-tile"
      :class="[variant === 'dock' ? 'size-14' : 'size-11', mosaic ? 'grid grid-cols-2 grid-rows-2 gap-0.5' : '']"
      :data-mosaic="mosaic ? '' : undefined"
    >
      <template v-if="mosaic">
        <span v-for="index in 4" :key="index" class="relative">
          <CollectionCover :thumb="previews[index - 1]" :hidden="cellHidden(previews[index - 1])" :icon-size="12" />
        </span>
      </template>
      <CollectionCover v-else :thumb="first" :hidden="hidden" :icon-size="variant === 'dock' ? 20 : 18" />
    </RouterLink>

    <DropdownMenu label="Collection options" :title="`Added to ${title}`">
      <template #trigger="{ toggle, expanded }">
        <button
          type="button"
          aria-label="Collection options"
          aria-haspopup="menu"
          :aria-expanded="expanded"
          class="relative flex size-8 items-center justify-center rounded-full text-mute before:absolute before:-inset-1.5 before:content-[''] hover:bg-hover hover:text-ink"
          :class="expanded ? 'bg-hover text-ink' : ''"
          @click="toggle"
        >
          <AppIcon name="ellipsis-horizontal" :size="20" />
        </button>
      </template>

      <DropdownItem icon="albums-outline" :to="route">Open collection</DropdownItem>
      <DropdownItem icon="remove-circle-outline" tone="danger" @select="ask">Remove my post</DropdownItem>
    </DropdownMenu>
  </span>

  <ConfirmModal
    v-if="confirming"
    title="Remove from collection"
    :body="body"
    confirm-label="Remove"
    pending-label="Removing"
    tone="danger"
    :pending="remove.isPending.value"
    :error="remove.isError.value ? getErrorMessage(remove.error.value) : ''"
    @confirm="confirmRemove"
    @close="confirming = false"
  />
</template>
