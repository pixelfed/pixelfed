<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import FormField from '@/components/FormField.vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import { useCreatePlace, usePlaceCountries, usePlaceRegions } from '@/composables/usePlaces'
import { getErrorData, getErrorMessage, getErrorStatus } from '@/lib/http'
import type { Place } from '@/types/pixelfed'
import { inputClass, primaryButton, secondaryButton, selectClass } from '@/utils/form'
import {
  cleanPlaceName,
  localeCountry,
  PLACE_NAME_MAX,
  placeArea,
  placeLabel,
  placeNameError,
  regionLabel,
  roundCoordinate,
} from '@/utils/places'

type Spot = 'area' | 'here'

const props = defineProps<{
  name: string
}>()

const emit = defineEmits<{
  close: []
  chosen: [place: Place]
}>()

const countries = usePlaceCountries()
const create = useCreatePlace()

const name = ref(cleanPlaceName(props.name))
const country = ref('')
const region = ref('')
const spot = ref<Spot>('area')
const coords = ref<{ lat: number; lng: number } | null>(null)
const locating = ref(false)
const locateError = ref('')
const touched = ref(false)
const error = ref('')
const existing = ref<Place | null>(null)

const regions = usePlaceRegions(country)

const countryList = computed(() => countries.data.value ?? [])
const regionList = computed(() => regions.data.value ?? [])
const countryName = computed(() => countryList.value.find((item) => item.code === country.value)?.name ?? '')
const regionName = computed(() => regionList.value.find((item) => item.code === region.value)?.name ?? '')
const regionWord = computed(() => regionLabel(country.value))
const needsRegion = computed(() => regionList.value.length > 0)
const nameError = computed(() => placeNameError(name.value))
const canLocate = typeof navigator !== 'undefined' && 'geolocation' in navigator

const missing = computed(() => {
  if (nameError.value) {
    return nameError.value
  }
  if (!country.value) {
    return 'Pick a country.'
  }
  if (regions.isPending.value) {
    return ''
  }
  if (needsRegion.value && !region.value) {
    return `Pick a ${regionWord.value.toLowerCase()}.`
  }
  if (spot.value === 'here' && !coords.value) {
    return locating.value ? 'Finding where you are.' : 'Share your location or pin it to the area.'
  }
  return ''
})
const ready = computed(() => !missing.value && !regions.isPending.value && !create.isPending.value && !locating.value)
const areaName = computed(() => regionName.value || countryName.value)
const preview = computed(() =>
  placeLabel({
    name: cleanPlaceName(name.value) || 'New place',
    state: regionName.value || null,
    country: countryName.value || null,
  }),
)

watch(
  countryList,
  (list) => {
    if (!country.value && list.length) {
      const languages = typeof navigator !== 'undefined' ? (navigator.languages ?? [navigator.language]) : []
      country.value = localeCountry(
        languages,
        list.map((item) => item.code),
      )
    }
  },
  { immediate: true },
)

watch(country, () => {
  region.value = ''
  coords.value = null
  if (spot.value === 'here') {
    spot.value = 'area'
  }
  existing.value = null
  error.value = ''
})

watch([name, region], () => {
  existing.value = null
  error.value = ''
})

function useArea() {
  spot.value = 'area'
  coords.value = null
  locateError.value = ''
}

function useHere() {
  if (!canLocate || locating.value) {
    return
  }
  spot.value = 'here'
  locating.value = true
  locateError.value = ''
  navigator.geolocation.getCurrentPosition(
    (position) => {
      locating.value = false
      coords.value = {
        lat: roundCoordinate(position.coords.latitude),
        lng: roundCoordinate(position.coords.longitude),
      }
    },
    (failure) => {
      locating.value = false
      coords.value = null
      spot.value = 'area'
      locateError.value =
        failure.code === failure.PERMISSION_DENIED
          ? 'Location is turned off for this site, so the place is pinned to the area.'
          : 'Your location could not be found, so the place is pinned to the area.'
    },
    { enableHighAccuracy: false, timeout: 10_000, maximumAge: 5 * 60_000 },
  )
}

function submit() {
  touched.value = true
  if (!ready.value) {
    return
  }
  error.value = ''
  existing.value = null
  create.mutate(
    {
      name: cleanPlaceName(name.value),
      country_code: country.value,
      admin1_code: needsRegion.value ? region.value : null,
      ...(spot.value === 'here' && coords.value ? { lat: coords.value.lat, lng: coords.value.lng } : {}),
    },
    {
      onSuccess: (place) => emit('chosen', place),
      onError: (failure) => {
        const data = getErrorData<{ error: string; place: Place }>(failure)
        if (getErrorStatus(failure) === 409 && data.error === 'exists' && data.place) {
          existing.value = data.place
          return
        }
        error.value = getErrorMessage(failure, 'The place could not be added.')
      },
    },
  )
}
</script>

