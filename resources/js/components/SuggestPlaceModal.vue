<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import FormField from '@/components/FormField.vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import { usePlaceCountries, usePlaceRegions, useSuggestPlaceEdit } from '@/composables/usePlaces'
import { getErrorMessage } from '@/lib/http'
import type { Place } from '@/types/pixelfed'
import { inputClass, primaryButton, secondaryButton, selectClass, textareaClass } from '@/utils/form'
import { cleanPlaceName, PLACE_NOTE_MAX, placeNameError, regionLabel } from '@/utils/places'

const props = defineProps<{
  place: Place
}>()

const emit = defineEmits<{
  close: []
  sent: []
}>()

const countries = usePlaceCountries()
const suggest = useSuggestPlaceEdit()

const name = ref(props.place.name)
const country = ref((props.place.country_code ?? '').toUpperCase())
const region = ref(props.place.admin1_code ?? '')
const note = ref('')
const error = ref('')

const regions = usePlaceRegions(country)

const countryList = computed(() => countries.data.value ?? [])
const regionList = computed(() => regions.data.value ?? [])
const regionWord = computed(() => regionLabel(country.value))
const needsRegion = computed(() => regionList.value.length > 0)
const cleanName = computed(() => cleanPlaceName(name.value))
const cleanNote = computed(() => note.value.trim())
const nameChanged = computed(() => cleanName.value !== props.place.name)
const areaChanged = computed(
  () =>
    country.value !== (props.place.country_code ?? '').toUpperCase() ||
    (needsRegion.value && region.value !== (props.place.admin1_code ?? '')),
)
const nameError = computed(() => (nameChanged.value ? placeNameError(name.value) : ''))
const missing = computed(() => {
  if (nameError.value) {
    return nameError.value
  }
  if (areaChanged.value && !country.value) {
    return 'Pick a country.'
  }
  if (areaChanged.value && needsRegion.value && !region.value) {
    return `Pick a ${regionWord.value.toLowerCase()}.`
  }
  if (!nameChanged.value && !areaChanged.value && !cleanNote.value) {
    return 'Change something or add a note for moderators.'
  }
  if (cleanNote.value.length > PLACE_NOTE_MAX) {
    return `Keep the note under ${PLACE_NOTE_MAX} characters.`
  }
  return ''
})
const ready = computed(() => !missing.value && !regions.isPending.value && !suggest.isPending.value)

watch(country, (value, previous) => {
  if (previous !== undefined && value !== previous) {
    region.value = ''
  }
})

function submit() {
  if (!ready.value) {
    return
  }
  error.value = ''
  suggest.mutate(
    {
      id: String(props.place.id),
      input: {
        name: nameChanged.value ? cleanName.value : null,
        country_code: areaChanged.value ? country.value : null,
        admin1_code: areaChanged.value && needsRegion.value ? region.value : null,
        note: cleanNote.value || null,
      },
    },
    {
      onSuccess: () => emit('sent'),
      onError: (failure) => {
        error.value = getErrorMessage(failure, 'Your suggestion could not be sent.')
      },
    },
  )
}
</script>

<template>
  <ModalShell label="Suggest an edit" panel="w-full max-w-[520px]" @close="emit('close')">
    <form
      class="flex max-h-full w-full flex-col overflow-hidden rounded-tile bg-surface"
      data-suggest-place-modal
      novalidate
      @submit.prevent="submit"
    >
      <header class="flex h-16 shrink-0 items-center justify-between gap-3 border-b border-line pr-3 pl-7">
        <h2 class="truncate font-display text-title-sm">Suggest an edit</h2>
        <IconButton icon="close" label="Close" @click="emit('close')" />
      </header>

      <div class="flex min-h-0 flex-col gap-4 overflow-y-auto px-7 py-5">
        <p class="text-small text-ink-soft">Moderators check suggestions before anything changes.</p>
        <FormField label="Place name" for="suggest-place-name" :error="nameError">
          <input id="suggest-place-name" v-model="name" type="text" autocomplete="off" :class="inputClass" />
        </FormField>

        <div class="grid gap-3 sm:grid-cols-2">
          <FormField label="Country" for="suggest-place-country">
            <div class="relative">
              <select
                id="suggest-place-country"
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
          <FormField v-if="regions.isPending.value || needsRegion" :label="regionWord" for="suggest-place-region">
            <div class="relative">
              <select
                id="suggest-place-region"
                v-model="region"
                :class="selectClass"
                class="bg-surface"
                :disabled="regions.isPending.value"
              >
                <option value="" disabled>
                  {{ regions.isPending.value ? 'Loading' : `Pick a ${regionWord.toLowerCase()}` }}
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

        <FormField
          label="Note for moderators"
          for="suggest-place-note"
          :count="note.length || null"
          :max="PLACE_NOTE_MAX"
        >
          <textarea
            id="suggest-place-note"
            v-model="note"
            rows="3"
            placeholder="Optional, like where it really is or why the name is wrong"
            :class="textareaClass"
          />
        </FormField>
      </div>

      <footer class="flex shrink-0 flex-wrap items-center justify-end gap-3 border-t border-line px-7 py-3.5">
        <span v-if="error" class="mr-auto text-caption text-like" role="alert">{{ error }}</span>
        <span v-else-if="missing" class="mr-auto text-caption text-mute">{{ missing }}</span>
        <button type="button" :class="secondaryButton" @click="emit('close')">Cancel</button>
        <button type="submit" :class="primaryButton" :disabled="!ready">
          {{ suggest.isPending.value ? 'Sending' : 'Send suggestion' }}
        </button>
      </footer>
    </form>
  </ModalShell>
</template>
