<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import FormField from '@/components/FormField.vue'
import IconButton from '@/components/IconButton.vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import {
  useAdminPlace,
  useAdminPlaces,
  useApproveAdminPlace,
  useHideAdminPlace,
  useMergeAdminPlace,
  useUpdateAdminPlace,
} from '@/composables/useAdminPlaces'
import { usePlaceCountries, usePlaceRegions } from '@/composables/usePlaces'
import { getErrorMessage } from '@/lib/http'
import type { AdminPlace, AdminPlaceChanges, AdminPlaceDetail, AdminPlaceMini } from '@/types/admin'
import { inputClass, primaryButton, secondaryButton, selectClass } from '@/utils/form'
import { formatDate, pluralize } from '@/utils/format'
import { cleanPlaceName, placeArea, placeNameError, regionLabel } from '@/utils/places'

const props = defineProps<{
  id: string
  canAct: boolean
}>()

const emit = defineEmits<{
  close: []
  done: [message: string, next: string | null]
}>()

const detail = useAdminPlace(() => props.id)
const approve = useApproveAdminPlace()
const hide = useHideAdminPlace()
const merge = useMergeAdminPlace()
const update = useUpdateAdminPlace()
const countries = usePlaceCountries()

const place = computed(() => detail.data.value ?? null)
const editing = ref(false)
const name = ref('')
const country = ref('')
const region = ref('')
const lat = ref('')
const lng = ref('')
const editError = ref('')
const mergeQuery = ref('')
const merging = ref<AdminPlaceMini | null>(null)
const hiding = ref(false)
const actionError = ref('')

const regions = usePlaceRegions(country)
const mergeTerm = computed(() => mergeQuery.value.trim())
const mergeSearch = useAdminPlaces('all', mergeTerm, 1, () => editing.value === false && mergeTerm.value.length >= 2)

const community = computed(() => place.value?.source === 'community')
const live = computed(() => place.value?.status === 'approved' || place.value?.status === 'pending')
const canMerge = computed(() => props.canAct && community.value && live.value)
const mergeResults = computed(() =>
  mergeTerm.value.length >= 2
    ? ((mergeSearch.data.value?.data ?? []) as AdminPlace[]).filter((item) => item.id !== props.id).slice(0, 6)
    : [],
)
const lookalikes = computed(() => (place.value?.lookalikes ?? []).filter((item) => item.status === 'approved'))
const regionList = computed(() => regions.data.value ?? [])
const needsRegion = computed(() => regionList.value.length > 0)
const mapUrl = computed(() => {
  const value = place.value
  if (value?.lat == null || value?.lng == null) {
    return null
  }
  return value.approximate
    ? `https://www.openstreetmap.org/#map=7/${value.lat}/${value.lng}`
    : `https://www.openstreetmap.org/?mlat=${value.lat}&mlon=${value.lng}#map=13/${value.lat}/${value.lng}`
})
const mergeBody = computed(() => {
  const value = place.value
  const target = merging.value
  if (!value || !target) {
    return ''
  }
  const where = [target.name, placeArea(target)].filter(Boolean).join(', ')
  const moved = value.posts ? `${pluralize(value.posts, 'post moves', 'posts move')} to ${where}. ` : ''
  return `${moved}People searching for ${value.name} find ${target.name} instead. This can't be undone.`
})
const statusLabel = computed(
  () =>
    ({
      approved: community.value ? 'Approved' : 'Official',
      pending: 'Waiting for review',
      hidden: 'Hidden',
      merged: 'Merged',
    })[place.value?.status ?? 'approved'],
)

