<script setup lang="ts">
import { computed, ref } from 'vue'
import AdminChoice from '@/components/admin/AdminChoice.vue'
import AppIcon from '@/components/AppIcon.vue'
import BrandMark from '@/components/BrandMark.vue'
import { useBrandColor, useRemoveBrandImage, useUploadBrandImage } from '@/composables/useAdminServer'
import { useSettingsForm } from '@/composables/useSettingsForm'
import { appConfig } from '@/lib/config'
import { getErrorMessage } from '@/lib/http'
import { LANDING_GRADIENT } from '@/lib/landingLayouts'
import type { BrandTile } from '@/types/admin'
import { brandPicture, brandTokens } from '@/utils/admin'
import { BRAND_ACCEPT, BRAND_MAX_BYTES, rasterize } from '@/utils/brandImage'
import { formatBytes } from '@/utils/format'

const TILES: { key: BrandTile; label: string; hint: string; size: string }[] = [
  { key: 'favicon', label: 'Browser tab', hint: 'The small icon, or favicon', size: 'Square, 32 px or bigger' },
  { key: 'app', label: 'App icon', hint: 'On phones and installed apps', size: 'Square, 192 px or bigger' },
  { key: 'link', label: 'Link preview', hint: 'When someone shares your server', size: '1200 by 630 is best' },
  { key: 'email', label: 'Email logo', hint: 'At the top of every email', size: '26 px tall or bigger' },
  {
    key: 'wide',
    label: 'Wide logo',
    hint: 'Instead of the logo and name',
    size: 'Used where it is easy to read',
  },
  { key: 'banner', label: 'Banner', hint: 'Landing page and About page', size: '1500 by 500 or bigger' },
  { key: 'login', label: 'Login page picture', hint: 'On the side or behind the form', size: '600 by 400 or bigger' },
  {
    key: 'avatar',
    label: 'New account picture',
    hint: 'Until someone adds their own',
    size: 'Square, 200 px or bigger',
  },
]

const emit = defineEmits<{ changed: [tile: BrandTile] }>()

const { data, form, showNotice } = useSettingsForm()
const upload = useUploadBrandImage()
const remove = useRemoveBrandImage()
const input = ref<HTMLInputElement | null>(null)
const active = ref<BrandTile | null>(null)
const busy = ref<BrandTile | null>(null)
const failed = ref<{ tile: BrandTile; message: string } | null>(null)

const palette = useBrandColor(() => form.value.branding.color)
const light = computed(() => (palette.data.value ? brandTokens(palette.data.value.levels.buttons.light.page) : {}))
const name = computed(() => form.value.general.name.trim() || 'Pixelfed')
const letter = computed(() => [...name.value][0].toUpperCase())
const banner = computed(() => data.value.brand.images.banner ?? data.value.banner)
const mark = computed(() => ({
  logo: form.value.branding.logo === 'none' ? ('mark' as const) : form.value.branding.logo,
  letter: letter.value,
  picture: brandPicture(data.value.brand, 'logo'),
}))

function custom(tile: BrandTile): string | null {
  return tile === 'banner' ? banner.value : data.value.brand.images[tile]
}

function status(tile: BrandTile): string {
  if (custom(tile)) {
    return 'Custom'
  }
  switch (tile) {
    case 'link':
      return banner.value ? 'Your banner' : 'Pixelfed default'
    case 'wide':
    case 'login':
      return 'Not set'
    case 'banner':
    case 'avatar':
      return 'Pixelfed default'
    default:
      return ['mark', 'color', 'none'].includes(form.value.branding.logo) ? 'Pixelfed logo' : 'From your logo'
  }
}

function open(tile: BrandTile) {
  active.value = tile
  input.value?.click()
}

async function pick(event: Event) {
  const target = event.target as HTMLInputElement
  const file = target.files?.[0]
  const tile = active.value
  target.value = ''
  if (!file || !tile) {
    return
  }
  failed.value = null
  if (file.size > BRAND_MAX_BYTES) {
    failed.value = { tile, message: `That image is ${formatBytes(file.size)}. The limit is 10 MB.` }
    return
  }
  busy.value = tile
  try {
    const result = await upload.mutateAsync({ slot: tile, file: await rasterize(file) })
    showNotice(result.warning ?? `${label(tile)} updated.`)
    emit('changed', tile)
  } catch (err) {
    failed.value = { tile, message: getErrorMessage(err, 'That image could not be saved.') }
  } finally {
    busy.value = null
  }
}

