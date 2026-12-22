<script setup lang="ts">
import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/vue-query'
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { onBeforeRouteLeave, useRouter } from 'vue-router'
import { keys } from '@/api/keys'
import {
  fetchPortfolioPreview,
  fetchPortfolioSettings,
  updatePortfolioSettings,
  type PortfolioSettingsResponse,
} from '@/api/portfolio'
import AppIcon from '@/components/AppIcon.vue'
import FormField from '@/components/FormField.vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import ChoiceChips from '@/components/Settings/ChoiceChips.vue'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import PortfolioCoverModal from '@/components/Settings/PortfolioCoverModal.vue'
import PortfolioCurateModal from '@/components/Settings/PortfolioCurateModal.vue'
import PortfolioGalleryModal from '@/components/Settings/PortfolioGalleryModal.vue'
import PortfolioPreview from '@/components/Settings/PortfolioPreview.vue'
import PortfolioTemplatePicker from '@/components/Settings/PortfolioTemplatePicker.vue'
import SettingsLoadError from '@/components/Settings/SettingsLoadError.vue'
import SettingsNotice from '@/components/Settings/SettingsNotice.vue'
import SettingsSection from '@/components/Settings/SettingsSection.vue'
import SettingsSkeleton from '@/components/Settings/SettingsSkeleton.vue'
import SwitchRow from '@/components/SwitchRow.vue'
import { useSelfCollections } from '@/composables/useCollections'
import { useLayout } from '@/composables/useLayout'
import { useSettingHighlight } from '@/composables/useSettingHighlight'
import { getErrorMessage } from '@/lib/http'
import type { PortfolioViewModel } from '@/portfolio/model'
import {
  BACKGROUND_PRESETS,
  matchingPreset,
  TEMPLATE_DEFAULTS,
  THEME_COLORS,
  type BackgroundPreset,
} from '@/portfolio/theme'
import type {
  PortfolioColors,
  PortfolioFont,
  PortfolioLayout,
  PortfolioSensitive,
  PortfolioSettings,
  PortfolioShape,
  PortfolioSource,
  PortfolioSpacing,
  PortfolioTemplate,
} from '@/portfolio/types'
import { collectionCover } from '@/utils/collections'
import { copyText } from '@/utils/download'
import { formatCount } from '@/utils/format'
import { inputClass, primaryButton, secondaryButton, textareaClass, textButton } from '@/utils/form'

const { t } = useI18n()

type Draft = Omit<PortfolioSettings, 'colors'>

