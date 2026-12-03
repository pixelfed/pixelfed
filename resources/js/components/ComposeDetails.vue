<script setup lang="ts">
import { computed, ref, toRef } from 'vue'
import { VISIBILITIES } from '@/api/compose'
import AppIcon from '@/components/AppIcon.vue'
import AutocompleteList from '@/components/AutocompleteList.vue'
import Avatar from '@/components/Avatar.vue'
import SwitchRow from '@/components/SwitchRow.vue'
import { useAutocomplete } from '@/composables/useAutocomplete'
import { useSelfCollections } from '@/composables/useCollections'
import { useCompose } from '@/composables/useCompose'
import { usePlaces } from '@/composables/usePlaces'
import { useSession } from '@/composables/useSession'
import { textareaClass } from '@/utils/form'

defineProps<{
  captionLimit: number
  altLimit: number
}>()

const { user } = useSession()
const { draft, selected, selectedIndex, toggleCollection, maxCollections } = useCompose()

const captionInput = ref<HTMLTextAreaElement | null>(null)
const suggest = useAutocomplete(toRef(draft, 'caption'), captionInput)

const placeOpen = ref(false)
const placeQuery = ref('')
const collectionsOpen = ref(false)

const places = usePlaces(placeQuery)
const collections = useSelfCollections()

const placeLabel = computed(() =>
  draft.place ? [draft.place.name, draft.place.country].filter(Boolean).join(', ') : 'Add location',
)
const ownCollections = computed(() => collections.data.value ?? [])
const collectionLabel = computed(() => {
  const count = draft.collectionIds.length
  return count === 0 ? '' : `${count} selected`
})

function choosePlace(place: (typeof draft)['place']) {
  draft.place = place
  placeOpen.value = false
  placeQuery.value = ''
}

const row = 'flex min-h-14 w-full items-center gap-3 text-left text-[15px]'
</script>

