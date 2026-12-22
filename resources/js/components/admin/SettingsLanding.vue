<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import FormField from '@/components/FormField.vue'
import AdminChoice from '@/components/admin/AdminChoice.vue'
import AdminSwitchRow from '@/components/admin/AdminSwitchRow.vue'
import LandingCreatorsModal from '@/components/admin/LandingCreatorsModal.vue'
import LandingLayoutThumb from '@/components/admin/LandingLayoutThumb.vue'
import { useLandingQualifying } from '@/composables/useAdminServer'
import {
  GRID_SIZES,
  LANDING_LAYOUTS,
  copyDef,
  layoutDef,
  saveLandingDraft,
  type LandingDraft,
  type LandingLayoutKey,
  type LandingSectionDef,
} from '@/lib/landingLayouts'
import type { LandingCreatorRow, SettingsLanding } from '@/types/admin'
import { formatCount } from '@/utils/format'
import { inputClass, selectClass, textareaClass, textButton } from '@/utils/form'

const props = defineProps<{
  known: LandingCreatorRow[]
  max: number
  mosaicMinimum: number
  likesValid: boolean
  admins: { profile_id: string; username: string; avatar: string | null }[]
  domain: string
  description: string
}>()

const model = defineModel<SettingsLanding>({ required: true })

const LIST_SECTION: Record<LandingLayoutKey, string> = {
  gallery: 'creators',
  server: 'creators',
  feed: 'featured',
  spotlight: 'spotlight',
}

const { t } = useI18n()
const router = useRouter()
const info = ref(new Map<string, LandingCreatorRow>())
const likes = ref(model.value.min_likes)
const editing = ref(false)
const previewing = ref(false)
let likesTimer: ReturnType<typeof setTimeout> | undefined
let draftTimer: ReturnType<typeof setTimeout> | undefined

watch(
  () => props.known,
  (rows) => {
    for (const row of rows) {
      info.value.set(row.id, row)
    }
  },
  { immediate: true },
)

watch(
  () => model.value.min_likes,
  (value) => {
    clearTimeout(likesTimer)
    likesTimer = setTimeout(() => (likes.value = value), 400)
  },
)

const current = computed(() => layoutDef(model.value.layout))
const plainDescription = computed(
  () => new DOMParser().parseFromString(props.description, 'text/html').body.textContent?.trim() ?? '',
)
const config = computed(() => model.value.layouts[model.value.layout])
const popularOn = computed(() => config.value.sections.popular === true)
const qualifying = useLandingQualifying(likes, () => popularOn.value && props.likesValid)
const previewHref = computed(() => router.resolve({ name: 'adminLandingPreview' }).href)
const picked = computed(() =>
  model.value.creators.flatMap((id) => {
    const row = info.value.get(id)
    return row ? [row] : []
  }),
)

const grid = computed({
  get: () => Number(model.value.layouts.server.options.grid ?? 9),
  set: (value: number) => (model.value.layouts.server.options.grid = value),
})
const runBy = computed({
  get: () => String(model.value.layouts.server.options.run_by ?? ''),
  set: (value: string) => (model.value.layouts.server.options.run_by = value || null),
})
const openOn = computed<'popular' | 'featured'>({
  get: () => (model.value.layouts.feed.options.open_on === 'featured' ? 'featured' : 'popular'),
  set: (value) => (model.value.layouts.feed.options.open_on = value),
})
const who = computed<'rotate' | 'first'>({
  get: () => (model.value.layouts.spotlight.options.who === 'first' ? 'first' : 'rotate'),
  set: (value) => (model.value.layouts.spotlight.options.who = value),
})

const qualifyingText = computed(() => {
  const count = qualifying.data.value?.count
  if (count === undefined || !props.likesValid) {
    return t('webui.admin.settings_landing.qualifying_none')
  }
  return model.value.layout === 'gallery' && count < props.mosaicMinimum
    ? t(
        'webui.admin.settings_landing.qualifying_mosaic',
        { count: formatCount(count), minimum: props.mosaicMinimum },
        count,
      )
    : t('webui.admin.settings_landing.qualifying', { count: formatCount(count) }, count)
})