const SOURCE_OPTIONS = computed<{ key: PortfolioSource; label: string }[]>(() => [
  { key: 'recent', label: t('webui.settings.portfolio.source_recent') },
  { key: 'curated', label: t('webui.settings.portfolio.source_curated') },
])
const SENSITIVE_OPTIONS = computed<{ key: PortfolioSensitive; label: string }[]>(() => [
  { key: 'hide', label: t('webui.settings.portfolio.sensitive_hide') },
  { key: 'blur', label: t('webui.settings.portfolio.sensitive_blur') },
])
const LAYOUT_OPTIONS = computed<{ key: PortfolioLayout; label: string }[]>(() => [
  { key: 'grid', label: t('webui.settings.portfolio.layout_grid') },
  { key: 'masonry', label: t('webui.settings.portfolio.layout_masonry') },
  { key: 'rows', label: t('webui.settings.portfolio.layout_rows') },
  { key: 'slideshow', label: t('webui.settings.portfolio.layout_slideshow') },
])
const COLUMN_OPTIONS: { key: '2' | '3' | '4'; label: string }[] = [
  { key: '2', label: '2' },
  { key: '3', label: '3' },
  { key: '4', label: '4' },
]
const SHAPE_OPTIONS = computed<{ key: PortfolioShape; label: string }[]>(() => [
  { key: 'square', label: t('webui.settings.portfolio.shape_square') },
  { key: 'portrait', label: '4:5' },
  { key: 'original', label: t('webui.settings.portfolio.shape_original') },
])
const SPACING_OPTIONS = computed<{ key: PortfolioSpacing; label: string }[]>(() => [
  { key: 'none', label: t('webui.common.none') },
  { key: 'small', label: t('webui.settings.shared.small') },
  { key: 'large', label: t('webui.settings.shared.large') },
])
const FONT_OPTIONS = computed<{ key: PortfolioFont; label: string }[]>(() => [
  { key: 'sans', label: t('webui.settings.portfolio.font_sans') },
  { key: 'serif', label: t('webui.settings.portfolio.font_serif') },
  { key: 'mono', label: t('webui.settings.portfolio.font_mono') },
])
const CV_LABELS = ['CV', 'Résumé', 'Exhibitions', 'Biography']
const CV_LABEL_TEXT = computed<Record<string, string>>(() => ({
  CV: t('webui.settings.portfolio.cv_label_cv'),
  Résumé: t('webui.settings.portfolio.cv_label_resume'),
  Exhibitions: t('webui.settings.portfolio.cv_label_exhibitions'),
  Biography: t('webui.settings.portfolio.cv_label_biography'),
}))
const CV_LABEL_OPTIONS = computed(() => [
  ...CV_LABELS.map((label) => ({ key: label, label: CV_LABEL_TEXT.value[label] })),
  { key: 'custom', label: t('webui.settings.portfolio.custom') },
])
const PRESET_TEXT = computed<Record<string, string>>(() => ({
  white: t('webui.settings.portfolio.preset_white'),
  paper: t('webui.settings.portfolio.preset_paper'),
  linen: t('webui.settings.portfolio.preset_linen'),
  cream: t('webui.settings.portfolio.preset_cream'),
  stone: t('webui.settings.portfolio.preset_stone'),
  mist: t('webui.settings.portfolio.preset_mist'),
  sky: t('webui.settings.portfolio.preset_sky'),
  sage: t('webui.settings.portfolio.preset_sage'),
  blush: t('webui.settings.portfolio.preset_blush'),
  lilac: t('webui.settings.portfolio.preset_lilac'),
  butter: t('webui.settings.portfolio.preset_butter'),
  fog: t('webui.settings.portfolio.preset_fog'),
  black: t('webui.settings.portfolio.preset_black'),
  charcoal: t('webui.settings.portfolio.preset_charcoal'),
  navy: t('webui.settings.portfolio.preset_navy'),
  forest: t('webui.settings.portfolio.preset_forest'),
  oxblood: t('webui.settings.portfolio.preset_oxblood'),
}))
const COLOR_FIELDS = computed<{ key: keyof PortfolioColors; label: string }[]>(() => [
  { key: 'background', label: t('webui.settings.portfolio.background') },
  { key: 'text', label: t('webui.common.text') },
  { key: 'accent', label: t('webui.settings.portfolio.accent') },
])
const PRESET_GROUPS = computed(() => [
  {
    tone: 'light',
    label: t('webui.settings.portfolio.tone_light'),
    presets: BACKGROUND_PRESETS.filter((preset) => preset.tone === 'light'),
  },
  {
    tone: 'dark',
    label: t('webui.settings.portfolio.tone_dark'),
    presets: BACKGROUND_PRESETS.filter((preset) => preset.tone === 'dark'),
  },
])

const queryClient = useQueryClient()
const router = useRouter()
const { active } = useLayout()

useSettingHighlight()

const query = useQuery({
  queryKey: keys.settings('portfolio'),
  queryFn: fetchPortfolioSettings,
  staleTime: 60_000,
})
const collections = useSelfCollections()

const draft = ref<Draft | null>(null)
const curating = ref(false)
const pickingGalleries = ref(false)
const pickingCover = ref(false)
const previewOpen = ref(false)
const cvCustom = ref(false)
const cvLabelInput = ref<HTMLInputElement | null>(null)
const copied = ref(false)
const saved = ref(false)
const leaveTarget = ref<string | null>(null)
let leaving = false
let savedTimer: ReturnType<typeof setTimeout> | undefined

function toDraft(settings: PortfolioSettings): Draft {
  const copy: Partial<PortfolioSettings> = JSON.parse(JSON.stringify(settings))
  delete copy.colors
  return {
    ...(copy as Draft),
    title: settings.title ?? '',
    tagline: settings.tagline ?? '',
    statement: settings.statement ?? '',
    cv: settings.cv ?? '',
    cv_label: settings.cv_label ?? '',
  }
}

function emptyToNull(value: Draft): Draft {
  return {
    ...value,
    title: value.title || null,
    tagline: value.tagline || null,
    statement: value.statement?.trim() ? value.statement : null,
    cv: value.cv?.trim() ? value.cv : null,
    cv_label: value.cv_label?.trim() || null,
  }
}

function comparable(value: Draft): string {
  return JSON.stringify(emptyToNull(value))
}

const data = computed(() => query.data.value)
const cvButton = computed(() => draft.value?.cv_label?.trim() || CV_LABEL_TEXT.value.CV)
const cvChoice = computed(() => {
  const label = draft.value?.cv_label?.trim() ?? ''
  if (cvCustom.value) {
    return 'custom'
  }
  if (!label) {
    return 'CV'
  }
  return CV_LABELS.includes(label) ? label : 'custom'
})

async function pickCvLabel(choice: string) {
  if (!draft.value) {
    return
  }
  if (choice === 'custom') {
    cvCustom.value = true
    await nextTick()
    cvLabelInput.value?.focus()
    return
  }
  cvCustom.value = false
  draft.value.cv_label = choice === 'CV' ? '' : choice
}
const dirty = computed(
  () => !!draft.value && !!data.value && comparable(draft.value) !== comparable(toDraft(data.value.settings)),
)