<template>
  <div class="flex flex-col">
    <div class="flex flex-col gap-1.5 pb-4">
      <div class="flex min-h-touch items-center gap-2.5">
        <Avatar :src="user?.avatar" :name="user?.username" :size="32" />
        <span class="truncate text-[15px] font-semibold">{{ user?.username }}</span>
      </div>
      <label for="compose-caption" class="sr-only">Caption</label>
      <div class="relative">
        <textarea
          id="compose-caption"
          ref="captionInput"
          v-model="draft.caption"
          rows="4"
          role="combobox"
          aria-multiline="true"
          aria-autocomplete="list"
          :aria-expanded="suggest.open.value"
          :aria-controls="`${suggest.uid}-list`"
          :aria-activedescendant="suggest.activeId.value"
          placeholder="Write a caption"
          class="block w-full resize-none bg-transparent text-[16px] leading-[1.45] outline-none placeholder:text-mute"
          @input="suggest.detect"
          @click="suggest.detect"
          @keyup="suggest.onKeyup"
          @keydown="suggest.onKeydown"
          @blur="suggest.onBlur"
        />
        <AutocompleteList :autocomplete="suggest" placement="below" />
      </div>
      <span class="self-end text-caption" :class="draft.caption.length > captionLimit ? 'text-like' : 'text-mute'">
        {{ draft.caption.length }} / {{ captionLimit }}
      </span>
    </div>

    <div v-if="selected" class="flex flex-col gap-1.5 border-t border-line py-4">
      <label for="compose-alt" class="text-small font-semibold text-mute">
        Alt text for {{ selected.kind === 'video' ? 'video' : 'photo' }} {{ selectedIndex + 1 }}
      </label>
      <textarea
        id="compose-alt"
        v-model="selected.alt"
        rows="2"
        :maxlength="altLimit"
        placeholder="Describe this for people who can't see it"
        :class="textareaClass"
      />
    </div>

    <div class="flex flex-col border-t border-line">
      <button type="button" :class="row" :aria-expanded="placeOpen" @click="placeOpen = !placeOpen">
        <AppIcon name="location-outline" :size="22" />
        <span class="min-w-0 flex-1 truncate">{{ placeLabel }}</span>
        <span class="text-mute">
          <AppIcon :name="placeOpen ? 'chevron-down' : 'chevron-forward'" :size="18" />
        </span>
      </button>

      <div v-if="placeOpen" class="flex flex-col gap-1 pb-3">
        <input
          v-model="placeQuery"
          type="search"
          placeholder="Search places"
          aria-label="Search places"
          class="h-touch w-full rounded-full bg-tile px-4 text-[15px] outline-none placeholder:text-mute"
        />
        <button
          v-if="draft.place"
          type="button"
          class="min-h-touch self-start text-small font-semibold text-accent"
          @click="choosePlace(null)"
        >
          Remove location
        </button>
        <p v-if="placeQuery.trim().length >= 2 && places.data.value?.length === 0" class="py-2 text-small text-mute">
          No places found.
        </p>
        <ul v-else-if="placeQuery.trim().length >= 2" class="flex max-h-44 flex-col overflow-y-auto">
          <li v-for="place in (places.data.value ?? []).slice(0, 20)" :key="place.id">
            <button
              type="button"
              class="flex min-h-touch w-full items-center gap-2 rounded-xl px-3 text-left hover:bg-tile"
              @click="choosePlace(place)"
            >
              <span class="truncate">{{ place.name }}</span>
              <span v-if="place.country" class="shrink-0 text-caption text-mute">{{ place.country }}</span>
            </button>
          </li>
        </ul>
      </div>

      <label :class="row">
        <AppIcon name="earth-outline" :size="22" />
        <span class="flex-1">Audience</span>
        <span class="relative flex items-center text-mute">
          <select
            v-model="draft.visibility"
            aria-label="Audience"
            class="h-touch cursor-pointer appearance-none bg-transparent pr-6 text-right outline-none focus-visible:text-ink"
          >
            <option v-for="option in VISIBILITIES" :key="option.value" :value="option.value">{{ option.label }}</option>
          </select>
          <span class="pointer-events-none absolute right-0">
            <AppIcon name="chevron-down" :size="16" />
          </span>
        </span>
      </label>

      <template v-if="ownCollections.length > 0">
        <button type="button" :class="row" :aria-expanded="collectionsOpen" @click="collectionsOpen = !collectionsOpen">
          <AppIcon name="albums-outline" :size="22" />
          <span class="flex-1">Add to collection</span>
          <span class="flex items-center gap-1.5 text-mute">
            {{ collectionLabel }}
            <AppIcon :name="collectionsOpen ? 'chevron-down' : 'chevron-forward'" :size="18" />
          </span>
        </button>

        <ul v-if="collectionsOpen" class="flex max-h-44 flex-col overflow-y-auto pb-3">
          <li v-for="collection in ownCollections" :key="collection.id">
            <button
              type="button"
              role="checkbox"
              :aria-checked="draft.collectionIds.includes(collection.id)"
              class="flex min-h-touch w-full items-center gap-2 rounded-xl px-3 text-left hover:bg-tile disabled:opacity-40"
              :disabled="!draft.collectionIds.includes(collection.id) && draft.collectionIds.length >= maxCollections"
              @click="toggleCollection(collection.id)"
            >
              <span class="min-w-0 flex-1 truncate">{{ collection.title || 'Untitled' }}</span>
              <AppIcon v-if="draft.collectionIds.includes(collection.id)" name="checkmark" :size="18" />
            </button>
          </li>
        </ul>
      </template>
    </div>

    <div class="flex flex-col border-t border-line">
      <SwitchRow v-model="draft.sensitive" label="Sensitive content" hint="Hide this post behind a warning." />
      <SwitchRow v-model="draft.comments" label="Allow comments" />
    </div>
  </div>
</template>