<template>
  <ModalShell label="Add a place" panel="w-full max-w-[520px]" @close="emit('close')">
    <form
      class="flex max-h-full w-full flex-col overflow-hidden rounded-tile bg-surface"
      data-add-place-modal
      novalidate
      @submit.prevent="submit"
    >
      <header class="flex h-16 shrink-0 items-center justify-between gap-3 border-b border-line pr-3 pl-7">
        <h2 class="truncate font-display text-title-sm">Add a place</h2>
        <IconButton icon="close" label="Close" @click="emit('close')" />
      </header>

      <div class="flex min-h-0 flex-col gap-4 overflow-y-auto px-7 py-5">
        <FormField
          label="Place name"
          for="add-place-name"
          :error="touched && nameError ? nameError : ''"
          :count="name.length > PLACE_NAME_MAX - 10 ? name.length : null"
          :max="PLACE_NAME_MAX"
        >
          <input
            id="add-place-name"
            v-model="name"
            type="text"
            autocomplete="off"
            placeholder="Town, neighbourhood or landmark"
            :class="inputClass"
          />
        </FormField>

        <div class="grid gap-3 sm:grid-cols-2">
          <FormField label="Country" for="add-place-country">
            <div class="relative">
              <select
                id="add-place-country"
                v-model="country"
                :class="selectClass"
                class="bg-surface"
                :disabled="countries.isPending.value"
              >
                <option value="" disabled>{{ countries.isPending.value ? 'Loading' : 'Pick a country' }}</option>
                <option v-for="item in countryList" :key="item.code" :value="item.code">{{ item.name }}</option>
              </select>
              <AppIcon
                name="chevron-down"
                :size="16"
                class="pointer-events-none absolute top-1/2 right-3.5 -translate-y-1/2 text-mute"
              />
            </div>
          </FormField>
          <FormField
            v-if="!country || regions.isPending.value || needsRegion"
            :label="regionWord"
            for="add-place-region"
          >
            <div class="relative">
              <select
                id="add-place-region"
                v-model="region"
                :class="selectClass"
                class="bg-surface"
                :disabled="!country || regions.isPending.value"
              >
                <option value="" disabled>
                  {{ country && regions.isPending.value ? 'Loading' : `Pick a ${regionWord.toLowerCase()}` }}
                </option>
                <option v-for="item in regionList" :key="item.code" :value="item.code">{{ item.name }}</option>
              </select>
              <AppIcon
                name="chevron-down"
                :size="16"
                class="pointer-events-none absolute top-1/2 right-3.5 -translate-y-1/2 text-mute"
              />
            </div>
          </FormField>
        </div>

        <fieldset class="m-0 flex flex-col gap-2 border-0 p-0">
          <legend class="mb-2 text-small font-semibold text-mute">Where it goes on the map</legend>
          <label
            class="flex cursor-pointer items-start gap-3 rounded-[18px] border px-4 py-3"
            :class="spot === 'area' ? 'border-ink' : 'border-edge'"
          >
            <input
              type="radio"
              name="add-place-spot"
              value="area"
              :checked="spot === 'area'"
              class="mt-1 accent-primary"
              @change="useArea"
            />
            <span class="flex flex-col">
              <span class="font-semibold">{{ areaName ? `Middle of ${areaName}` : 'Middle of the area' }}</span>
              <span class="text-small text-mute">Shown as approximate until a moderator sets the exact spot.</span>
            </span>
          </label>
          <label
            v-if="canLocate"
            class="flex cursor-pointer items-start gap-3 rounded-[18px] border px-4 py-3"
            :class="spot === 'here' ? 'border-ink' : 'border-edge'"
          >
            <input
              type="radio"
              name="add-place-spot"
              value="here"
              :checked="spot === 'here'"
              :disabled="!country"
              class="mt-1 accent-primary"
              @change="useHere"
            />
            <span class="flex flex-col">
              <span class="font-semibold">Where I am now</span>
              <span class="text-small text-mute">
                <template v-if="locating">Finding where you are</template>
                <template v-else-if="coords">Pinned near {{ coords.lat }}, {{ coords.lng }}</template>
                <template v-else>Uses your device location, rounded to about a kilometre.</template>
              </span>
            </span>
          </label>
          <p v-if="locateError" class="text-caption text-mute" role="status">{{ locateError }}</p>
        </fieldset>

        <div
          v-if="existing"
          class="flex flex-wrap items-center gap-3 rounded-[18px] bg-tile px-4 py-3"
          role="alert"
          data-add-place-existing
        >
          <AppIcon name="location-outline" :size="22" class="shrink-0" />
          <span class="flex min-w-0 flex-1 flex-col">
            <span class="font-semibold">{{ existing.name }} is already a place</span>
            <span v-if="placeArea(existing)" class="truncate text-small text-mute">{{ placeArea(existing) }}</span>
          </span>
          <button type="button" :class="primaryButton" @click="emit('chosen', existing)">
            Use {{ existing.name }}
          </button>
        </div>

        <p v-else class="flex items-start gap-2 text-small text-ink-soft">
          <AppIcon name="people-outline" :size="18" class="mt-0.5 shrink-0" />
          <span>
            <strong class="font-semibold">{{ preview }}</strong>
            shows on your post right away. Everyone else can find it in search once a moderator checks it.
          </span>
        </p>
      </div>

      <footer class="flex shrink-0 flex-wrap items-center justify-end gap-3 border-t border-line px-7 py-3.5">
        <span v-if="error" class="mr-auto text-caption text-like" role="alert">{{ error }}</span>
        <span v-else-if="touched && missing" class="mr-auto text-caption text-mute">{{ missing }}</span>
        <button type="button" :class="secondaryButton" @click="emit('close')">Cancel</button>
        <button type="submit" :class="primaryButton" :disabled="(touched && !ready) || create.isPending.value">
          {{ create.isPending.value ? 'Adding' : 'Add place' }}
        </button>
      </footer>
    </form>
  </ModalShell>
</template>