watch(
  data,
  (value) => {
    if (value && (!draft.value || !dirty.value)) {
      draft.value = toDraft(value.settings)
    }
  },
  { immediate: true },
)

const save = useMutation({
  mutationFn: (input: Draft) => updatePortfolioSettings(emptyToNull(input)),
  onSuccess: (response: PortfolioSettingsResponse) => {
    queryClient.setQueryData(keys.settings('portfolio'), response)
    queryClient.invalidateQueries({ queryKey: keys.portfolioLink(response.account.username) })
    draft.value = toDraft(response.settings)
    cvCustom.value = false
    saved.value = true
    clearTimeout(savedTimer)
    savedTimer = setTimeout(() => {
      saved.value = false
    }, 2500)
  },
})

const customPicked = ref(false)
const selectedPreset = computed(() => {
  if (!draft.value || customPicked.value) {
    return 'custom'
  }
  return matchingPreset(draft.value.theme, draft.value.custom_colors)?.key ?? 'custom'
})

function pickPreset(preset: BackgroundPreset) {
  if (!draft.value) {
    return
  }
  customPicked.value = false
  draft.value.theme = preset.theme
  if (preset.theme === 'custom') {
    draft.value.custom_colors = { ...preset.colors }
  }
}

function pickCustom() {
  if (!draft.value) {
    return
  }
  customPicked.value = true
  draft.value.theme = 'custom'
}

function setHex(key: keyof PortfolioColors, event: Event) {
  const input = event.target as HTMLInputElement
  const raw = `#${input.value.trim().replace(/^#/, '').toLowerCase()}`
  const value = /^#[0-9a-f]{3}$/.test(raw) ? `#${raw[1]}${raw[1]}${raw[2]}${raw[2]}${raw[3]}${raw[3]}` : raw
  if (draft.value && /^#[0-9a-f]{6}$/.test(value)) {
    draft.value.custom_colors[key] = value
  }
  input.value = draft.value?.custom_colors[key] ?? ''
}

const colors = computed<PortfolioColors>(() => {
  const theme = draft.value?.theme ?? 'light'
  return theme === 'custom' && draft.value
    ? draft.value.custom_colors
    : { ...THEME_COLORS[theme === 'dark' ? 'dark' : 'light'] }
})

const preview = useQuery({
  queryKey: computed(() =>
    keys.settingsList(
      'portfolio',
      'preview',
      draft.value?.source ?? '',
      draft.value?.sensitive ?? '',
      (draft.value?.galleries ?? []).join(','),
      draft.value?.cover_status_id ?? '',
    ),
  ),
  queryFn: () =>
    fetchPortfolioPreview({
      source: draft.value?.source ?? 'recent',
      sensitive: draft.value?.sensitive ?? 'hide',
      galleries: draft.value?.galleries ?? [],
      coverStatusId: draft.value?.cover_status_id ?? null,
    }),
  enabled: computed(() => !!draft.value),
  placeholderData: keepPreviousData,
  staleTime: 30_000,
})

const model = computed<PortfolioViewModel | null>(() => {
  if (!draft.value || !data.value) {
    return null
  }
  return {
    account: data.value.account,
    settings: {
      ...emptyToNull(draft.value),
      colors: colors.value,
    },
    galleries: preview.data.value?.galleries ?? [],
    cover: preview.data.value?.cover ?? null,
    urls: {
      portfolio: data.value.url,
      profile: data.value.account.url,
      rss: data.value.rss_url,
      app: window.location.origin,
    },
    galleryId: null,
    posts: preview.data.value?.posts ?? [],
    loading: false,
    done: true,
    interactive: false,
  }
})

const galleryRows = computed(() => {
  const all = collections.data.value ?? []
  return (draft.value?.galleries ?? []).map((id) => {
    const collection = all.find((item) => item.id === id)
    return {
      id,
      title: collection?.title || t('webui.common.untitled'),
      cover: collection ? collectionCover(collection) : null,
    }
  })
})

const coverThumb = computed(() => preview.data.value?.cover?.url ?? null)
const columns = computed({
  get: () => String(draft.value?.columns ?? 3) as '2' | '3' | '4',
  set: (value) => {
    if (draft.value) {
      draft.value.columns = Number(value)
    }
  },
})
const template = computed({
  get: () => draft.value?.template ?? 'gallery',
  set: (value: PortfolioTemplate) => {
    if (draft.value) {
      Object.assign(draft.value, { template: value }, TEMPLATE_DEFAULTS[value])
    }
  },
})

