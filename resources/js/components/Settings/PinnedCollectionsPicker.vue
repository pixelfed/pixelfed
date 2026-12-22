<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import AppIcon from '@/components/AppIcon.vue'
import CollectionThumb from '@/components/CollectionThumb.vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import type { Collection } from '@/types/pixelfed'
import { formatCount } from '@/utils/format'
import { primaryButton, secondaryButton } from '@/utils/form'
import { MAX_PINNED_COLLECTIONS } from '@/utils/profileDisplay'

const { t } = useI18n()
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
  <ModalShell :label="t('webui.settings.pinned_collections.pin')" @close="emit('close')">
    <div class="flex max-h-full w-full max-w-[480px] flex-col overflow-hidden rounded-tile bg-surface" data-pin-picker>
      <header class="flex h-16 shrink-0 items-center justify-between gap-3 border-b border-line pr-3 pl-6">
        <h2 class="truncate font-display text-title-sm">{{ t('webui.settings.pinned_collections.pin') }}</h2>
        <IconButton icon="close" :label="t('webui.common.close')" @click="emit('close')" />
      </header>
      <p class="px-6 pt-4 pb-2 text-small text-pretty text-mute">
        {{ t('webui.settings.pinned_collections.picker_intro', { max: MAX_PINNED_COLLECTIONS }) }}
      </p>
      <ul
        v-if="pinnable.length"
        class="flex min-h-0 flex-col overflow-y-auto py-1"
        :aria-label="t('webui.settings.pinned_collections.public_list_label')"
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
              <span class="truncate text-[15px] font-semibold">
                {{ collection.title || t('webui.common.untitled') }}
              </span>
              <span class="text-caption text-mute">
                {{
                  collection.post_count > 0
                    ? t(
                        'webui.settings.pinned_collections.post_count',
                        { count: formatCount(collection.post_count) },
                        collection.post_count,
                      )
                    : t('webui.settings.pinned_collections.no_posts')
                }}
                <template v-if="collection.sensitive">· {{ t('webui.common.sensitive') }}</template>
              </span>
            </span>
            <span
              aria-hidden="true"
              class="flex size-[22px] shrink-0 items-center justify-center rounded-[7px]"
              :class="isPicked(collection.id) ? 'bg-ink text-bg' : 'shadow-[inset_0_0_0_1.5px_var(--color-edge)]'"
            >
              <AppIcon v-if="isPicked(collection.id)" name="checkmark" :size="14" />
            </span>
          </button>
        </li>
      </ul>
      <p v-else class="px-6 py-8 text-center text-mute">{{ t('webui.settings.pinned_collections.none_public') }}</p>
      <p v-if="hiddenCount" class="px-6 pt-1 pb-3 text-caption text-mute">
        {{ t('webui.settings.pinned_collections.hidden_note', { count: formatCount(hiddenCount) }, hiddenCount) }}
      </p>
      <footer class="flex shrink-0 items-center justify-between gap-3 border-t border-line px-6 py-3">
        <span class="text-small text-mute" role="status">
          {{
            t('webui.settings.pinned_collections.pinned_count', { count: picked.length, max: MAX_PINNED_COLLECTIONS })
          }}
        </span>
        <span class="flex gap-2">
          <button type="button" :class="secondaryButton" @click="emit('close')">{{ t('webui.common.cancel') }}</button>
          <button type="button" :class="primaryButton" @click="emit('done', picked)">
            {{ t('webui.common.done') }}
          </button>
        </span>
      </footer>
    </div>
  </ModalShell>
</template>