const whoHint = computed(() =>
  who.value === 'first'
    ? t('webui.admin.settings_landing.who_hint_first')
    : t('webui.admin.settings_landing.who_hint_rotate'),
)

function isOn(key: string): boolean {
  return config.value.sections[key] === true
}

function setOn(key: string, value: boolean) {
  config.value.sections[key] = value
}

function hasOptions(section: LandingSectionDef): boolean {
  const layout = model.value.layout
  return (
    !!section.title ||
    section.key === 'popular' ||
    section.key === LIST_SECTION[layout] ||
    (layout === 'server' && section.key === 'run_by') ||
    (layout === 'feed' && section.key === 'featured') ||
    (layout === 'spotlight' && section.key === 'why')
  )
}

function field(key: string) {
  const def = copyDef(model.value.layout, key)
  return {
    id: `st-landing-${model.value.layout}-${key.replaceAll('_', '-')}`,
    label: def?.label ?? key,
    max: def?.max ?? 60,
    placeholder: def?.fallback(props.domain, plainDescription.value) ?? '',
  }
}

function draft(): LandingDraft {
  return JSON.parse(
    JSON.stringify({
      layout: model.value.layout,
      layouts: model.value.layouts,
      min_likes: model.value.min_likes,
      creators: model.value.creators,
    }),
  ) as LandingDraft
}

function openPreview() {
  saveLandingDraft(draft())
  previewing.value = true
}

watch(
  model,
  () => {
    if (!previewing.value || !props.likesValid) {
      return
    }
    clearTimeout(draftTimer)
    draftTimer = setTimeout(() => saveLandingDraft(draft()), 300)
  },
  { deep: true },
)

onBeforeUnmount(() => {
  clearTimeout(likesTimer)
  clearTimeout(draftTimer)
})

async function onLayoutKey(event: KeyboardEvent, index: number) {
  const step =
    event.key === 'ArrowRight' || event.key === 'ArrowDown'
      ? 1
      : event.key === 'ArrowLeft' || event.key === 'ArrowUp'
        ? -1
        : 0
  if (!step) {
    return
  }
  event.preventDefault()
  const next = LANDING_LAYOUTS[(index + step + LANDING_LAYOUTS.length) % LANDING_LAYOUTS.length]
  model.value.layout = next.key
  await nextTick()
  document.querySelector<HTMLElement>(`[data-landing-layout-option="${next.key}"]`)?.focus()
}

function onFound(row: LandingCreatorRow) {
  info.value.set(row.id, row)
}
</script>

