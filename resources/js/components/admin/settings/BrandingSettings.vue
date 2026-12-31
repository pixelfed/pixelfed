<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import BrandCloud from '@/components/admin/branding/BrandCloud.vue'
import BrandImages from '@/components/admin/branding/BrandImages.vue'
import BrandPreview from '@/components/admin/branding/BrandPreview.vue'
import LogoDialog from '@/components/admin/branding/LogoDialog.vue'
import BrandMark from '@/components/BrandMark.vue'
import { useBrandColor, useRemoveBrandImage, useUploadBrandImage } from '@/composables/useAdminServer'
import { useSettingsForm } from '@/composables/useSettingsForm'
import type { BrandLogoStyle } from '@/lib/brand'
import { getErrorMessage } from '@/lib/http'
import type { BrandLevel, BrandTile } from '@/types/admin'
import { brandPicture, brandTokens } from '@/utils/admin'
import { BRAND_ACCEPT, drawIcon } from '@/utils/brandImage'
import { colorInput, inputClass, textButton } from '@/utils/form'

const BLACK = '#111113'
const SWATCHES = [
  { value: BLACK, label: 'Black' },
  { value: '#1f6b45', label: 'Green' },
  { value: '#0b6e99', label: 'Teal' },
  { value: '#3b4cca', label: 'Blue' },
  { value: '#7a3eb1', label: 'Purple' },
  { value: '#b8236b', label: 'Pink' },
  { value: '#c2352b', label: 'Red' },
  { value: '#e8751a', label: 'Orange' },
  { value: '#ffc700', label: 'Yellow' },
]
const LOGOS: { key: BrandLogoStyle; label: string }[] = [
  { key: 'mark', label: 'Pixelfed' },
  { key: 'color', label: 'Full color' },
  { key: 'tint', label: 'Your color' },
  { key: 'letter', label: 'Letter' },
  { key: 'own', label: 'Your own' },
  { key: 'none', label: 'Name only' },
]
const LEVELS: { key: BrandLevel; label: string; hint: string }[] = [
  { key: 'buttons', label: 'Buttons', hint: 'Buttons, links and badges' },
  { key: 'panels', label: 'Buttons and panels', hint: 'Plus a light tint on backgrounds' },
  { key: 'full', label: 'Everything', hint: 'Plus a solid header and sidebar' },
]

const { data, form, showNotice } = useSettingsForm()
const upload = useUploadBrandImage()
const remove = useRemoveBrandImage()

const look = computed(() => form.value.branding)
const typed = ref(look.value.color.toUpperCase())
const view = ref<'out' | 'in' | 'login'>('out')
const input = ref<HTMLInputElement | null>(null)
const slotName = ref<'logo' | 'logo_dark'>('logo')
const file = ref<File | null>(null)
const error = ref('')