async function reset(tile: BrandTile) {
  failed.value = null
  busy.value = tile
  try {
    await remove.mutateAsync(tile)
    showNotice(`${label(tile)} reset.`)
    emit('changed', tile)
  } catch (err) {
    failed.value = { tile, message: getErrorMessage(err, 'That image could not be reset.') }
  } finally {
    busy.value = null
  }
}

function label(tile: BrandTile): string {
  return TILES.find((item) => item.key === tile)?.label ?? ''
}

const button = 'inline-flex h-10 items-center rounded-full px-4 text-small font-semibold disabled:opacity-40'
</script>

<template>
  <section aria-labelledby="brand-images" class="flex flex-col gap-4 rounded-[28px] bg-tile p-[22px] sm:p-[26px]">
    <div class="flex flex-col gap-1">
      <h2 id="brand-images" class="font-display text-title">Icons and images</h2>
      <p class="text-small text-mute">
        Icons are made from your logo. You can replace any of them. Images save right away.
      </p>
    </div>
    <input
      ref="input"
      type="file"
      :accept="BRAND_ACCEPT"
      class="sr-only"
      tabindex="-1"
      aria-hidden="true"
      @change="pick"
    />
    <ul class="grid grid-cols-1 gap-3 min-[480px]:grid-cols-2 xl:grid-cols-4">
      <li
        v-for="tile in TILES"
        :key="tile.key"
        :data-brand-tile="tile.key"
        class="flex min-w-0 flex-col rounded-[22px] bg-surface p-2"
      >
        <div
          aria-hidden="true"
          class="relative flex h-[136px] items-center justify-center overflow-hidden rounded-[16px] bg-tile text-ink"
          :class="busy === tile.key ? 'opacity-50' : ''"
          :style="light"
        >
          <div
            v-if="tile.key === 'favicon'"
            class="absolute inset-x-4 top-8 bottom-0 rounded-t-xl bg-hover-strong pt-2.5 pl-2.5"
          >
            <span class="flex h-10 w-44 max-w-[85%] items-center gap-2 rounded-t-xl bg-surface px-3 text-small">
              <img v-if="custom('favicon')" :src="custom('favicon') ?? ''" alt="" class="size-[18px]" />
              <BrandMark v-else v-bind="mark" class="size-[18px]" />
              <span class="min-w-0 flex-1 truncate">{{ name }}</span>
              <AppIcon name="close" :size="14" />
            </span>
            <span class="block h-full bg-surface" />
          </div>

          <div
            v-else-if="tile.key === 'app'"
            class="flex size-full flex-col items-center justify-center gap-1.5 text-[11px] font-medium text-white"
            :style="{ background: LANDING_GRADIENT }"
          >
            <img
              v-if="custom('app')"
              :src="custom('app') ?? ''"
              alt=""
              class="size-[60px] rounded-[14px] object-cover"
            />
            <span
              v-else-if="mark.logo === 'own' && mark.picture?.round"
              class="flex size-[60px] overflow-hidden rounded-[14px]"
            >
              <img :src="mark.picture.src" alt="" class="size-full" />
            </span>
            <span v-else class="flex size-[60px] items-center justify-center rounded-[14px] bg-white text-[#111113]">
              <BrandMark v-bind="mark" class="size-11" />
            </span>
            <span class="max-w-24 truncate">{{ name }}</span>
          </div>

          <div
            v-else-if="tile.key === 'link'"
            class="w-[78%] overflow-hidden rounded-[12px] border border-line bg-surface"
          >
            <img
              v-if="custom('link') || banner"
              :src="custom('link') ?? banner ?? ''"
              alt=""
              class="h-[66px] w-full object-cover"
            />
            <span v-else class="block h-[66px]" :style="{ background: LANDING_GRADIENT }" />
            <span class="flex flex-col px-2.5 py-1.5 text-caption">
              <span class="truncate font-semibold">{{ name }}</span>
              <span class="truncate text-mute">{{ appConfig.domain }}</span>
            </span>
          </div>

          <div v-else-if="tile.key === 'email'" class="absolute inset-x-5 top-5 bottom-0 flex flex-col gap-3">
            <span class="flex h-[26px] items-center gap-2">
              <img
                v-if="custom('email')"
                :src="custom('email') ?? ''"
                alt=""
                class="h-[26px] max-w-full object-contain"
              />
              <template v-else>
                <BrandMark v-if="form.branding.logo !== 'none'" v-bind="mark" class="size-[26px]" />
                <span class="truncate font-display text-[17px] leading-6 font-bold">{{ name }}</span>
              </template>
            </span>
            <span class="flex-1 rounded-t-[16px] bg-surface px-4 pt-3.5 font-display text-[15px] font-bold">
              jake liked your photo
            </span>
          </div>

          <template v-else-if="tile.key === 'wide'">
            <img v-if="custom('wide')" :src="custom('wide') ?? ''" alt="" class="max-h-14 max-w-[80%] object-contain" />
            <span
              v-else
              class="flex h-9 w-[76%] items-center justify-center rounded-lg border-[1.5px] border-dashed border-edge text-caption font-semibold text-mute"
            >
              Optional
            </span>
          </template>

          <template v-else-if="tile.key === 'banner'">
            <img v-if="banner" :src="banner" alt="" class="size-full object-cover" />
            <span v-else class="size-full" :style="{ background: LANDING_GRADIENT }" />
          </template>

          <div
            v-else-if="tile.key === 'login'"
            class="relative flex h-[104px] w-[80%] overflow-hidden rounded-[12px] border border-line bg-surface"
          >
            <img
              v-if="custom('login')"
              :src="custom('login') ?? ''"
              alt=""
              class="object-cover"
              :class="form.branding.login_layout === 'behind' ? 'absolute inset-0 size-full' : 'w-1/2'"
            />
            <span class="relative m-auto flex w-[88px] flex-col items-center gap-1.5 rounded-lg bg-surface p-2.5">
              <BrandMark v-bind="mark" class="size-[18px]" />
              <span class="h-2.5 w-full rounded-[3px] bg-hover" />
              <span class="h-2.5 w-full rounded-[3px] bg-hover" />
              <span class="h-3 w-full rounded-full bg-primary" />
            </span>
          </div>

          <img
            v-else
            :src="custom('avatar') ?? '/storage/avatars/default.jpg'"
            alt=""
            class="size-[88px] rounded-full object-cover"
          />
        </div>

        <div class="flex flex-1 flex-col px-2 pt-3 pb-1">
          <span class="text-[15px] font-semibold">{{ tile.label }}</span>
          <span class="text-small text-mute">{{ tile.hint }}</span>
          <AdminChoice
            v-if="tile.key === 'login' && custom('login')"
            v-model="form.branding.login_layout"
            label="Where the picture goes"
            :options="[
              { key: 'side', label: 'Side' },
              { key: 'behind', label: 'Behind' },
            ]"
            class="mt-2.5 !bg-tile"
          />
          <span v-else class="text-small text-mute">{{ tile.size }}</span>
          <span v-if="failed?.tile === tile.key" role="alert" class="mt-1 text-small text-like">
            {{ failed.message }}
          </span>
          <div class="mt-auto flex min-h-10 flex-wrap items-center gap-x-1 gap-y-1 pt-3">
            <span class="flex-1 text-small font-semibold" :class="custom(tile.key) ? '' : 'text-mute'">
              {{ busy === tile.key ? 'Saving' : status(tile.key) }}
            </span>
            <button
              v-if="custom(tile.key)"
              type="button"
              :aria-label="`Reset ${tile.label}`"
              :class="button"
              class="px-3! text-mute hover:text-ink"
              :disabled="busy !== null"
              @click="reset(tile.key)"
            >
              Reset
            </button>
            <button
              type="button"
              :aria-label="`${status(tile.key) === 'Not set' ? 'Add' : 'Replace'} ${tile.label}`"
              :class="button"
              class="bg-tile hover:bg-hover"
              :disabled="busy !== null"
              @click="open(tile.key)"
            >
              {{ status(tile.key) === 'Not set' ? 'Add' : 'Replace' }}
            </button>
          </div>
        </div>
      </li>
    </ul>
  </section>
</template>