const failure = computed(() => (save.isError.value ? getErrorMessage(save.error.value) : ''))
const barLabel = computed(() => {
  if (failure.value) {
    return failure.value
  }
  if (save.isPending.value) {
    return t('webui.common.saving')
  }
  if (dirty.value) {
    return t('webui.settings.shared.unsaved_changes')
  }
  return saved.value ? t('webui.common.saved_status') : ''
})

function submit() {
  if (draft.value && dirty.value && !save.isPending.value) {
    save.mutate(draft.value)
  }
}

function discard() {
  if (data.value) {
    draft.value = toDraft(data.value.settings)
    cvCustom.value = false
    save.reset()
  }
}

function moveGallery(index: number, offset: number) {
  if (!draft.value) {
    return
  }
  const list = [...draft.value.galleries]
  const target = index + offset
  if (target < 0 || target >= list.length) {
    return
  }
  const [item] = list.splice(index, 1)
  list.splice(target, 0, item)
  draft.value.galleries = list
}

function removeGallery(id: string) {
  if (draft.value) {
    draft.value.galleries = draft.value.galleries.filter((item) => item !== id)
  }
}

function applyGalleries(ids: string[]) {
  if (draft.value) {
    const kept = draft.value.galleries.filter((id) => ids.includes(id))
    draft.value.galleries = [...kept, ...ids.filter((id) => !kept.includes(id))]
  }
  pickingGalleries.value = false
}

function chooseCover(id: string | null) {
  if (draft.value) {
    draft.value.cover_status_id = id
  }
  pickingCover.value = false
}

async function copyLink() {
  if (data.value && (await copyText(data.value.url))) {
    copied.value = true
    setTimeout(() => {
      copied.value = false
    }, 1600)
  }
}

function onCurated() {
  curating.value = false
  queryClient.invalidateQueries({ queryKey: keys.settingsList('portfolio', 'preview') })
}

function onBeforeUnload(event: BeforeUnloadEvent) {
  if (dirty.value) {
    event.preventDefault()
  }
}

function confirmLeave() {
  const target = leaveTarget.value
  leaveTarget.value = null
  if (target) {
    leaving = true
    router.push(target)
  }
}

onBeforeRouteLeave((to) => {
  if (dirty.value && !leaving) {
    leaveTarget.value = to.fullPath
    return false
  }
  return true
})

onMounted(() => window.addEventListener('beforeunload', onBeforeUnload))
onBeforeUnmount(() => {
  window.removeEventListener('beforeunload', onBeforeUnload)
  clearTimeout(savedTimer)
})

const smallChip = 'flex size-9 items-center justify-center rounded-full hover:bg-tile disabled:opacity-30'
</script>

