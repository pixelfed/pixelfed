<script setup lang="ts">
import { computed, ref } from 'vue'
import AdminChoice from '@/components/admin/AdminChoice.vue'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'
import BrandMark from '@/components/BrandMark.vue'
import type { BrandPicture } from '@/lib/brand'
import { LANDING_GRADIENT } from '@/lib/landingLayouts'
import type { AdminBrand, BrandColorPreview, SettingsBranding } from '@/types/admin'
import { brandPicture, brandTokens } from '@/utils/admin'
import { readsOn } from '@/utils/brandImage'
import type { IconName } from '@/utils/ionicons'

const NAV: IconName[] = ['home', 'search-outline', 'paper-plane-outline', 'notifications-outline']

const props = defineProps<{
  look: SettingsBranding
  colors: BrandColorPreview
  name: string
  letter: string
  saved: AdminBrand
  banner: string | null
}>()

const view = defineModel<'out' | 'in' | 'login'>('view', { required: true })
const scheme = ref<'light' | 'dark'>('light')

const palette = computed(() => props.colors.levels[props.look.level][scheme.value])
const page = computed(() => brandTokens(palette.value.page))
const bar = computed(() => (palette.value.bar ? brandTokens(palette.value.bar) : {}))
const barDark = computed(() => (palette.value.bar ? palette.value.bar.ink === '#ffffff' : scheme.value === 'dark'))

function picture(dark: boolean): BrandPicture | null {
  return (dark ? brandPicture(props.saved, 'logo_dark') : null) ?? brandPicture(props.saved, 'logo')
}

const images = computed(() => props.saved.images)

function wideOn(background: string): string | null {
  return images.value.wide && readsOn(props.saved.tones, background) ? images.value.wide : null
}
const mark = computed(() => ({ logo: props.look.logo, letter: props.letter }))
const pageMark = computed(() => ({ ...mark.value, picture: picture(scheme.value === 'dark') }))
const barMark = computed(() => ({ ...mark.value, picture: picture(barDark.value) }))
const barWide = computed(() => wideOn((palette.value.bar ?? palette.value.page).bg))
const pageWide = computed(() => wideOn(palette.value.page.bg))
const hasLogo = computed(() => props.look.logo !== 'none')
const side = computed(() => !!images.value.login && props.look.login_layout === 'side')
const behind = computed(() => !!images.value.login && props.look.login_layout === 'behind')

const pill = 'inline-flex h-9 shrink-0 items-center rounded-full px-3.5 text-small font-semibold whitespace-nowrap'
const solid = `${pill} border-[1.5px] border-primary-edge bg-primary text-on-primary`
const barClass = 'border-line bg-bg text-ink'
</script>

