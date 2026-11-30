<script setup lang="ts">
import { computed, ref } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import { usePlaces } from '@/composables/usePlaces'
import type { Place } from '@/types/pixelfed'

const model = defineModel<Place | null>({ required: true })

const open = ref(false)
const query = ref('')
const places = usePlaces(query)

const label = computed(() =>
  model.value ? [model.value.name, model.value.country].filter(Boolean).join(', ') : 'Add location',
)
const searching = computed(() => query.value.trim().length >= 2)
const results = computed(() => (places.data.value ?? []).slice(0, 20))

function choose(place: Place | null) {
  model.value = place
  open.value = false
  query.value = ''
}
</script>

<template>
  <div class="flex flex-col">
    <button
      type="button"
      class="flex min-h-14 w-full items-center gap-3 text-left text-[15px]"
      :aria-expanded="open"
      @click="open = !open"
    >
      <AppIcon name="location-outline" :size="22" />
      <span class="min-w-0 flex-1 truncate">{{ label }}</span>
      <span class="text-mute">
        <AppIcon :name="open ? 'chevron-down' : 'chevron-forward'" :size="18" />
      </span>
    </button>

    <div v-if="open" class="flex flex-col gap-1 pb-3">
      <input
        v-model="query"
        type="search"
        placeholder="Search places"
        aria-label="Search places"
        class="h-touch w-full rounded-full bg-tile px-4 text-[15px] outline-none placeholder:text-mute"
      />
      <button
        v-if="model"
        type="button"
        class="min-h-touch self-start text-small font-semibold text-accent"
        @click="choose(null)"
      >
        Remove location
      </button>
      <p v-if="searching && places.data.value?.length === 0" class="py-2 text-small text-mute">No places found.</p>
      <ul v-else-if="searching" class="flex max-h-44 flex-col overflow-y-auto">
        <li v-for="place in results" :key="place.id">
          <button
            type="button"
            class="flex min-h-touch w-full items-center gap-2 rounded-xl px-3 text-left hover:bg-tile"
            @click="choose(place)"
          >
            <span class="truncate">{{ place.name }}</span>
            <span v-if="place.country" class="shrink-0 text-caption text-mute">{{ place.country }}</span>
          </button>
        </li>
      </ul>
    </div>
  </div>
</template>
