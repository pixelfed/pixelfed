<script setup lang="ts">
import { computed, ref, toRef, watch } from 'vue'
import { COMMENT_POLICIES, QUOTE_POLICIES, VISIBILITIES } from '@/api/compose'
import AppIcon from '@/components/AppIcon.vue'
import AutocompleteList from '@/components/AutocompleteList.vue'
import Avatar from '@/components/Avatar.vue'
import CameraFields from '@/components/camera/CameraFields.vue'
import CirclePicker from '@/components/CirclePicker.vue'
import ComposeRecentTags from '@/components/ComposeRecentTags.vue'
import EmojiButton from '@/components/emoji/EmojiButton.vue'
import FormField from '@/components/FormField.vue'
import PlaceResults from '@/components/PlaceResults.vue'
import QuoteCard from '@/components/QuoteCard.vue'
import SwitchRow from '@/components/SwitchRow.vue'
import SwitchTrack from '@/components/SwitchTrack.vue'
import { useAltRequired } from '@/composables/useAltRequired'
import { useAutocomplete } from '@/composables/useAutocomplete'
import { useCameraView } from '@/composables/useCameraView'
import { useCircleList, useCirclesAvailable } from '@/composables/useCircles'
import { useSelfCollections } from '@/composables/useCollections'
import { useCompose } from '@/composables/useCompose'
import { useProtectedCommentsAvailable, useProtectedReach } from '@/composables/useProtectedComments'
import { useDetectedLanguage, usePostingLanguage } from '@/composables/usePostLanguage'
import { useSession } from '@/composables/useSession'
import { appConfig } from '@/lib/config'
import { prepareLanguageDetection } from '@/lib/detectLanguage'
import { languageName, languageOptions } from '@/lib/languages'
import type { Quote } from '@/types/pixelfed'
import { inputClass, textareaClass } from '@/utils/form'
import { formatCount } from '@/utils/format'
import { audienceHint } from '@/utils/circles'
import { licenseHint } from '@/utils/licenses'
import { placeLabel as formatPlace } from '@/utils/places'
import { SPOILER_LIMIT } from '@/utils/statuses'

withDefaults(
  defineProps<{
    captionLimit: number
    altLimit: number
    accept?: string[]
    quoteBlocked?: string
  }>(),
  {
    accept: () => [],
    quoteBlocked: '',
  },
)

const emit = defineEmits<{
  files: [files: File[]]
}>()

const { user } = useSession()
const { draft, items, selected, selectedIndex, toggleCollection, maxCollections, camera, readCameras } = useCompose()
const { settings: mediaSettings } = useCameraView()
const altRequired = useAltRequired()
const altNeeded = computed(() => altRequired.value && selected.value?.kind === 'image')

const captionInput = ref<HTMLTextAreaElement | null>(null)
const suggest = useAutocomplete(toRef(draft, 'caption'), captionInput)

const placeOpen = ref(false)
const placeQuery = ref('')
const collectionsOpen = ref(false)

const collections = useSelfCollections()

const posting = usePostingLanguage()
const detected = useDetectedLanguage(() => draft.caption, posting)
const language = computed({
  get: () => draft.language ?? detected.value ?? posting.value,
  set: (value: string) => {
    draft.language = value
  },
})
const autoDetected = computed(() => !draft.language && !!detected.value)
const languageChoices = computed(() => languageOptions([language.value]))
const languageLabel = computed(() => languageName(language.value))
const detectedName = computed(() => languageName(detected.value))

const domain = appConfig.domain
const localForced = computed(() => !!draft.quote?.local_only)
const localOnly = computed({
  get: () => draft.localOnly || localForced.value,
  set: (value: boolean) => {
    draft.localOnly = value
  },
})
const localHint = computed(() =>
  localForced.value
    ? `The post you're quoting stays on ${domain}, so this one does too.`
    : "People on other servers can't see it, reply to it or share it.",
)

const licenses = computed(() => mediaSettings.value?.licenses ?? [])
const license = computed({
  get: () => draft.license ?? mediaSettings.value?.default_license ?? 1,
  set: (value: number) => {
    draft.license = value
  },
})
const licenseLabel = computed(() => licenses.value.find((option) => option.id === license.value)?.title ?? '')

const placeLabel = computed(() => (draft.place ? formatPlace(draft.place) : 'Add location'))
const ownCollections = computed(() => collections.data.value ?? [])
const collectionLabel = computed(() => {
  const count = draft.collectionIds.length
  return count === 0 ? '' : `${count} selected`
})