<template>
  <div class="flex flex-col gap-3">
    <div class="flex flex-wrap items-center justify-between gap-2">
      <AdminChoice
        v-model="view"
        label="Page to preview"
        :options="[
          { key: 'out', label: 'Signed out' },
          { key: 'in', label: 'Signed in' },
          { key: 'login', label: 'Login page' },
        ]"
        class="!bg-tile"
      />
      <AdminChoice
        v-model="scheme"
        label="Preview theme"
        :options="[
          { key: 'light', label: 'Light' },
          { key: 'dark', label: 'Dark' },
        ]"
        class="!bg-tile"
      />
    </div>

    <div
      aria-hidden="true"
      data-brand-preview
      class="relative flex h-[640px] overflow-hidden rounded-[28px] border border-line bg-bg text-body text-ink"
      :style="page"
    >
      <div v-if="view === 'out'" class="flex min-w-0 flex-1 flex-col">
        <div class="flex min-h-16 items-center gap-2 px-[18px]" :class="barClass" :style="bar">
          <img v-if="barWide" :src="barWide" alt="" class="h-7 max-w-40 object-contain object-left" />
          <span v-else class="flex min-w-0 items-center gap-2.5">
            <BrandMark v-if="hasLogo" v-bind="barMark" class="size-7" />
            <span class="truncate font-display text-[20px] leading-7 font-bold tracking-[-0.03em]">{{ name }}</span>
          </span>
          <span :class="pill" class="ml-auto border-[1.5px] border-ink">Log in</span>
          <span :class="solid" class="max-sm:hidden">Create account</span>
        </div>
        <div class="flex min-h-0 flex-1 flex-col gap-3 p-[18px]">
          <div class="relative" :class="hasLogo ? 'pb-6' : ''">
            <img v-if="banner" :src="banner" alt="" class="h-40 w-full rounded-[20px] object-cover" />
            <div v-else class="h-40 w-full rounded-[20px]" :style="{ background: LANDING_GRADIENT }" />
            <span
              v-if="hasLogo"
              class="absolute bottom-0 left-4 flex size-[68px] items-center justify-center rounded-[20px] bg-bg"
            >
              <BrandMark v-bind="pageMark" class="size-11" />
            </span>
          </div>
          <span class="line-clamp-2 font-display text-[32px] leading-none font-bold tracking-[-0.045em]">
            {{ name }}
          </span>
          <div class="flex gap-1.5">
            <span class="rounded-full bg-tile px-3 py-1.5 text-small">Open to everyone</span>
          </div>
          <div class="grid min-h-0 flex-1 grid-cols-3 gap-1.5">
            <span v-for="n in 3" :key="n" class="flex items-center justify-center rounded-md bg-tile text-mute">
              <AppIcon name="image-outline" :size="26" />
            </span>
          </div>
          <div class="flex items-center gap-2.5 rounded-[18px] bg-tile p-3.5">
            <Avatar :src="images.avatar" name="jake" :size="36" />
            <span class="flex-1 font-semibold">jake</span>
            <span :class="solid">Follow</span>
          </div>
          <span class="flex justify-between text-small text-mute">
            <span>About</span>
            <span>Privacy</span>
            <span class="font-semibold">Powered by Pixelfed</span>
          </span>
        </div>
      </div>

      <template v-else-if="view === 'in'">
        <div
          class="flex w-[68px] shrink-0 flex-col items-center gap-2 border-r py-3.5"
          :class="barClass"
          :style="[bar, palette.bar ? { borderColor: palette.bar.bg } : {}]"
        >
          <span class="flex h-11 items-center">
            <BrandMark v-if="hasLogo" v-bind="barMark" class="size-8" />
            <span v-else class="font-display text-[24px] font-bold">{{ letter }}</span>
          </span>
          <span
            v-for="(icon, index) in NAV"
            :key="icon"
            class="flex size-12 items-center justify-center rounded-[15px]"
            :class="index ? '' : 'bg-tile'"
          >
            <AppIcon :name="icon" :size="24" />
          </span>
          <span class="flex size-12 items-center justify-center rounded-[15px] bg-primary text-on-primary">
            <AppIcon name="camera-outline" :size="24" />
          </span>
        </div>
        <div class="flex min-w-0 flex-1 flex-col gap-3 px-5 py-[18px]">
          <div class="flex gap-1.5">
            <span :class="solid">Following</span>
            <span :class="pill" class="bg-tile">Local</span>
          </div>
          <div class="flex items-center gap-2.5">
            <Avatar :src="images.avatar" name="jake" :size="32" />
            <span class="flex-1 font-semibold">jake</span>
            <span class="text-small font-semibold text-accent">Follow</span>
          </div>
          <img v-if="banner" :src="banner" alt="" class="min-h-0 w-full flex-1 rounded-md object-cover" />
          <div v-else class="min-h-0 w-full flex-1 rounded-md" :style="{ background: LANDING_GRADIENT }" />
          <span>
            <span class="font-semibold">jake</span>
            First fog of the season.
          </span>
          <div class="flex items-center gap-2.5 rounded-[18px] bg-tile p-3.5">
            <Avatar :src="images.avatar" name="tarn" :size="36" />
            <span class="flex-1 font-semibold">tarn</span>
            <span :class="solid">Follow</span>
          </div>
          <span class="self-end text-small text-mute">Powered by Pixelfed</span>
        </div>
      </template>

      <template v-else>
        <img v-if="behind" :src="images.login ?? ''" alt="" class="absolute inset-0 size-full object-cover" />
        <img v-if="side" :src="images.login ?? ''" alt="" class="m-3 mr-0 w-[42%] rounded-[20px] object-cover" />
        <div
          class="relative flex min-w-0 flex-1 flex-col items-center p-5"
          :class="images.login ? '' : 'bg-tile'"
          data-preview-login
        >
          <div
            class="my-auto flex w-full max-w-[300px] flex-col items-center gap-3"
            :class="side ? '' : 'rounded-[24px] bg-surface p-7'"
          >
            <img v-if="pageWide" :src="pageWide" alt="" class="h-10 max-w-full object-contain" />
            <template v-else>
              <BrandMark v-if="hasLogo" v-bind="pageMark" class="size-12" />
              <span class="max-w-full truncate font-display text-title-sm">{{ name }}</span>
            </template>
            <span
              v-for="field in ['Email', 'Password']"
              :key="field"
              class="flex h-11 w-full items-center rounded-xl border border-edge px-3.5 text-small text-mute"
            >
              {{ field }}
            </span>
            <span :class="solid" class="h-11! w-full justify-center">Log in</span>
            <span class="text-small font-semibold text-accent">Forgot password?</span>
          </div>
          <span class="rounded-full px-3.5 py-1.5 text-small text-mute" :class="behind ? 'bg-surface' : ''">
            Powered by Pixelfed
          </span>
        </div>
      </template>
    </div>
  </div>
</template>
