<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import AppIcon from '@/components/AppIcon.vue'
import CollectionThumb from '@/components/CollectionThumb.vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import { useSelfCollections } from '@/composables/useCollections'
import type { Collection } from '@/types/pixelfed'
import { formatCount } from '@/utils/format'
import { primaryButton, secondaryButton } from '@/utils/form'

const props = defineProps<{
  selected: string[]
  limit: number
}>()

const emit = defineEmits<{
  close: []
  apply: [ids: string[]]
}>()

const { t } = useI18n()
const collections = useSelfCollections()
const picked = ref<string[]>([...props.selected])

const available = computed<Collection[]>(() =>
  (collections.data.value ?? []).filter((item) => item.visibility === 'public' && item.published_at),
)
const full = computed(() => picked.value.length >= props.limit)

function toggle(id: string) {
  if (picked.value.includes(id)) {
    picked.value = picked.value.filter((item) => item !== id)
  } else if (!full.value) {
    picked.value = [...picked.value, id]
  }
}
</script>

<template>
  <ModalShell
    :label="t('webui.settings.portfolio_gallery_modal.label')"
    panel="w-full max-w-[520px]"
    @close="emit('close')"
  >
    <div class="flex max-h-full w-full flex-col overflow-hidden rounded-tile bg-surface">
      <header class="flex h-16 shrink-0 items-center justify-between gap-3 border-b border-line pr-3 pl-7">
        <h2 class="truncate font-display text-title-sm">{{ t('webui.settings.portfolio_gallery_modal.title') }}</h2>
        <IconButton icon="close" :label="t('webui.common.close')" @click="emit('close')" />
      </header>

      <div class="flex min-h-0 flex-col gap-3 overflow-y-auto px-7 py-5">
        <p class="text-small text-pretty text-mute">
          {{ t('webui.settings.portfolio_gallery_modal.intro') }}
        </p>

        <p v-if="collections.isPending.value" class="py-6 text-center text-mute" role="status">
          {{ t('webui.common.loading') }}
        </p>
        <p v-else-if="collections.isError.value" class="py-6 text-center text-mute">
          {{ t('webui.settings.portfolio_gallery_modal.load_failed') }}
        </p>
        <p v-else-if="!available.length" class="py-6 text-center text-mute">
          {{ t('webui.settings.portfolio_gallery_modal.none_public') }}
        </p>

        <ul v-else class="flex flex-col">
          <li v-for="collection in available" :key="collection.id" class="border-t border-line first:border-t-0">
            <button
              type="button"
              role="checkbox"
              :aria-checked="picked.includes(collection.id)"
              :disabled="!picked.includes(collection.id) && full"
              class="flex min-h-16 w-full items-center gap-3 text-left disabled:opacity-40"
              @click="toggle(collection.id)"
            >
              <CollectionThumb :collection="collection" />
              <span class="flex min-w-0 flex-1 flex-col">
                <span class="truncate text-[15px] font-semibold">
                  {{ collection.title || t('webui.common.untitled') }}
                </span>
                <span class="text-caption text-mute">
                  {{
                    t(
                      'webui.settings.portfolio_gallery_modal.post_count',
                      { count: formatCount(collection.post_count) },
                      collection.post_count,
                    )
                  }}
                </span>
              </span>
              <span
                class="flex size-6 shrink-0 items-center justify-center rounded-full border-[1.5px]"
                :class="picked.includes(collection.id) ? 'border-ink bg-ink text-bg' : 'border-edge'"
              >
                <AppIcon v-if="picked.includes(collection.id)" name="checkmark" :size="14" />
              </span>
            </button>
          </li>
        </ul>
      </div>

      <footer class="flex shrink-0 flex-wrap items-center justify-end gap-3 border-t border-line px-7 py-3.5">
        <span class="mr-auto text-caption text-mute">
          {{ t('webui.settings.portfolio_gallery_modal.picked_count', { count: picked.length, limit }) }}
        </span>
        <button type="button" :class="secondaryButton" @click="emit('close')">{{ t('webui.common.cancel') }}</button>
        <button type="button" :class="primaryButton" @click="emit('apply', picked)">
          {{ t('webui.common.done') }}
        </button>
      </footer>
    </div>
  </ModalShell>
</template>
