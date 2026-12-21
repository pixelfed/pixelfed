<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import AppIcon from '@/components/AppIcon.vue'
import CollectionThumb from '@/components/CollectionThumb.vue'
import IconButton from '@/components/IconButton.vue'
import PinnedCollectionsPicker from '@/components/Settings/PinnedCollectionsPicker.vue'
import { useSession } from '@/composables/useSession'
import type { Collection } from '@/types/pixelfed'
import { formatCount } from '@/utils/format'
import { MAX_PINNED_COLLECTIONS } from '@/utils/profileDisplay'

const props = defineProps<{
  collections: Collection[]
  loading?: boolean
}>()

const { t } = useI18n()
const model = defineModel<string[]>({ required: true })

const { user } = useSession()
const picking = ref(false)

const byId = computed(() => new Map(props.collections.map((collection) => [collection.id, collection])))
const rows = computed(() =>
  model.value
    .map((id) => byId.value.get(id))
    .filter((collection): collection is Collection => !!collection && collection.visibility === 'public'),
)
const hasPublic = computed(() => props.collections.some((collection) => collection.visibility === 'public'))

function move(id: string, offset: number) {
  const list = [...model.value]
  const from = list.indexOf(id)
  const to = from + offset
  if (from < 0 || to < 0 || to >= list.length) {
    return
  }
  list.splice(from, 1)
  list.splice(to, 0, id)
  model.value = list
}

function remove(id: string) {
  model.value = model.value.filter((entry) => entry !== id)
}

function onPicked(ids: string[]) {
  const hidden = model.value.filter((id) => !byId.value.has(id))
  model.value = [...ids, ...hidden].slice(0, MAX_PINNED_COLLECTIONS)
  picking.value = false
}
</script>

<template>
  <div class="flex flex-col gap-2" data-pinned-field>
    <ol
      v-if="rows.length"
      class="flex flex-col rounded-2xl border border-line"
      :aria-label="t('webui.settings.pinned_collections.list_label')"
    >
      <li
        v-for="(collection, index) in rows"
        :key="collection.id"
        class="flex min-h-[60px] items-center gap-3 pr-1.5 pl-3"
        :class="index > 0 ? 'border-t border-line' : ''"
      >
        <CollectionThumb :collection="collection" />
        <span class="flex min-w-0 flex-1 flex-col gap-0.5">
          <span class="truncate text-[15px] font-semibold">{{ collection.title || t('webui.common.untitled') }}</span>
          <span class="text-caption text-mute">
            {{
              t(
                'webui.settings.pinned_collections.post_count',
                { count: formatCount(collection.post_count) },
                collection.post_count,
              )
            }}
          </span>
        </span>
        <IconButton
          icon="chevron-up"
          :label="
            t('webui.settings.pinned_collections.move_earlier', {
              title: collection.title || t('webui.common.untitled'),
            })
          "
          :size="18"
          :disabled="index === 0"
          class="disabled:opacity-30 disabled:hover:bg-transparent"
          @click="move(collection.id, -1)"
        />
        <IconButton
          icon="chevron-down"
          :label="
            t('webui.settings.pinned_collections.move_later', { title: collection.title || t('webui.common.untitled') })
          "
          :size="18"
          :disabled="index === rows.length - 1"
          class="disabled:opacity-30 disabled:hover:bg-transparent"
          @click="move(collection.id, 1)"
        />
        <IconButton
          icon="close"
          :label="
            t('webui.settings.pinned_collections.unpin', { title: collection.title || t('webui.common.untitled') })
          "
          :size="18"
          @click="remove(collection.id)"
        />
      </li>
    </ol>

    <div v-else-if="!loading && !hasPublic" class="flex flex-col items-start gap-2.5 rounded-2xl bg-tile p-4">
      <span class="text-[15px]">{{ t('webui.settings.pinned_collections.none_public') }}</span>
      <RouterLink
        v-if="user"
        :to="{ name: 'profile', params: { username: user.username }, query: { tab: 'collections' } }"
        class="text-small font-semibold text-accent"
      >
        {{ t('webui.settings.pinned_collections.go_to_collections') }}
      </RouterLink>
    </div>

    <button
      v-if="hasPublic"
      type="button"
      class="inline-flex h-10 items-center gap-1.5 self-start rounded-full border-[1.5px] border-dashed border-edge px-4 text-small font-semibold hover:border-ink"
      @click="picking = true"
    >
      <AppIcon name="add" :size="16" />
      {{ rows.length ? t('webui.settings.pinned_collections.choose') : t('webui.settings.pinned_collections.pin') }}
    </button>

    <PinnedCollectionsPicker
      v-if="picking"
      :collections="collections"
      :selected="rows.map((collection) => collection.id)"
      @close="picking = false"
      @done="onPicked"
    />
  </div>
</template>