const palette = useBrandColor(() => look.value.color)
const colors = computed(() => palette.data.value ?? null)
const images = computed(() => data.value.brand.images)
const banner = computed(() => images.value.banner ?? data.value.banner)
const name = computed(() => form.value.general.name.trim() || 'Pixelfed')
const letter = computed(() => [...name.value][0].toUpperCase())
const typedWrong = computed(() => !/^#?[0-9a-f]{6}$/i.test(typed.value.trim()))
const light = computed(() => (colors.value ? brandTokens(colors.value.levels.buttons.light.page) : {}))
const picture = computed(() => brandPicture(data.value.brand, 'logo'))
const darkPicture = computed(() => brandPicture(data.value.brand, 'logo_dark') ?? picture.value)
const note = computed(() => {
  if (!colors.value) {
    return ''
  }
  if (colors.value.red) {
    return 'Close to the red used for delete buttons'
  }
  if (colors.value.outlined) {
    return 'Buttons get a thin outline so they stand out'
  }
  return `${colors.value.text === 'light' ? 'White' : 'Black'} text is easy to read on this`
})

watch(
  () => look.value.color,
  (color) => {
    if (color !== toHex(typed.value)) {
      typed.value = color.toUpperCase()
    }
  },
)

watch(
  () => (data.value.brand.icon_stale ? data.value.brand.icon_key : null),
  (key) => {
    if (key) {
      void makeIcons()
    }
  },
  { immediate: true },
)

function toHex(value: string): string {
  return `#${value.trim().replace('#', '').toLowerCase()}`
}

function type() {
  if (!typedWrong.value) {
    look.value.color = toHex(typed.value)
  }
}

function choose(logo: BrandLogoStyle) {
  if (logo === 'own' && !images.value.logo) {
    browse('logo')
    return
  }
  look.value.logo = logo
}

function browse(slot: 'logo' | 'logo_dark') {
  slotName.value = slot
  input.value?.click()
}

function pick(event: Event) {
  const target = event.target as HTMLInputElement
  file.value = target.files?.[0] ?? null
  target.value = ''
}

function saved() {
  file.value = null
  if (slotName.value === 'logo') {
    look.value.logo = 'own'
    showNotice(data.value.branding.logo === 'own' ? 'Logo updated.' : 'Logo added. Save to start using it.')
  } else {
    showNotice('Dark mode logo updated.')
  }
}

async function dropDark() {
  error.value = ''
  try {
    await remove.mutateAsync('logo_dark')
    showNotice('Dark mode logo removed.')
  } catch (err) {
    error.value = getErrorMessage(err, 'The logo could not be removed.')
  }
}

async function makeIcons() {
  const { icon_key: key, page } = data.value.brand
  const { logo, color } = data.value.branding
  if (!key || (logo !== 'tint' && logo !== 'letter')) {
    return
  }
  try {
    const { data: result } = await palette.refetch()
    const tones = result?.color === color ? result.levels.buttons : null
    if (!tones) {
      return
    }
    for (const [slot, tone] of [
      ['icon_dark', tones.dark.page],
      ['icon', tones.light.page],
    ] as const) {
      await upload.mutateAsync({
        slot,
        file: await drawIcon(logo, page.letter, tone.primary, tone['on-primary']),
        key,
      })
    }
  } catch (err) {
    error.value = getErrorMessage(err, 'The icons could not be made from your logo.')
  }
}

function show(tile: BrandTile) {
  if (tile === 'login') {
    view.value = 'login'
  } else if (tile === 'wide' || tile === 'banner') {
    view.value = 'out'
  }
}

const card = 'flex flex-col gap-4 rounded-[28px] bg-tile p-[22px] sm:p-[26px]'
</script>

<template>
  <div class="flex flex-col gap-5">
    <div class="grid items-start gap-5 xl:grid-cols-[minmax(0,1.1fr)_minmax(0,1fr)]">
      <div class="flex min-w-0 flex-col gap-5">
        <section aria-labelledby="brand-name" :class="card" class="@container">
          <h2 id="brand-name" class="font-display text-title">Name and logo</h2>
          <div class="flex flex-col gap-1.5">
            <label for="st-name" class="text-small font-semibold text-mute">Server name</label>
            <input
              id="st-name"
              v-model="form.general.name"
              type="text"
              maxlength="50"
              :class="inputClass"
              class="bg-surface font-semibold"
            />
            <span class="text-small text-mute">
              Replaces Pixelfed in the header, login page, emails and installed app
            </span>
          </div>

          <div role="radiogroup" aria-label="Logo" class="grid grid-cols-3 gap-2.5 @[480px]:grid-cols-6">
            <button
              v-for="option in LOGOS"
              :key="option.key"
              type="button"
              role="radio"
              :aria-checked="look.logo === option.key"
              :data-brand-logo="option.key"
              class="flex min-w-0 flex-col items-center gap-3 rounded-[18px] bg-white px-1 pt-3.5 pb-3 text-caption font-semibold text-[#111113]"
              :class="
                look.logo === option.key
                  ? 'ring-[2.5px] ring-ink ring-offset-2 ring-offset-tile'
                  : 'hover:ring-2 hover:ring-edge'
              "
              @click="choose(option.key)"
            >
              <span class="flex size-11 items-center justify-center" :style="light">
                <span v-if="option.key === 'none'" class="font-display text-[22px] font-bold">Aa</span>
                <span
                  v-else-if="option.key === 'own' && !picture"
                  class="flex size-11 items-center justify-center rounded-[12px] border-[1.5px] border-dashed border-[#86868b] text-[22px] leading-none font-normal"
                >
                  +
                </span>
                <BrandMark v-else :logo="option.key" :letter="letter" :picture="picture" class="size-11" />
              </span>
              <span class="max-w-full truncate">{{ option.label }}</span>
            </button>
          </div>

          <input
            ref="input"
            type="file"
            :accept="BRAND_ACCEPT"
            class="sr-only"
            tabindex="-1"
            aria-hidden="true"
            data-brand-logo-input
            @change="pick"
          />
          <div
            v-if="look.logo === 'own' && picture"
            class="flex flex-wrap items-center gap-3 rounded-[18px] bg-surface p-3.5"
          >
            <span class="flex size-[52px] shrink-0 items-center justify-center rounded-[14px] bg-[#f5f5f7]">
              <BrandMark logo="own" :picture="picture" class="size-9" />
            </span>
            <span class="flex size-[52px] shrink-0 items-center justify-center rounded-[14px] bg-[#0b0b0c]">
              <BrandMark logo="own" :picture="darkPicture" class="size-9" />
            </span>
            <span class="min-w-[150px] flex-1 text-small text-mute">
              {{ images.logo_dark ? 'Dark mode has its own logo.' : 'A second logo for dark mode is optional.' }}
              <button type="button" :class="textButton" class="min-h-0!" @click="browse('logo_dark')">
                {{ images.logo_dark ? 'Replace it' : 'Add one' }}
              </button>
              <button v-if="images.logo_dark" type="button" :class="textButton" class="ml-3 min-h-0!" @click="dropDark">
                Remove it
              </button>
            </span>
            <button
              type="button"
              class="h-touch rounded-full bg-tile px-4 text-small font-semibold hover:bg-hover"
              @click="browse('logo')"
            >
              Replace
            </button>
          </div>
          <p v-if="error" role="alert" class="text-small text-like">{{ error }}</p>
        </section>

        <section aria-labelledby="brand-color" :class="card">
          <h2 id="brand-color" class="font-display text-title">Color</h2>
          <div role="radiogroup" aria-label="Color" class="flex flex-wrap gap-2.5">
            <button
              v-for="swatch in SWATCHES"
              :key="swatch.value"
              type="button"
              role="radio"
              :aria-checked="look.color === swatch.value"
              :aria-label="swatch.label"
              class="flex size-touch items-center justify-center rounded-full border-[2.5px]"
              :class="look.color === swatch.value ? 'border-ink' : 'border-transparent hover:border-edge'"
              @click="look.color = swatch.value"
            >
              <span class="size-[34px] rounded-full ring-1 ring-edge" :style="{ background: swatch.value }" />
            </button>
          </div>
          <div class="flex flex-wrap items-center gap-3 rounded-[28px] bg-surface py-2 pr-2.5 pl-2">
            <input
              v-model="look.color"
              type="color"
              aria-label="Pick any color"
              :class="colorInput"
              class="size-touch"
            />
            <input
              v-model="typed"
              type="text"
              aria-label="Color code"
              maxlength="7"
              spellcheck="false"
              :aria-invalid="typedWrong"
              class="h-touch w-24 bg-transparent font-semibold uppercase outline-none aria-[invalid=true]:text-like"
              @input="type"
            />
            <span
              class="min-w-[140px] flex-1 text-right text-small max-sm:text-left"
              :class="colors?.red ? 'text-like' : 'text-mute'"
            >
              {{ typedWrong ? 'Use a color code like #1F6B45' : note }}
            </span>
            <span
              aria-hidden="true"
              class="inline-flex h-10 items-center rounded-full border-[1.5px] border-primary-edge bg-primary px-4 text-small font-semibold text-on-primary"
              :style="light"
            >
              Follow
            </span>
          </div>
        </section>

        <section aria-labelledby="brand-level" :class="card">
          <h2 id="brand-level" class="font-display text-title">Where the color shows</h2>
          <div role="radiogroup" aria-labelledby="brand-level" class="grid gap-2.5 sm:grid-cols-3">
            <button
              v-for="level in LEVELS"
              :key="level.key"
              type="button"
              role="radio"
              :aria-checked="look.level === level.key"
              :data-brand-level="level.key"
              class="flex min-w-0 gap-3 rounded-[20px] border-2 bg-surface p-2 text-left max-sm:items-center sm:flex-col"
              :class="look.level === level.key ? 'border-ink' : 'border-transparent hover:border-edge'"
              @click="look.level = level.key"
            >
              <span
                v-if="colors"
                aria-hidden="true"
                class="flex h-20 overflow-hidden rounded-[12px] border border-line bg-bg max-sm:w-28 max-sm:shrink-0"
                :style="brandTokens(colors.levels[level.key].light.page)"
              >
                <span
                  class="w-5 shrink-0 border-r border-line bg-bg"
                  :style="
                    colors.levels[level.key].light.bar ? brandTokens(colors.levels[level.key].light.bar ?? {}) : {}
                  "
                />
                <span class="flex flex-1 flex-col gap-1.5 p-2.5">
                  <span class="flex-1 rounded-[5px] bg-tile" />
                  <span class="h-3.5 w-10 rounded-full bg-primary" />
                </span>
              </span>
              <span v-else aria-hidden="true" class="h-20 rounded-[12px] bg-tile max-sm:w-28" />
              <span class="flex flex-col px-1.5 pb-1.5">
                <span class="text-label">{{ level.label }}</span>
                <span class="text-small text-mute">{{ level.hint }}</span>
              </span>
            </button>
          </div>
        </section>
      </div>

      <BrandPreview
        v-if="colors"
        v-model:view="view"
        :look="look"
        :colors="colors"
        :name="name"
        :letter="letter"
        :saved="data.brand"
        :banner="banner"
        class="min-w-0 xl:sticky xl:top-28"
      />
      <p v-else-if="palette.isError.value" class="rounded-[28px] bg-tile p-6 text-body">
        The preview didn't load.
        <button type="button" :class="textButton" @click="palette.refetch()">Try again</button>
      </p>
    </div>

    <BrandImages @changed="show" />
    <BrandCloud v-if="data.brand.cloud.ready" />

    <LogoDialog
      v-if="file"
      :file="file"
      :slot-name="slotName"
      :color="look.color"
      :name="name"
      @saved="saved"
      @close="file = null"
    />
  </div>
</template>