const cameraMode = computed(() => mediaSettings.value?.camera_mode ?? 'off')
const cameraOn = computed(() => cameraMode.value !== 'off' && !!mediaSettings.value?.camera_details)
const cameraAccountHidden = computed(() => cameraMode.value !== 'off' && mediaSettings.value?.camera_details === false)
const photoKeys = computed(() => items.value.filter((item) => item.kind === 'image').map((item) => item.key))
const cameraId = computed(() => (selected.value?.kind === 'image' ? selected.value.key : null))
const cameraEntry = computed(() => (cameraId.value ? (camera.entries[cameraId.value] ?? null) : null))
const cameraEdited = computed(() => !!cameraId.value && !!cameraEntry.value?.source && !camera.fromFile(cameraId.value))

function resetCamera() {
  if (cameraId.value) {
    camera.reset(cameraId.value)
  }
}

watch(
  [photoKeys, cameraOn],
  ([keys, on]) => {
    if (on && keys.some((key) => !camera.entries[key])) {
      void readCameras(keys)
    }
  },
  { immediate: true },
)

function choosePlace(place: (typeof draft)['place']) {
  draft.place = place
  placeOpen.value = false
  placeQuery.value = ''
}

const quotePreview = computed<Quote | null>(() => {
  const target = draft.quote
  if (!target) {
    return null
  }
  const inner = target.quote
  const account = inner?.quoted_status?.account
  const shallow: Quote | null = inner
    ? {
        state: inner.state,
        quoted_status_id: inner.quoted_status_id,
        quoted_account: account ? { id: account.id, acct: account.acct, username: account.username } : null,
      }
    : null
  return {
    state: 'accepted',
    quoted_status: { ...target, quote: shallow },
    quoted_status_id: target.id,
    quoted_account: null,
    quoted_url: String(target.url ?? target.uri ?? ''),
  }
})
const remoteHost = computed(() => {
  const acct = draft.quote?.account.acct ?? ''
  return acct.includes('@') ? (acct.split('@').pop() ?? null) : null
})

function pickFiles(event: Event) {
  const input = event.target as HTMLInputElement
  const files = Array.from(input.files ?? [])
  input.value = ''
  if (files.length) {
    emit('files', files)
  }
}

const row = 'flex min-h-14 w-full items-center gap-3 text-left text-[15px]'

const protectedAvailable = useProtectedCommentsAvailable()
const circlesAvailable = useCirclesAvailable()
const circleMode = computed(() => draft.visibility === 'circle')
const protectable = computed(() => draft.visibility !== 'private' && !circleMode.value)
const protecting = computed(() => protectedAvailable.value && draft.protectComments && protectable.value)
const circlePolicy = computed(() => protecting.value && draft.commentPolicy === 'circle')
const circleList = useCircleList(() => circlesAvailable.value && (circleMode.value || protecting.value))
const ownCircles = circleList.owned
const audienceOptions = computed(() =>
  circlesAvailable.value && !draft.quote ? [...VISIBILITIES, { value: 'circle', label: 'Circle' }] : VISIBILITIES,
)
const commentOptions = computed(() =>
  circlesAvailable.value ? [...COMMENT_POLICIES, { value: 'circle', label: 'People in a circle' }] : COMMENT_POLICIES,
)
const reachOptions = computed(() => {
  const circle = draft.circle
  if (!circle) {
    return []
  }
  return [
    {
      value: 'members' as const,
      label: `Only ${circle.name}`,
      hint: audienceHint('members', circle.members_count, domain),
    },
    {
      value: 'everyone' as const,
      label: `Everyone on ${domain}`,
      hint: audienceHint('everyone', circle.members_count, domain),
    },
  ]
})
const commentsHint = computed(() => {
  if (circleMode.value) {
    return draft.comments ? 'From people in the circle.' : 'Off locks comments. You can unlock them later.'
  }
  return protecting.value ? 'Off locks comments. You can unlock them later.' : ''
})

watch(
  [() => circleMode.value || circlePolicy.value, ownCircles],
  ([needed, list]) => {
    const current = draft.circle
    if (current && list.length && !list.some((circle) => circle.id === current.id)) {
      draft.circle = list[0]
      return
    }
    if (needed && !current && list.length) {
      draft.circle = list[0]
    }
  },
  { immediate: true },
)

