<script setup lang="ts">
import { computed, ref } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import CollectionThumb from '@/components/CollectionThumb.vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import type { Collection } from '@/types/pixelfed'
import { pluralize } from '@/utils/format'
import { primaryButton, secondaryButton } from '@/utils/form'
import { MAX_PINNED_COLLECTIONS } from '@/utils/profileDisplay'

const props = defineProps<{
  collections: Collection[]
  selected: string[]
}>()

const emit = defineEmits<{
  close: []
  done: [ids: string[]]
}>()

const picked = ref<string[]>([...props.selected])

const pinnable = computed(() => props.collections.filter((collection) => collection.visibility === 'public'))
const hiddenCount = computed(() => props.collections.length - pinnable.value.length)
const full = computed(() => picked.value.length >= MAX_PINNED_COLLECTIONS)

function isPicked(id: string): boolean {
  return picked.value.includes(id)
}

function canPick(collection: Collection): boolean {
  return collection.post_count > 0 && (isPicked(collection.id) || !full.value)
}

function toggle(collection: Collection) {
  if (isPicked(collection.id)) {
    picked.value = picked.value.filter((id) => id !== collection.id)
  } else if (canPick(collection)) {
    picked.value = [...picked.value, collection.id]
  }
}
</script>

<template>
  <ModalShell label="Pin collections" @close="emit('close')">
    <div class="flex max-h-full w-full max-w-[480px] flex-col overflow-hidden rounded-tile bg-surface" data-pin-picker>
      <header class="flex h-16 shrink-0 items-center justify-between gap-3 border-b border-line pr-3 pl-6">
        <h2 class="truncate font-display text-title-sm">Pin collections</h2>
        <IconButton icon="close" label="Close" @click="emit('close')" />
      </header>
      <p class="px-6 pt-4 pb-2 text-small text-pretty text-mute">
        Pick up to {{ MAX_PINNED_COLLECTIONS }}. They show above the tabs on your profile, in the order you pick them.
      </p>
      <ul
        v-if="pinnable.length"
        class="flex min-h-0 flex-col overflow-y-auto py-1"
        aria-label="Your public collections"
      >
        <li v-for="collection in pinnable" :key="collection.id">
          <button
            type="button"
            role="checkbox"
            :aria-checked="isPicked(collection.id)"
            :disabled="!canPick(collection)"
            class="flex min-h-[60px] w-full items-center gap-3 px-6 text-left hover:bg-hover disabled:opacity-50 disabled:hover:bg-transparent"
            @click="toggle(collection)"
          >
            <CollectionThumb :collection="collection" />
            <span class="flex min-w-0 flex-1 flex-col gap-0.5">
              <span class="truncate text-[15px] font-semibold">{{ collection.title || 'Untitled' }}</span>
              <span class="text-caption text-mute">
                {{ collection.post_count > 0 ? pluralize(collection.post_count, 'post', 'posts') : 'No posts yet' }}
                <template v-if="collection.sensitive">· Sensitive</template>
              </span>
            </span>
            <span
              aria-hidden="true"
              class="flex size-[22px] shrink-0 items-center justify-center rounded-[7px]"
              :class="
                isPicked(collection.id) ? 'bg-primary text-on-primary' : 'shadow-[inset_0_0_0_1.5px_var(--color-edge)]'
              "
            >
              <AppIcon v-if="isPicked(collection.id)" name="checkmark" :size="14" />
            </span>
          </button>
        </li>
      </ul>
      <p v-else class="px-6 py-8 text-center text-mute">You don't have any public collections yet.</p>
      <p v-if="hiddenCount" class="px-6 pt-1 pb-3 text-caption text-mute">
        Followers-only and draft collections can't be pinned, so
        {{ hiddenCount === 1 ? '1 is' : `${hiddenCount} are` }} hidden here.
      </p>
      <footer class="flex shrink-0 items-center justify-between gap-3 border-t border-line px-6 py-3">
        <span class="text-small text-mute" role="status">
          {{ picked.length }} of {{ MAX_PINNED_COLLECTIONS }} pinned
        </span>
        <span class="flex gap-2">
          <button type="button" :class="secondaryButton" @click="emit('close')">Cancel</button>
          <button type="button" :class="primaryButton" @click="emit('done', picked)">Done</button>
        </span>
      </footer>
    </div>
  </ModalShell>
</template>