const changes = computed<AdminPlaceChanges>(() => {
  const value = place.value
  if (!value) {
    return {}
  }
  const next: AdminPlaceChanges = {}
  const cleanName = cleanPlaceName(name.value)
  if (cleanName !== value.name) {
    next.name = cleanName
  }
  const regionCode = needsRegion.value ? region.value || null : null
  if (country.value !== (value.country_code ?? '') || regionCode !== (needsRegion.value ? value.admin1_code : null)) {
    next.country_code = country.value
    next.admin1_code = regionCode
  }
  const exactBefore = !value.approximate && value.lat != null ? `${value.lat},${value.lng}` : ''
  const exactAfter = lat.value.trim() || lng.value.trim() ? `${Number(lat.value)},${Number(lng.value)}` : ''
  if (exactAfter !== exactBefore) {
    next.lat = exactAfter ? Number(lat.value) : null
    next.lng = exactAfter ? Number(lng.value) : null
  }
  return next
})
const editProblem = computed(() => {
  if (changes.value.name !== undefined && placeNameError(name.value)) {
    return placeNameError(name.value)
  }
  if (changes.value.country_code !== undefined) {
    if (!country.value) {
      return 'Pick a country.'
    }
    if (needsRegion.value && !region.value) {
      return `Pick a ${regionLabel(country.value).toLowerCase()}.`
    }
  }
  const a = lat.value.trim()
  const b = lng.value.trim()
  if (a || b) {
    const y = Number(a)
    const x = Number(b)
    if (!a || !b || !Number.isFinite(y) || !Number.isFinite(x)) {
      return 'Enter both latitude and longitude, or leave both empty.'
    }
    if (Math.abs(y) > 90 || Math.abs(x) > 180) {
      return 'Latitude is -90 to 90 and longitude is -180 to 180.'
    }
  }
  return ''
})
const canSave = computed(
  () =>
    Object.keys(changes.value).length > 0 && !editProblem.value && !regions.isPending.value && !update.isPending.value,
)

function startEdit(value: AdminPlaceDetail) {
  name.value = value.name
  country.value = value.country_code ?? ''
  region.value = value.admin1_code ?? ''
  lat.value = !value.approximate && value.lat != null ? String(value.lat) : ''
  lng.value = !value.approximate && value.lng != null ? String(value.lng) : ''
  editError.value = ''
  editing.value = true
}

function save() {
  if (!canSave.value || !place.value) {
    return
  }
  editError.value = ''
  update.mutate(
    { id: place.value.id, changes: changes.value },
    {
      onSuccess: (saved) => {
        editing.value = false
        emit('done', `${saved.name} is updated.`, saved.id)
      },
      onError: (failure) => {
        editError.value = getErrorMessage(failure, 'The place could not be saved.')
      },
    },
  )
}

function approvePlace() {
  const value = place.value
  if (!value) {
    return
  }
  actionError.value = ''
  approve.mutate(value.id, {
    onSuccess: (saved) => emit('done', `${saved.name} is approved. Everyone can find it now.`, null),
    onError: (failure) => {
      actionError.value = getErrorMessage(failure, 'The place could not be approved.')
    },
  })
}

function hidePlace() {
  const value = place.value
  if (!value) {
    return
  }
  actionError.value = ''
  hide.mutate(value.id, {
    onSuccess: (result) => {
      hiding.value = false
      emit(
        'done',
        result.posts
          ? `${value.name} is hidden and removed from ${pluralize(result.posts, 'post', 'posts')}.`
          : `${value.name} is hidden.`,
        null,
      )
    },
    onError: (failure) => {
      actionError.value = getErrorMessage(failure, 'The place could not be hidden.')
    },
  })
}

function mergePlace() {
  const value = place.value
  const target = merging.value
  if (!value || !target) {
    return
  }
  actionError.value = ''
  merge.mutate(
    { id: value.id, into: target.id },
    {
      onSuccess: (result) => {
        merging.value = null
        mergeQuery.value = ''
        emit(
          'done',
          result.posts
            ? `${value.name} is merged into ${target.name}. ${pluralize(result.posts, 'post', 'posts')} moved.`
            : `${value.name} is merged into ${target.name}.`,
          null,
        )
      },
      onError: (failure) => {
        actionError.value = getErrorMessage(failure, 'The places could not be merged.')
      },
    },
  )
}