watch(
  () => draft.quote,
  (quote) => {
    if (quote && draft.visibility === 'circle') {
      draft.visibility = 'public'
    }
  },
)
const reach = useProtectedReach(protecting)
const reachText = computed(() => {
  const value = reach.data.value
  return value && value.followers > 0
    ? `: ${formatCount(value.reachable)} of your ${formatCount(value.followers)} followers`
    : ''
})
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
          :placeholder="draft.quote ? 'Say something about this' : 'Write a caption'"
          class="block w-full resize-none bg-transparent text-[16px] leading-[1.45] outline-none placeholder:text-mute"
          @input="suggest.detect"
          @click="suggest.detect"
          @keyup="suggest.onKeyup"
          @keydown="suggest.onKeydown"
          @focus="prepareLanguageDetection"
          @blur="suggest.onBlur"
        />
        <AutocompleteList :autocomplete="suggest" placement="below" />
      </div>
      <div class="-ml-2 flex items-center justify-between gap-2">
        <div class="flex min-w-0 items-center gap-1">
          <EmojiButton :field="captionInput" />
          <ComposeRecentTags
            :caption="draft.caption"
            :limit="captionLimit"
            :field="captionInput"
            @update="draft.caption = $event"
          />
        </div>
        <span class="text-caption" :class="draft.caption.length > captionLimit ? 'text-like' : 'text-mute'">
          {{ draft.caption.length }} / {{ captionLimit }}
        </span>
      </div>
    </div>

    <div v-if="quotePreview" class="flex flex-col gap-2.5 pb-4" data-compose-quote>
      <span class="text-small font-semibold text-mute">Quoting</span>
      <QuoteCard :quote="quotePreview" :variant="items.length ? 'compact' : 'big'" :link="false" />
      <p v-if="quoteBlocked" class="flex items-center gap-2 text-small font-semibold text-like" role="alert">
        <AppIcon name="ban-outline" :size="16" />
        {{ quoteBlocked }}
      </p>
      <div v-if="!items.length" class="flex items-center gap-2.5">
        <label
          class="inline-flex h-10 cursor-pointer items-center gap-2 rounded-full bg-tile px-3.5 text-[14px] font-semibold focus-within:ring-2 focus-within:ring-accent hover:bg-hover"
        >
          <AppIcon name="images-outline" :size="18" />
          Add photos
          <input type="file" multiple :accept="accept.join(',')" class="sr-only" @change="pickFiles" />
        </label>
        <span class="text-small text-mute">Optional</span>
      </div>
      <p v-if="remoteHost && !quoteBlocked" class="flex items-start gap-2 text-small leading-[1.45] text-mute">
        <span class="mt-px shrink-0"><AppIcon name="information-circle-outline" :size="16" /></span>
        <span>
          {{ remoteHost }} will be asked to approve this quote. Your words post right away, and the quoted post shows up
          once they say yes, usually within seconds.
        </span>
      </p>
    </div>

    <div v-if="selected" class="flex flex-col gap-1.5 border-t border-line py-4">
      <label for="compose-alt" class="flex items-center gap-2 text-small font-semibold text-mute">
        Alt text for {{ selected.kind === 'video' ? 'video' : 'photo' }} {{ selectedIndex + 1 }}
        <span v-if="altNeeded" class="font-normal" data-alt-required>Required</span>
      </label>
      <textarea
        id="compose-alt"
        v-model="selected.alt"
        rows="2"
        :maxlength="altLimit"
        :required="altNeeded"
        :aria-required="altNeeded"
        placeholder="Describe this for people who can't see it"
        :class="textareaClass"
      />
    </div>

    <div class="flex flex-col border-t border-line">
      <button v-if="items.length" type="button" :class="row" :aria-expanded="placeOpen" @click="placeOpen = !placeOpen">
        <AppIcon name="location-outline" :size="22" />
        <span class="min-w-0 flex-1 truncate">{{ placeLabel }}</span>
        <span class="text-mute">
          <AppIcon :name="placeOpen ? 'chevron-down' : 'chevron-forward'" :size="18" />
        </span>
      </button>

      <div v-if="placeOpen && items.length" class="flex flex-col gap-1 pb-3">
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
        <PlaceResults :query="placeQuery" @choose="choosePlace" />
      </div>

      <label :class="row">
        <AppIcon :name="circleMode ? 'people-circle-outline' : 'earth-outline'" :size="22" />
        <span class="flex-1">Audience</span>
        <span class="relative flex items-center text-mute">
          <select
            v-model="draft.visibility"
            aria-label="Audience"
            class="h-touch cursor-pointer appearance-none bg-transparent pr-6 text-right outline-none focus-visible:text-ink"
          >
            <option v-for="option in audienceOptions" :key="option.value" :value="option.value">
              {{ option.label }}
            </option>
          </select>
          <span class="pointer-events-none absolute right-0">
            <AppIcon name="chevron-down" :size="16" />
          </span>
        </span>
      </label>

      <div v-if="circleMode" class="flex flex-col" data-compose-circle>
        <CirclePicker v-model="draft.circle" :circles="ownCircles" :loading="circleList.query.isPending.value" />
        <fieldset v-if="reachOptions.length" class="flex flex-col gap-2 pb-4">
          <legend class="mb-2 text-small font-semibold text-mute">Who can see it</legend>
          <label
            v-for="option in reachOptions"
            :key="option.value"
            class="flex cursor-pointer items-start gap-3 rounded-2xl border px-3.5 py-3"
            :class="draft.circleAudience === option.value ? 'border-ink' : 'border-line'"
          >
            <input
              v-model="draft.circleAudience"
              type="radio"
              name="compose-circle-reach"
              :value="option.value"
              class="mt-0.5 size-[18px] shrink-0 accent-[var(--color-ink)]"
            />
            <span class="flex min-w-0 flex-col gap-0.5">
              <span class="truncate text-[15px] font-semibold">{{ option.label }}</span>
              <span class="text-caption text-mute">{{ option.hint }}</span>
            </span>
          </label>
        </fieldset>
      </div>

      <button
        v-if="!circleMode"
        type="button"
        role="switch"
        :aria-checked="localOnly"
        :disabled="localForced"
        class="flex min-h-14 w-full items-center gap-3 py-2 text-left text-[15px] disabled:opacity-60"
        data-compose-local-only
        @click="localOnly = !localOnly"
      >
        <AppIcon name="home-outline" :size="22" class="shrink-0" />
        <span class="flex min-w-0 flex-1 flex-col gap-0.5">
          <span>Only on {{ domain }}</span>
          <span class="text-caption leading-[1.45] text-mute">{{ localHint }}</span>
        </span>
        <SwitchTrack :on="localOnly" />
      </button>

      <label
        class="-mx-2.5 flex min-h-14 items-center gap-3 rounded-xl px-2.5 text-left text-[15px] transition-colors"
        :class="autoDetected ? 'bg-accent/7' : ''"
        data-compose-language
      >
        <AppIcon name="language-outline" :size="22" />
        <span class="flex-1">Language</span>
        <span
          class="relative flex h-touch min-w-0 items-center gap-1.5 has-[select:focus-visible]:text-ink"
          :class="autoDetected ? 'text-ink' : 'text-mute'"
        >
          <span v-if="autoDetected" class="shrink-0 rounded-full bg-tile px-2 py-0.5 text-caption font-bold">
            Detected
          </span>
          <span class="truncate">{{ languageLabel }}</span>
          <AppIcon name="chevron-down" :size="16" />
          <select v-model="language" aria-label="Post language" class="absolute inset-0 cursor-pointer opacity-0">
            <option v-for="option in languageChoices" :key="option.value" :value="option.value">
              {{ option.label }}
            </option>
          </select>
        </span>
      </label>
      <p v-if="autoDetected" class="pt-1.5 pb-3 text-caption leading-[1.45] text-mute">
        This looks like {{ detectedName }}, so the post is marked {{ detectedName }}. Pick another language if that's
        wrong.
      </p>

      <label
        v-if="items.length && licenses.length"
        class="flex min-h-14 w-full items-center gap-3 py-2 text-left text-[15px]"
        data-compose-license
      >
        <AppIcon name="document-text-outline" :size="22" class="shrink-0" />
        <span class="flex min-w-0 flex-1 flex-col gap-0.5">
          <span>License</span>
          <span class="text-caption leading-[1.45] text-mute">{{ licenseHint(license) }}</span>
        </span>
        <span class="relative flex h-touch shrink-0 items-center gap-1.5 text-mute has-[select:focus-visible]:text-ink">
          <span>{{ licenseLabel }}</span>
          <AppIcon name="chevron-down" :size="16" />
          <select v-model="license" aria-label="License" class="absolute inset-0 cursor-pointer opacity-0">
            <option v-for="option in licenses" :key="option.id" :value="option.id">
              {{ option.title.startsWith('CC ') ? `${option.title} (${option.name})` : option.title }}
            </option>
          </select>
        </span>
      </label>

      <label v-if="draft.visibility !== 'private' && !circleMode" :class="row">
        <AppIcon name="quote" :size="22" />
        <span class="flex-1">Who can quote</span>
        <span class="relative flex items-center text-mute">
          <select
            v-model="draft.quotePolicy"
            aria-label="Who can quote this post"
            class="h-touch cursor-pointer appearance-none bg-transparent pr-6 text-right outline-none focus-visible:text-ink"
          >
            <option v-for="option in QUOTE_POLICIES" :key="option.value" :value="option.value">
              {{ option.label }}
            </option>
          </select>
          <span class="pointer-events-none absolute right-0">
            <AppIcon name="chevron-down" :size="16" />
          </span>
        </span>
      </label>

      <template v-if="ownCollections.length > 0 && items.length && !circleMode">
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

    <div v-if="cameraOn && photoKeys.length" data-camera-compose class="flex flex-col border-t border-line">
      <SwitchRow v-model="draft.camera" label="Camera details" hint="Show the camera and settings on this post." />
      <div v-if="draft.camera && cameraEntry" class="flex flex-col gap-3 pb-4">
        <div class="flex items-center justify-between gap-3">
          <span class="text-small font-semibold text-mute">
            Photo {{ selectedIndex + 1 }}{{ cameraEdited ? ', edited' : cameraEntry.source ? ', from the file' : '' }}
          </span>
          <button
            v-if="cameraEdited"
            type="button"
            class="min-h-touch text-small font-semibold text-accent"
            @click="resetCamera"
          >
            Reset to the file
          </button>
        </div>
        <p v-if="!cameraEntry.source" class="-mt-1 text-caption text-mute">
          No camera details in this file. Add them yourself, like for a film scan.
        </p>
        <CameraFields v-model:form="cameraEntry.form" :show-date="mediaSettings?.camera_date" />
      </div>
    </div>
    <p v-else-if="cameraAccountHidden && photoKeys.length" class="border-t border-line py-4 text-caption text-mute">
      Camera details are hidden on your posts.
      <RouterLink :to="{ name: 'settingsMedia' }" class="font-semibold text-accent">Change this in Settings</RouterLink>
    </p>

    <div class="flex flex-col border-t border-line">
      <SwitchRow v-model="draft.sensitive" label="Sensitive content" hint="Hide this post behind a warning." />
      <div v-if="draft.sensitive" class="pb-4">
        <FormField label="Content warning" for="compose-spoiler" :count="draft.spoiler.length" :max="SPOILER_LIMIT">
          <input
            id="compose-spoiler"
            v-model="draft.spoiler"
            type="text"
            autocomplete="off"
            placeholder="Optional, shown over the hidden post"
            :class="inputClass"
          />
        </FormField>
      </div>
      <template v-if="protectedAvailable && !circleMode">
        <SwitchRow
          v-model="draft.protectComments"
          label="Protect comments"
          :disabled="!protectable"
          :hint="
            protectable
              ? 'You decide who can comment, and only comments you let in are shown.'
              : 'Works on public and unlisted posts.'
          "
        />
        <div v-if="protecting" class="flex flex-col pb-3" data-compose-protected>
          <label :class="row">
            <AppIcon name="chatbubbles-outline" :size="22" />
            <span class="flex-1 whitespace-nowrap">Who can comment</span>
            <span class="relative flex items-center text-mute">
              <select
                v-model="draft.commentPolicy"
                aria-label="Who can comment"
                class="h-touch cursor-pointer appearance-none bg-transparent pr-6 text-right outline-none focus-visible:text-ink"
              >
                <option v-for="option in commentOptions" :key="option.value" :value="option.value">
                  {{ option.label }}
                </option>
              </select>
              <span class="pointer-events-none absolute right-0">
                <AppIcon name="chevron-down" :size="16" />
              </span>
            </span>
          </label>
          <CirclePicker
            v-if="circlePolicy"
            v-model="draft.circle"
            :circles="ownCircles"
            :loading="circleList.query.isPending.value"
            legend="Which circle can comment"
          />
          <SwitchRow
            v-model="draft.hideNewAccounts"
            label="Hide comments from new accounts"
            hint="Comments from accounts less than a week old wait for you."
          />
          <p
            class="mt-1 rounded-2xl bg-tile px-3.5 py-3 text-caption leading-[1.45] text-ink-soft"
            data-protected-reach
          >
            Fewer people will see this post. Only followers on servers that support protected comments get it{{
              reachText
            }}. This can't be turned off after you share.
          </p>
        </div>
      </template>
      <SwitchRow v-model="draft.comments" label="Allow comments" :hint="commentsHint" />
    </div>
  </div>
</template>
