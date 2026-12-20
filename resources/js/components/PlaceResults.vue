<script setup lang="ts">
import { computed, ref } from 'vue'
import AddPlaceModal from '@/components/AddPlaceModal.vue'
import AppIcon from '@/components/AppIcon.vue'
import { usePlaces } from '@/composables/usePlaces'
import type { Place } from '@/types/pixelfed'
import { cleanPlaceName, placeArea, placeNameError } from '@/utils/places'

const props = defineProps<{
  query: string
}>()

const emit = defineEmits<{
  choose: [place: Place]
}>()

const places = usePlaces(() => props.query)
const adding = ref<string | null>(null)

const term = computed(() => cleanPlaceName(props.query))
const searching = computed(() => term.value.length >= 2)
const results = computed(() => (places.data.value ?? []).slice(0, 20))
const settled = computed(() => searching.value && !!places.data.value && !places.isFetching.value)
const canAdd = computed(() => settled.value && !placeNameError(term.value))
const exact = computed(() => results.value.some((place) => place.name.toLowerCase() === term.value.toLowerCase()))

function added(place: Place) {
  adding.value = null
  emit('choose', place)
}
</script>

<template>
  <div v-if="searching" class="flex flex-col" data-place-results>
    <p v-if="settled && results.length === 0" class="py-2 text-small text-mute">No places found.</p>
    <ul v-if="results.length" class="flex max-h-52 flex-col overflow-y-auto">
      <li v-for="place in results" :key="place.id">
        <button
          type="button"
          class="flex min-h-touch w-full flex-col justify-center rounded-xl px-3 py-1.5 text-left hover:bg-tile"
          @click="emit('choose', place)"
        >
          <span class="flex min-w-0 items-center gap-2">
            <span class="truncate font-semibold">{{ place.name }}</span>
            <span
              v-if="place.pending"
              class="shrink-0 rounded-full bg-tile px-2 py-0.5 text-[11px] leading-4 font-semibold text-mute"
            >
              Waiting for review
            </span>
            <span
              v-else-if="place.community"
              class="shrink-0 rounded-full bg-tile px-2 py-0.5 text-[11px] leading-4 font-semibold text-mute"
            >
              Community
            </span>
          </span>
          <span v-if="placeArea(place)" class="truncate text-caption text-mute">{{ placeArea(place) }}</span>
        </button>
      </li>
    </ul>
    <button
      v-if="canAdd"
      type="button"
      class="flex min-h-touch w-full items-center gap-3 rounded-xl px-3 py-1.5 text-left hover:bg-tile"
      :class="results.length ? 'mt-1 border-t border-line pt-2' : ''"
      data-place-add
      @click="adding = term"
    >
      <AppIcon name="add-circle-outline" :size="22" class="shrink-0" />
      <span class="flex min-w-0 flex-col">
        <span class="truncate font-semibold">Add “{{ term }}” as a new place</span>
        <span class="text-caption text-mute">
          {{ exact ? 'For a place with the same name somewhere else' : 'Not listed? Add it for everyone' }}
        </span>
      </span>
    </button>
    <AddPlaceModal v-if="adding !== null" :name="adding" @close="adding = null" @chosen="added" />
  </div>
</template>
