<script setup lang="ts">
import { computed, ref } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import PlaceResults from '@/components/PlaceResults.vue'
import type { Place } from '@/types/pixelfed'
import { placeLabel } from '@/utils/places'

const model = defineModel<Place | null>({ required: true })

const open = ref(false)
const query = ref('')

const label = computed(() => (model.value ? placeLabel(model.value) : 'Add location'))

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
      <PlaceResults :query="query" @choose="choose" />
    </div>
  </div>
</template>