<template>
  <div class="flex flex-col gap-3">
    <div class="flex flex-wrap items-center justify-between gap-x-3">
      <h3 id="st-landing-layout" class="text-body-lg font-semibold">{{ t('webui.admin.settings_landing.layout') }}</h3>
      <a
        :href="previewHref"
        target="pf-landing-preview"
        data-landing-preview-link
        :class="textButton"
        class="gap-1.5 text-[15px]"
        @click="openPreview"
      >
        {{ t('webui.admin.settings_landing.preview', { layout: current.label }) }}
        <AppIcon name="open-outline" :size="16" />
      </a>
    </div>
    <div role="radiogroup" aria-labelledby="st-landing-layout" class="grid grid-cols-2 gap-2.5 md:grid-cols-4">
      <button
        v-for="(layout, index) in LANDING_LAYOUTS"
        :key="layout.key"
        type="button"
        role="radio"
        :aria-checked="model.layout === layout.key"
        :tabindex="model.layout === layout.key ? 0 : -1"
        :data-landing-layout-option="layout.key"
        class="flex min-w-0 flex-col gap-2.5 rounded-2xl border-2 bg-surface p-2.5 text-left"
        :class="model.layout === layout.key ? 'border-ink' : 'border-transparent hover:border-line'"
        @click="model.layout = layout.key"
        @keydown="onLayoutKey($event, index)"
      >
        <LandingLayoutThumb :layout="layout.key" />
        <span class="flex flex-col gap-0.5 px-1 pb-1">
          <span class="flex items-center justify-between gap-1 text-[15px] font-semibold">
            {{ layout.label }}
            <AppIcon v-if="model.layout === layout.key" name="checkmark-circle" :size="18" />
          </span>
          <span class="text-caption text-mute">{{ layout.hint }}</span>
        </span>
      </button>
    </div>
  </div>

  <div class="flex flex-col gap-3.5 border-t border-line pt-4">
    <div class="flex flex-col">
      <h3 class="text-body-lg font-semibold">{{ t('webui.common.text') }}</h3>
      <span class="text-small text-mute">{{ t('webui.admin.settings_landing.text_hint') }}</span>
    </div>
    <FormField
      :label="field('headline').label"
      :for="field('headline').id"
      :count="config.copy.headline?.length ?? 0"
      :max="field('headline').max"
    >
      <input
        :id="field('headline').id"
        v-model="config.copy.headline"
        type="text"
        :maxlength="field('headline').max"
        :placeholder="field('headline').placeholder"
        :class="inputClass"
        class="bg-surface"
      />
    </FormField>
    <FormField
      :label="field('tagline').label"
      :for="field('tagline').id"
      :count="config.copy.tagline?.length ?? 0"
      :max="field('tagline').max"
    >
      <textarea
        :id="field('tagline').id"
        v-model="config.copy.tagline"
        rows="2"
        :maxlength="field('tagline').max"
        :placeholder="field('tagline').placeholder"
        :class="textareaClass"
        class="bg-surface"
      />
    </FormField>
    <p v-if="model.layout !== 'spotlight'" class="-mt-1.5 text-small text-mute">
      {{ t('webui.admin.settings_landing.description_hint') }}
    </p>
  </div>

  <div class="flex flex-col border-t border-line pt-4">
    <h3 class="pb-1 text-body-lg font-semibold">{{ t('webui.admin.settings_landing.sections') }}</h3>
    <div v-for="section in current.sections" :key="`${model.layout}-${section.key}`" class="flex flex-col">
      <AdminSwitchRow
        :model-value="isOn(section.key)"
        :label="section.label"
        :hint="section.hint"
        @update:model-value="setOn(section.key, $event)"
      />
      <div
        v-if="isOn(section.key) && hasOptions(section)"
        :data-landing-options="section.key"
        class="mb-3 flex flex-col gap-3.5 border-l-2 border-line pl-4"
      >
        <FormField v-if="section.title" :label="field(section.title).label" :for="field(section.title).id">
          <input
            :id="field(section.title).id"
            v-model="config.copy[section.title]"
            type="text"
            :maxlength="field(section.title).max"
            :placeholder="field(section.title).placeholder"
            :class="inputClass"
            class="bg-surface"
          />
        </FormField>

        <template v-if="section.key === 'popular'">
          <div class="flex items-center gap-3.5">
            <label for="st-min-likes" class="flex min-w-0 flex-1 flex-col">
              <span class="font-semibold">{{ t('webui.admin.settings_landing.minimum_likes') }}</span>
              <span class="text-small text-mute" aria-live="polite">{{ qualifyingText }}</span>
            </label>
            <input
              id="st-min-likes"
              v-model.number="model.min_likes"
              type="number"
              min="0"
              max="100000"
              inputmode="numeric"
              class="h-11 w-[96px] shrink-0 rounded-xl border border-edge bg-surface px-3 text-right text-[15px] tabular-nums"
              :aria-invalid="!likesValid"
            />
          </div>
          <div v-if="model.layout === 'server'" class="flex flex-wrap items-center justify-between gap-3">
            <span id="st-landing-grid" class="font-semibold">{{ t('webui.admin.settings_landing.grid_size') }}</span>
            <AdminChoice
              v-model="grid"
              :label="t('webui.admin.settings_landing.grid_size')"
              :options="GRID_SIZES.map((size) => ({ key: size, label: String(size) }))"
            />
          </div>
        </template>

        <div v-if="section.key === LIST_SECTION[model.layout]" class="flex items-center gap-3">
          <span v-if="picked.length" class="flex shrink-0 -space-x-2">
            <Avatar
              v-for="row in picked.slice(0, 4)"
              :key="row.id"
              :src="row.avatar"
              :name="row.username"
              :size="32"
              class="ring-2 ring-tile"
            />
          </span>
          <span class="flex min-w-0 flex-1 flex-col">
            <span class="font-semibold tabular-nums" data-landing-creator-count>
              {{ t('webui.admin.settings_landing.picked', { count: model.creators.length, max }) }}
            </span>
            <span class="text-small text-mute">{{ t('webui.admin.settings_landing.shared') }}</span>
          </span>
          <button type="button" :class="textButton" class="text-[15px]" @click="editing = true">
            {{ t('webui.admin.settings_landing.edit_list') }}
          </button>
        </div>

        <FormField
          v-if="model.layout === 'server' && section.key === 'run_by'"
          :label="t('webui.common.account')"
          for="st-landing-run-by"
        >
          <select id="st-landing-run-by" v-model="runBy" :class="selectClass" class="bg-surface">
            <option v-if="!admins.length" value="">{{ t('webui.admin.settings_landing.no_admins') }}</option>
            <option v-for="admin in admins" :key="admin.profile_id" :value="admin.profile_id">
              @{{ admin.username }}
            </option>
          </select>
        </FormField>

        <div
          v-if="model.layout === 'feed' && section.key === 'featured' && isOn('popular')"
          class="flex flex-wrap items-center justify-between gap-3"
        >
          <span class="font-semibold">{{ t('webui.admin.settings_landing.open_on') }}</span>
          <AdminChoice
            v-model="openOn"
            :label="t('webui.admin.settings_landing.open_on')"
            :options="[
              { key: 'popular', label: t('webui.common.popular') },
              { key: 'featured', label: t('webui.admin.settings_landing.featured') },
            ]"
          />
        </div>

        <div v-if="model.layout === 'spotlight' && section.key === 'spotlight'" class="flex flex-col gap-2">
          <div class="flex flex-wrap items-center justify-between gap-3">
            <span class="font-semibold">{{ t('webui.admin.settings_landing.who') }}</span>
            <AdminChoice
              v-model="who"
              :label="t('webui.admin.settings_landing.who_label')"
              :options="[
                { key: 'rotate', label: t('webui.admin.settings_landing.who_rotate') },
                { key: 'first', label: t('webui.admin.settings_landing.who_first') },
              ]"
            />
          </div>
          <span class="text-small text-mute">{{ whoHint }}</span>
        </div>

        <template v-if="model.layout === 'spotlight' && section.key === 'why'">
          <div v-for="card in 3" :key="card" class="grid gap-2.5 sm:grid-cols-[minmax(0,2fr)_minmax(0,3fr)]">
            <FormField :label="field(`why_${card}_title`).label" :for="field(`why_${card}_title`).id">
              <input
                :id="field(`why_${card}_title`).id"
                v-model="config.copy[`why_${card}_title`]"
                type="text"
                :maxlength="field(`why_${card}_title`).max"
                :placeholder="field(`why_${card}_title`).placeholder"
                :class="inputClass"
                class="bg-surface"
              />
            </FormField>
            <FormField :label="field(`why_${card}_text`).label" :for="field(`why_${card}_text`).id">
              <input
                :id="field(`why_${card}_text`).id"
                v-model="config.copy[`why_${card}_text`]"
                type="text"
                :maxlength="field(`why_${card}_text`).max"
                :placeholder="field(`why_${card}_text`).placeholder"
                :class="inputClass"
                class="bg-surface"
              />
            </FormField>
          </div>
        </template>
      </div>
    </div>
    <p class="pt-3 text-small text-mute">
      {{ t('webui.admin.settings_landing.footer') }}
    </p>
  </div>

  <LandingCreatorsModal
    v-if="editing"
    v-model="model.creators"
    :info="info"
    :max="max"
    @found="onFound"
    @close="editing = false"
  />
</template>