<template>
  <div class="size-full overflow-y-auto">
    <div
      class="mx-auto flex w-full max-w-[1280px] flex-col gap-8 py-6 lg:flex-row lg:items-start lg:gap-10"
      :class="active === 'dock' ? '' : 'px-6 lg:px-10'"
    >
      <div class="flex min-w-0 flex-col gap-8 lg:w-[440px] lg:shrink-0">
        <header class="flex flex-col gap-1.5">
          <RouterLink
            :to="{ name: 'settingsProfile' }"
            data-settings-back
            data-page-back
            class="-ml-1 inline-flex min-h-touch items-center gap-1 self-start text-small font-semibold text-mute hover:text-ink"
          >
            <AppIcon name="chevron-back" :size="16" />
            {{ t('webui.common.profile') }}
          </RouterLink>
          <h1 class="font-display text-display">{{ t('webui.settings.portfolio.title') }}</h1>
          <p class="text-pretty text-mute">{{ t('webui.settings.portfolio.description') }}</p>
        </header>

        <SettingsSkeleton v-if="query.isPending.value" :rows="6" />
        <SettingsLoadError v-else-if="query.isError.value || !data || !draft" @retry="query.refetch()" />

        <template v-else>
          <section class="flex flex-col gap-3">
            <SettingsNotice v-if="!data.available" icon="lock-closed-outline">
              <p>
                {{ t('webui.settings.portfolio.unavailable') }}
              </p>
              <RouterLink :to="{ name: 'settingsPrivacy' }" :class="textButton">
                {{ t('webui.settings.portfolio.privacy_settings') }}
              </RouterLink>
            </SettingsNotice>
            <div class="border-y border-line">
              <SwitchRow
                v-model="draft.active"
                :label="t('webui.settings.portfolio.show_portfolio')"
                :hint="t('webui.settings.portfolio.show_portfolio_hint')"
                :disabled="!data.available"
              />
            </div>
            <div class="flex items-center gap-2 rounded-2xl bg-tile py-2 pr-2 pl-4">
              <span class="min-w-0 flex-1 truncate text-[15px]">{{ data.url.replace(/^https?:\/\//, '') }}</span>
              <button type="button" :class="[textButton, 'px-2']" @click="copyLink">
                {{ copied ? t('webui.common.copied') : t('webui.common.copy') }}
              </button>
              <a
                :href="data.url"
                target="_blank"
                rel="noopener"
                class="inline-flex h-9 items-center rounded-full bg-ink px-4 text-small font-semibold text-bg"
                :class="data.settings.active ? '' : 'pointer-events-none opacity-40'"
                :aria-disabled="data.settings.active ? undefined : 'true'"
              >
                {{ t('webui.common.view') }}
              </a>
            </div>
          </section>

          <section class="flex flex-col gap-3">
            <h3 class="text-small font-semibold text-mute">{{ t('webui.settings.portfolio.template') }}</h3>
            <PortfolioTemplatePicker v-model="template" />
            <p class="text-caption text-pretty text-mute">
              {{ t('webui.settings.portfolio.template_hint') }}
            </p>
          </section>

          <section class="flex flex-col gap-3">
            <h3 class="text-small font-semibold text-mute">{{ t('webui.settings.portfolio.content') }}</h3>
            <ChoiceChips v-model="draft.source" :options="SOURCE_OPTIONS" :label="t('webui.common.show')" />
            <div v-if="draft.source === 'curated'" class="flex min-h-14 items-center justify-between gap-3">
              <span class="flex min-w-0 flex-col gap-0.5">
                <span class="text-[15px]">{{ t('webui.settings.portfolio.curated_posts') }}</span>
                <span class="text-caption text-mute">
                  {{
                    t(
                      'webui.settings.portfolio.curated_count',
                      { count: formatCount(data.items_count) },
                      data.items_count,
                    )
                  }}
                </span>
              </span>
              <button type="button" :class="secondaryButton" @click="curating = true">
                {{ t('webui.settings.portfolio.edit_selection') }}
              </button>
            </div>
            <p v-else class="text-caption text-mute">{{ t('webui.settings.portfolio.recent_hint') }}</p>

            <div class="mt-2 flex flex-col">
              <span class="pb-1 text-[15px]">{{ t('webui.settings.portfolio.galleries') }}</span>
              <ul class="flex flex-col">
                <li
                  v-for="(gallery, index) in galleryRows"
                  :key="gallery.id"
                  class="flex min-h-14 items-center gap-3 border-t border-line"
                >
                  <span class="size-9 shrink-0 overflow-hidden rounded-lg bg-tile">
                    <img v-if="gallery.cover" :src="gallery.cover" alt="" class="size-full object-cover" />
                  </span>
                  <span class="min-w-0 flex-1 truncate">{{ gallery.title }}</span>
                  <span class="flex shrink-0">
                    <button
                      type="button"
                      :aria-label="t('webui.settings.portfolio.move_up', { title: gallery.title })"
                      :class="smallChip"
                      :disabled="index === 0"
                      @click="moveGallery(index, -1)"
                    >
                      <AppIcon name="chevron-down" :size="16" class="rotate-180" />
                    </button>
                    <button
                      type="button"
                      :aria-label="t('webui.settings.portfolio.move_down', { title: gallery.title })"
                      :class="smallChip"
                      :disabled="index === galleryRows.length - 1"
                      @click="moveGallery(index, 1)"
                    >
                      <AppIcon name="chevron-down" :size="16" />
                    </button>
                    <button
                      type="button"
                      :aria-label="t('webui.settings.portfolio.remove_gallery', { title: gallery.title })"
                      :class="[smallChip, 'text-mute']"
                      @click="removeGallery(gallery.id)"
                    >
                      <AppIcon name="close" :size="16" />
                    </button>
                  </span>
                </li>
              </ul>
              <button
                type="button"
                class="flex min-h-touch items-center gap-2 border-t border-line text-small font-semibold text-accent"
                @click="pickingGalleries = true"
              >
                <AppIcon name="add" :size="18" />
                {{
                  galleryRows.length
                    ? t('webui.settings.portfolio.change_collections')
                    : t('webui.settings.portfolio.add_collections')
                }}
              </button>
              <p class="text-caption text-pretty text-mute">
                {{ t('webui.settings.portfolio.galleries_hint') }}
              </p>
            </div>

            <span class="mt-2 text-[15px]">{{ t('webui.settings.portfolio.sensitive_posts') }}</span>
            <ChoiceChips
              v-model="draft.sensitive"
              :options="SENSITIVE_OPTIONS"
              :label="t('webui.settings.portfolio.sensitive_posts')"
            />
          </section>

          <section class="flex flex-col gap-3">
            <h3 class="text-small font-semibold text-mute">{{ t('webui.settings.portfolio.layout') }}</h3>
            <ChoiceChips
              v-model="draft.layout"
              :options="LAYOUT_OPTIONS"
              :label="t('webui.settings.portfolio.layout')"
            />
            <template v-if="draft.layout === 'grid' || draft.layout === 'masonry'">
              <span class="mt-1 text-[15px]">{{ t('webui.settings.shared.columns') }}</span>
              <ChoiceChips v-model="columns" :options="COLUMN_OPTIONS" :label="t('webui.settings.shared.columns')" />
            </template>
            <template v-if="draft.layout === 'grid'">
              <span class="mt-1 text-[15px]">{{ t('webui.settings.portfolio.photo_shape') }}</span>
              <ChoiceChips
                v-model="draft.shape"
                :options="SHAPE_OPTIONS"
                :label="t('webui.settings.portfolio.photo_shape')"
              />
            </template>
            <template v-if="draft.layout !== 'slideshow'">
              <span class="mt-1 text-[15px]">{{ t('webui.settings.shared.spacing') }}</span>
              <ChoiceChips
                v-model="draft.spacing"
                :options="SPACING_OPTIONS"
                :label="t('webui.settings.shared.spacing')"
              />
            </template>
          </section>

          <section class="flex flex-col gap-3">
            <h3 class="text-small font-semibold text-mute">{{ t('webui.settings.shared.look') }}</h3>
            <div
              role="radiogroup"
              :aria-label="t('webui.settings.portfolio.background')"
              class="flex flex-col gap-2.5"
              data-setting="Background"
            >
              <span class="text-[15px]">{{ t('webui.settings.portfolio.background') }}</span>
              <template v-for="group in PRESET_GROUPS" :key="group.tone">
                <span class="text-caption text-mute">{{ group.label }}</span>
                <div class="grid grid-cols-6 gap-x-1.5 gap-y-3">
                  <button
                    v-for="preset in group.presets"
                    :key="preset.key"
                    type="button"
                    role="radio"
                    :aria-checked="selectedPreset === preset.key"
                    class="flex min-w-0 flex-col items-center gap-1.5 text-[11px]"
                    :class="selectedPreset === preset.key ? 'font-semibold text-ink' : 'text-mute hover:text-ink'"
                    :data-portfolio-preset="preset.key"
                    @click="pickPreset(preset)"
                  >
                    <span
                      class="block aspect-square w-full max-w-12 rounded-[14px] shadow-[inset_0_0_0_1px_rgba(0,0,0,0.12)]"
                      :class="selectedPreset === preset.key ? 'ring-2 ring-accent ring-offset-2 ring-offset-bg' : ''"
                      :style="{ backgroundColor: preset.colors.background }"
                    />
                    <span class="max-w-full truncate">{{ PRESET_TEXT[preset.key] ?? preset.label }}</span>
                  </button>
                  <button
                    v-if="group.tone === 'dark'"
                    type="button"
                    role="radio"
                    :aria-checked="selectedPreset === 'custom'"
                    class="flex min-w-0 flex-col items-center gap-1.5 text-[11px]"
                    :class="selectedPreset === 'custom' ? 'font-semibold text-ink' : 'text-mute hover:text-ink'"
                    data-portfolio-preset="custom"
                    @click="pickCustom"
                  >
                    <span
                      class="block aspect-square w-full max-w-12 rounded-[14px] bg-[conic-gradient(#e74c3c,#f1c40f,#2ecc71,#3498db,#9b59b6,#e74c3c)]"
                      :class="selectedPreset === 'custom' ? 'ring-2 ring-accent ring-offset-2 ring-offset-bg' : ''"
                    />
                    <span class="max-w-full truncate">{{ t('webui.settings.portfolio.custom') }}</span>
                  </button>
                </div>
              </template>
            </div>
            <div v-if="draft.theme === 'custom'" class="flex flex-col gap-1 border-t border-line pt-3">
              <div v-for="field in COLOR_FIELDS" :key="field.key" class="flex min-h-12 items-center gap-3">
                <span class="flex-1 text-[15px]">{{ field.label }}</span>
                <input
                  v-model="draft.custom_colors[field.key]"
                  type="color"
                  :aria-label="t('webui.settings.portfolio.color_label', { label: field.label })"
                  class="size-8 shrink-0 cursor-pointer rounded-full border border-line bg-transparent p-0"
                  @input="customPicked = false"
                />
                <input
                  type="text"
                  :value="draft.custom_colors[field.key]"
                  :aria-label="t('webui.settings.portfolio.hex_label', { label: field.label })"
                  maxlength="7"
                  spellcheck="false"
                  autocomplete="off"
                  class="h-10 w-[92px] rounded-[10px] border border-edge bg-transparent px-2.5 font-mono text-small"
                  :data-portfolio-hex="field.key"
                  @change="setHex(field.key, $event)"
                />
              </div>
              <p class="text-caption text-mute">
                {{ t('webui.settings.portfolio.background_hint') }}
              </p>
            </div>
            <span class="mt-1 text-[15px]">{{ t('webui.settings.portfolio.title_font') }}</span>
            <ChoiceChips
              v-model="draft.font"
              :options="FONT_OPTIONS"
              :label="t('webui.settings.portfolio.title_font')"
            />
          </section>

          <section class="flex flex-col gap-4">
            <h3 class="text-small font-semibold text-mute">{{ t('webui.settings.shared.header') }}</h3>
            <FormField
              :label="t('webui.common.title')"
              for="portfolio-title"
              :count="draft.title?.length ?? 0"
              :max="data.limits.title"
            >
              <input
                id="portfolio-title"
                v-model="draft.title"
                type="text"
                :maxlength="data.limits.title"
                :placeholder="data.account.display_name"
                autocomplete="off"
                :class="inputClass"
              />
            </FormField>
            <FormField
              :label="t('webui.settings.portfolio.tagline')"
              for="portfolio-tagline"
              :count="draft.tagline?.length ?? 0"
              :max="data.limits.tagline"
            >
              <textarea
                id="portfolio-tagline"
                v-model="draft.tagline"
                rows="2"
                :maxlength="data.limits.tagline"
                :placeholder="t('webui.settings.portfolio.placeholder_tagline')"
                :class="textareaClass"
              />
            </FormField>
            <FormField
              :label="t('webui.settings.portfolio.artist_statement')"
              for="portfolio-statement"
              :count="draft.statement?.length ?? 0"
              :max="data.limits.statement"
            >
              <textarea
                id="portfolio-statement"
                v-model="draft.statement"
                rows="6"
                :maxlength="data.limits.statement"
                :placeholder="t('webui.settings.portfolio.placeholder_statement')"
                :class="textareaClass"
                aria-describedby="portfolio-statement-hint"
              />
              <p id="portfolio-statement-hint" class="text-caption text-mute">
                {{ t('webui.settings.portfolio.statement_hint') }}
              </p>
            </FormField>
            <FormField
              :label="t('webui.settings.portfolio.cv_label_cv')"
              for="portfolio-cv"
              :count="draft.cv?.length ?? 0"
              :max="data.limits.cv"
            >
              <textarea
                id="portfolio-cv"
                v-model="draft.cv"
                rows="6"
                :maxlength="data.limits.cv"
                :placeholder="t('webui.settings.portfolio.placeholder_cv')"
                :class="textareaClass"
                aria-describedby="portfolio-cv-hint"
              />
              <p id="portfolio-cv-hint" class="text-caption text-mute">
                {{ t('webui.settings.portfolio.cv_hint', { label: cvButton }) }}
              </p>
            </FormField>
            <FormField :label="t('webui.settings.portfolio.button_name')" for="portfolio-cv-label">
              <div
                id="portfolio-cv-label"
                role="radiogroup"
                :aria-label="t('webui.settings.portfolio.button_name')"
                class="flex flex-wrap gap-1.5"
                data-portfolio-cv-label
              >
                <button
                  v-for="option in CV_LABEL_OPTIONS"
                  :key="option.key"
                  type="button"
                  role="radio"
                  :aria-checked="cvChoice === option.key"
                  class="inline-flex h-9 items-center rounded-full px-4 text-[14px] font-semibold"
                  :class="cvChoice === option.key ? 'bg-ink text-bg' : 'bg-tile hover:bg-hover'"
                  @click="pickCvLabel(option.key)"
                >
                  {{ option.label }}
                </button>
              </div>
              <input
                v-if="cvChoice === 'custom'"
                ref="cvLabelInput"
                v-model="draft.cv_label"
                type="text"
                :maxlength="data.limits.cv_label"
                :placeholder="t('webui.settings.portfolio.placeholder_cv_label')"
                :aria-label="t('webui.settings.portfolio.custom_button_name')"
                :class="inputClass"
                data-portfolio-cv-label-input
              />
              <p class="text-caption text-mute">{{ t('webui.settings.portfolio.button_name_hint') }}</p>
            </FormField>
            <div class="flex min-h-14 items-center gap-3">
              <span class="h-10 w-14 shrink-0 overflow-hidden rounded-md bg-tile">
                <img v-if="coverThumb" :src="coverThumb" alt="" class="size-full object-cover" />
              </span>
              <span class="flex min-w-0 flex-1 flex-col gap-0.5">
                <span class="text-[15px]">{{ t('webui.settings.portfolio.cover_photo') }}</span>
                <span class="text-caption text-mute">
                  {{
                    draft.cover_status_id
                      ? t('webui.settings.portfolio.cover_shown')
                      : t('webui.settings.portfolio.cover_default')
                  }}
                </span>
              </span>
              <button type="button" :class="textButton" @click="pickingCover = true">
                {{
                  draft.cover_status_id ? t('webui.settings.portfolio.change') : t('webui.settings.portfolio.choose')
                }}
              </button>
            </div>
            <SettingsSection>
              <SwitchRow v-model="draft.show_avatar" :label="t('webui.settings.portfolio.avatar')" />
              <SwitchRow
                v-model="draft.show_bio"
                :label="t('webui.common.bio')"
                :hint="t('webui.settings.portfolio.bio_hint')"
              />
            </SettingsSection>
          </section>

          <SettingsSection :title="t('webui.settings.portfolio.details_on_posts')">
            <SwitchRow v-model="draft.show_captions" :label="t('webui.settings.shared.captions')" />
            <SwitchRow v-model="draft.show_license" :label="t('webui.settings.portfolio.license')" />
            <SwitchRow v-model="draft.show_location" :label="t('webui.settings.shared.location')" />
            <SwitchRow v-model="draft.show_date" :label="t('webui.settings.portfolio.date_posted')" />
            <SwitchRow v-model="draft.show_link" :label="t('webui.settings.portfolio.link_original')" />
          </SettingsSection>

          <SettingsSection
            :title="t('webui.settings.shared.sharing')"
            :footer="
              data.searchable
                ? t('webui.settings.portfolio.sharing_searchable')
                : t('webui.settings.portfolio.sharing_not_searchable')
            "
          >
            <SwitchRow v-model="draft.show_profile_button" :label="t('webui.settings.portfolio.profile_link')" />
            <SwitchRow v-model="draft.show_website" :label="t('webui.settings.portfolio.website_link')" />
            <SwitchRow
              v-model="draft.rss_enabled"
              :label="t('webui.settings.portfolio.rss_feed')"
              :hint="t('webui.settings.portfolio.rss_feed_hint')"
            />
            <SwitchRow
              v-model="draft.show_rss_button"
              :label="t('webui.settings.portfolio.rss_link')"
              :disabled="!draft.rss_enabled"
            />
          </SettingsSection>

          <div
            class="sticky z-20 flex items-center gap-3 rounded-full border border-line bg-surface py-2 pr-2 pl-5 shadow-dock"
            :class="active === 'dock' ? 'bottom-4' : 'bottom-6'"
          >
            <button type="button" :class="[textButton, 'lg:hidden']" @click="previewOpen = true">
              {{ t('webui.common.preview') }}
            </button>
            <span
              class="min-w-0 flex-1 truncate text-small"
              :class="failure ? 'text-like' : 'text-mute'"
              :role="failure ? 'alert' : 'status'"
            >
              {{ barLabel }}
            </span>
            <button
              v-if="dirty"
              type="button"
              :class="secondaryButton"
              :disabled="save.isPending.value"
              @click="discard"
            >
              {{ t('webui.common.discard') }}
            </button>
            <button type="button" :class="primaryButton" :disabled="!dirty || save.isPending.value" @click="submit">
              {{ save.isPending.value ? t('webui.common.saving') : t('webui.common.save') }}
            </button>
          </div>
        </template>
      </div>

      <div v-if="model" class="hidden min-w-0 flex-1 lg:sticky lg:top-6 lg:block">
        <PortfolioPreview :model="model" :loading="preview.isFetching.value" />
      </div>
    </div>

    <PortfolioCurateModal
      v-if="curating"
      :limit="data?.limits.items ?? 200"
      @close="curating = false"
      @saved="onCurated"
    />
    <PortfolioGalleryModal
      v-if="pickingGalleries && draft"
      :selected="draft.galleries"
      :limit="data?.limits.galleries ?? 10"
      @close="pickingGalleries = false"
      @apply="applyGalleries"
    />
    <PortfolioCoverModal
      v-if="pickingCover && draft"
      :current="draft.cover_status_id"
      @close="pickingCover = false"
      @select="chooseCover"
    />
    <ModalShell
      v-if="previewOpen && model"
      :label="t('webui.common.preview')"
      padding="p-3 sm:p-6"
      panel="w-full max-w-[720px]"
      @close="previewOpen = false"
    >
      <div class="flex max-h-full w-full flex-col overflow-hidden rounded-tile bg-surface">
        <header class="flex h-14 shrink-0 items-center justify-between gap-3 pr-2 pl-5">
          <h2 class="font-display text-title-sm">{{ t('webui.common.preview') }}</h2>
          <IconButton icon="close" :label="t('webui.common.close')" @click="previewOpen = false" />
        </header>
        <div class="min-h-0 overflow-y-auto px-2 pb-2">
          <PortfolioPreview :model="model" :loading="preview.isFetching.value" />
        </div>
      </div>
    </ModalShell>
    <ConfirmModal
      v-if="leaveTarget"
      :title="t('webui.settings.shared.leave_without_saving')"
      :body="t('webui.settings.portfolio.leave_body')"
      :confirm-label="t('webui.common.leave')"
      tone="danger"
      @confirm="confirmLeave"
      @close="leaveTarget = null"
    />
  </div>
</template>