watch(
  () => props.id,
  () => {
    editing.value = false
    mergeQuery.value = ''
    merging.value = null
    hiding.value = false
    actionError.value = ''
  },
)

watch(country, (value, previous) => {
  if (editing.value && previous && value !== previous) {
    region.value = ''
  }
})
</script>

<template>
  <aside
    class="flex flex-col gap-5 rounded-[32px] bg-tile p-6 lg:sticky lg:top-6"
    aria-label="Place details"
    data-place-review
  >
    <div v-if="detail.isPending.value" class="flex flex-col gap-3" aria-busy="true">
      <div class="h-8 w-2/3 rounded-md bg-screen" />
      <div class="h-5 w-1/2 rounded-md bg-screen" />
      <div class="h-32 rounded-[20px] bg-screen" />
    </div>

    <div v-else-if="detail.isError.value || !place" class="flex flex-col gap-2">
      <p class="font-semibold">This place could not be loaded.</p>
      <p class="text-small text-mute">{{ getErrorMessage(detail.error.value) }}</p>
      <button type="button" :class="secondaryButton" class="self-start" @click="emit('close')">Close</button>
    </div>

    <template v-else>
      <header class="flex items-start gap-3">
        <div class="flex min-w-0 flex-1 flex-col gap-1">
          <h2 class="font-display text-[28px] leading-[1.1] font-extrabold tracking-[-0.04em] wrap-anywhere">
            {{ place.name }}
          </h2>
          <p v-if="placeArea(place)" class="text-body text-ink-soft">{{ placeArea(place) }}</p>
        </div>
        <IconButton icon="close" label="Close details" @click="emit('close')" />
      </header>

      <div class="flex flex-wrap gap-1.5">
        <span class="rounded-full bg-surface px-2.5 py-1 text-caption font-semibold">
          {{ community ? 'Community Place' : 'Official Place' }}
        </span>
        <span
          class="rounded-full px-2.5 py-1 text-caption font-semibold"
          :class="place.status === 'pending' ? 'bg-ink text-bg' : 'bg-surface'"
        >
          {{ statusLabel }}
        </span>
        <span v-if="place.approximate" class="rounded-full bg-surface px-2.5 py-1 text-caption font-semibold">
          Approximate spot
        </span>
        <span v-if="place.suggestions" class="rounded-full bg-surface px-2.5 py-1 text-caption font-semibold">
          {{ pluralize(place.suggestions, 'suggestion', 'suggestions') }}
        </span>
      </div>

      <dl class="grid grid-cols-2 gap-3 text-small">
        <div class="flex flex-col gap-0.5 rounded-[18px] bg-surface px-4 py-3">
          <dt class="text-caption text-mute">Posts</dt>
          <dd class="font-display text-[22px] font-extrabold tabular-nums">{{ place.posts }}</dd>
        </div>
        <div class="flex flex-col gap-0.5 rounded-[18px] bg-surface px-4 py-3">
          <dt class="text-caption text-mute">ID</dt>
          <dd class="font-display text-[22px] font-extrabold tabular-nums">{{ place.id }}</dd>
        </div>
        <div v-if="place.created_by" class="col-span-2 flex items-center gap-3 rounded-[18px] bg-surface px-4 py-3">
          <Avatar :src="place.created_by.avatar" :name="place.created_by.acct" :size="36" />
          <span class="flex min-w-0 flex-col">
            <dt class="text-caption text-mute">Added by</dt>
            <dd class="truncate font-semibold">
              <a v-if="place.created_by.url" :href="place.created_by.url" target="_blank" rel="noopener">
                @{{ place.created_by.acct }}
              </a>
              <template v-else>@{{ place.created_by.acct }}</template>
              <span v-if="place.created_at" class="font-normal text-mute">, {{ formatDate(place.created_at) }}</span>
            </dd>
          </span>
        </div>
        <div class="col-span-2 flex flex-col gap-0.5 rounded-[18px] bg-surface px-4 py-3">
          <dt class="text-caption text-mute">Coordinates</dt>
          <dd class="flex flex-wrap items-center gap-x-3">
            <span v-if="place.lat != null" class="tabular-nums">{{ place.lat }}, {{ place.lng }}</span>
            <span v-else class="text-mute">None</span>
            <span v-if="place.approximate" class="text-caption text-mute">Middle of the area</span>
            <a
              v-if="mapUrl"
              :href="mapUrl"
              target="_blank"
              rel="noopener noreferrer"
              class="inline-flex items-center gap-1 text-caption font-semibold text-accent"
            >
              Map
              <AppIcon name="open-outline" :size="14" />
            </a>
          </dd>
        </div>
        <div v-if="place.aliases.length" class="col-span-2 flex flex-col gap-0.5 rounded-[18px] bg-surface px-4 py-3">
          <dt class="text-caption text-mute">Also known as</dt>
          <dd>{{ place.aliases.join(', ') }}</dd>
        </div>
      </dl>

      <p v-if="actionError" class="text-small text-like" role="alert">{{ actionError }}</p>

      <div v-if="canAct && !editing && live" class="flex flex-wrap gap-2.5">
        <button
          v-if="place.status === 'pending'"
          type="button"
          :class="primaryButton"
          :disabled="approve.isPending.value"
          data-place-approve
          @click="approvePlace"
        >
          {{ approve.isPending.value ? 'Approving' : 'Approve' }}
        </button>
        <button type="button" :class="secondaryButton" data-place-edit @click="startEdit(place)">Edit</button>
        <button
          v-if="community"
          type="button"
          class="inline-flex min-h-touch items-center px-2 text-small font-semibold text-like"
          data-place-hide
          @click="hiding = true"
        >
          Hide
        </button>
      </div>

      <form
        v-if="editing"
        class="flex flex-col gap-3 border-t border-line pt-4"
        data-place-edit-form
        novalidate
        @submit.prevent="save"
      >
        <FormField label="Name" for="place-edit-name">
          <input
            id="place-edit-name"
            v-model="name"
            type="text"
            autocomplete="off"
            :class="inputClass"
            class="bg-surface"
          />
        </FormField>
        <div class="grid gap-3 sm:grid-cols-2">
          <FormField label="Country" for="place-edit-country">
            <div class="relative">
              <select id="place-edit-country" v-model="country" :class="selectClass" class="bg-surface">
                <option value="" disabled>Pick a country</option>
                <option v-for="item in countries.data.value ?? []" :key="item.code" :value="item.code">
                  {{ item.name }}
                </option>
              </select>
              <AppIcon
                name="chevron-down"
                :size="16"
                class="pointer-events-none absolute top-1/2 right-3.5 -translate-y-1/2 text-mute"
              />
            </div>
          </FormField>
          <FormField
            v-if="regions.isPending.value || needsRegion"
            :label="regionLabel(country)"
            for="place-edit-region"
          >
            <div class="relative">
              <select
                id="place-edit-region"
                v-model="region"
                :class="selectClass"
                class="bg-surface"
                :disabled="regions.isPending.value"
              >
                <option value="" disabled>{{ regions.isPending.value ? 'Loading' : 'Pick one' }}</option>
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
        <div class="grid grid-cols-2 gap-3">
          <FormField label="Latitude" for="place-edit-lat">
            <input
              id="place-edit-lat"
              v-model="lat"
              type="text"
              inputmode="decimal"
              autocomplete="off"
              placeholder="55.17"
              :class="inputClass"
              class="bg-surface"
            />
          </FormField>
          <FormField label="Longitude" for="place-edit-lng">
            <input
              id="place-edit-lng"
              v-model="lng"
              type="text"
              inputmode="decimal"
              autocomplete="off"
              placeholder="-118.79"
              :class="inputClass"
              class="bg-surface"
            />
          </FormField>
        </div>
        <p class="text-caption text-mute">Leave the coordinates empty to pin it to the middle of the area.</p>
        <p
          v-if="editError || editProblem"
          class="text-caption"
          :class="editError ? 'text-like' : 'text-mute'"
          role="alert"
        >
          {{ editError || editProblem }}
        </p>
        <div class="flex flex-wrap justify-end gap-2.5">
          <button type="button" :class="secondaryButton" @click="editing = false">Cancel</button>
          <button type="submit" :class="primaryButton" :disabled="!canSave">
            {{ update.isPending.value ? 'Saving' : 'Save' }}
          </button>
        </div>
      </form>

      <section v-if="canMerge && !editing" class="flex flex-col gap-2.5 border-t border-line pt-4" data-place-merge>
        <h3 class="text-small font-semibold">Merge into another place</h3>
        <p class="text-caption text-mute">
          Posts move to the other place and this name becomes another way to find it.
        </p>
        <ul v-if="lookalikes.length" class="flex flex-col gap-1.5">
          <li v-for="item in lookalikes" :key="item.id">
            <button
              type="button"
              class="flex w-full items-center gap-3 rounded-[16px] bg-surface px-3.5 py-2.5 text-left hover:ring-1 hover:ring-ink"
              @click="merging = item"
            >
              <AppIcon name="git-merge-outline" :size="18" class="shrink-0" />
              <span class="flex min-w-0 flex-1 flex-col">
                <span class="truncate font-semibold">{{ item.name }}</span>
                <span class="truncate text-caption text-mute">
                  {{
                    [placeArea(item), item.source === 'official' ? 'Official' : 'Community'].filter(Boolean).join(' · ')
                  }}
                </span>
              </span>
              <span class="text-caption font-semibold text-accent">Merge</span>
            </button>
          </li>
        </ul>
        <label
          class="flex h-11 items-center gap-2.5 rounded-full border border-edge bg-surface px-4 text-mute focus-within:border-ink"
        >
          <AppIcon name="search-outline" :size="18" />
          <span class="sr-only">Find a place to merge into</span>
          <input
            v-model="mergeQuery"
            type="text"
            autocomplete="off"
            placeholder="Find a place to merge into"
            class="min-w-0 flex-1 bg-transparent text-[15px] text-ink outline-none placeholder:text-mute"
          />
        </label>
        <ul v-if="mergeResults.length" class="flex flex-col gap-1.5">
          <li v-for="item in mergeResults" :key="item.id">
            <button
              type="button"
              class="flex w-full items-center gap-3 rounded-[16px] bg-surface px-3.5 py-2.5 text-left hover:ring-1 hover:ring-ink"
              @click="merging = item"
            >
              <span class="flex min-w-0 flex-1 flex-col">
                <span class="truncate font-semibold">{{ item.name }}</span>
                <span class="truncate text-caption text-mute">{{ placeArea(item) }}</span>
              </span>
              <span class="text-caption text-mute tabular-nums">{{ pluralize(item.posts, 'post', 'posts') }}</span>
            </button>
          </li>
        </ul>
        <p
          v-else-if="mergeTerm.length >= 2 && mergeSearch.data.value && !mergeSearch.isFetching.value"
          class="text-caption text-mute"
        >
          No approved places match.
        </p>
      </section>
    </template>

    <ConfirmModal
      v-if="merging && place"
      :title="`Merge ${place.name} into ${merging.name}?`"
      :body="mergeBody"
      confirm-label="Merge"
      pending-label="Merging"
      :pending="merge.isPending.value"
      :error="actionError"
      @confirm="mergePlace"
      @close="merging = null"
    />
    <ConfirmModal
      v-if="hiding && place"
      :title="`Hide ${place.name}?`"
      :body="
        place.posts
          ? `It's taken off ${pluralize(place.posts, 'post', 'posts')} and nobody can pick it again.`
          : 'Nobody can pick it again.'
      "
      confirm-label="Hide"
      pending-label="Hiding"
      tone="danger"
      :pending="hide.isPending.value"
      :error="actionError"
      @confirm="hidePlace"
      @close="hiding = false"
    />
  </aside>
</template>
