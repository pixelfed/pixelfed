<script setup lang="ts">
import { computed } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import SwitchRow from '@/components/SwitchRow.vue'
import { useAppearance } from '@/composables/useAppearance'
import { useFeedSpacing } from '@/composables/useFeedSpacing'
import { useLayout, type LayoutName } from '@/composables/useLayout'
import { useMediaFit } from '@/composables/useMediaFit'
import { useMotion } from '@/composables/useMotion'
import { useNavLabels } from '@/composables/useNavItems'
import { useStaticHeader } from '@/composables/useStaticHeader'
import { useSuggestionsVisible } from '@/composables/useSuggestionsVisible'
import { useTheme, type ThemePreference } from '@/composables/useTheme'
import { transition } from '@/lib/viewTransition'
import type { IconName } from '@/utils/ionicons'
import type { MediaFit } from '@/utils/media'

const { close } = useAppearance()
const { layout, isCompact, setLayout } = useLayout()
const { preference, setPreference } = useTheme()
const { fit, setFit } = useMediaFit()
const { reduced, systemReduced, accountReduced, setReduceMotion } = useMotion()
const { labels, setLabels } = useNavLabels()
const { pinned, locked: headerLocked, saved: headerSaved, visit, setStaticHeader } = useStaticHeader()
const { compact: compactSpacing, setCompactSpacing } = useFeedSpacing()
const { visible: suggestionsVisible, setSuggestionsVisible } = useSuggestionsVisible()

const hasHeader = computed(() => layout.value !== 'rail' || isCompact.value)
const hasSpacing = computed(() => layout.value !== 'dock' && !isCompact.value)
const suggestionsHint = computed(() =>
  layout.value === 'dock'
    ? 'Accounts to follow, shown between posts. Saved on this device.'
    : 'Accounts to follow, beside your feed. When off, your feed gets wider. Saved on this device.',
)
const headerHint = computed(() => {
  if (visit.value === 'on') {
    return 'On for this visit because of the link you opened. Change it to save your own choice on this device.'
  }
  if (visit.value === 'off') {
    return 'Off for this visit because of the link you opened. Change it to save your own choice on this device.'
  }
  const base =
    layout.value === 'pill' && !isCompact.value
      ? 'Keeps the top bar in view while you scroll. Pill shows it on smaller screens.'
      : 'Keeps the top bar in view while you scroll.'
  return headerSaved.value === null
    ? `${base} Following this server's default until you change it.`
    : `${base} Saved on this device.`
})

function pickLayout(key: LayoutName) {
  if (key !== layout.value) {
    void transition(() => setLayout(key), { kind: 'layout' })
  }
}

function pickTheme(key: ThemePreference, event: MouseEvent) {
  if (key === preference.value) {
    return
  }
  const rect = (event.currentTarget as HTMLElement).getBoundingClientRect()
  void transition(() => setPreference(key), {
    kind: 'theme',
    origin: { x: rect.left + rect.width / 2, y: rect.top + rect.height / 2 },
  })
}

const LAYOUTS: { key: LayoutName; label: string; hint: string }[] = [
  { key: 'rail', label: 'Rail', hint: 'Navigation on the left, suggestions beside the feed.' },
  { key: 'dock', label: 'Dock', hint: 'Navigation at the bottom, larger photos.' },
  { key: 'pill', label: 'Pill', hint: 'Floating navigation, the same on every screen.' },
]

const FITS: { key: MediaFit; label: string; hint: string }[] = [
  { key: 'crop', label: 'Crop', hint: 'Fills the frame, may trim the edges.' },
  { key: 'fit', label: 'Fit', hint: 'The whole photo, with a blurred border.' },
  { key: 'shape', label: 'True shape', hint: 'Each photo keeps its own shape.' },
]

const THEMES: { key: ThemePreference; label: string; icon: IconName }[] = [
  { key: 'system', label: 'System', icon: 'desktop-outline' },
  { key: 'light', label: 'Light', icon: 'sunny-outline' },
  { key: 'dark', label: 'Dark', icon: 'moon-outline' },
]
</script>

<template>
  <ModalShell label="Appearance" @close="close">
    <div class="flex w-full flex-col gap-6 overflow-y-auto rounded-tile bg-surface px-7 pt-6 pb-7">
      <div class="flex items-center justify-between">
        <h2 class="font-display text-title">Appearance</h2>
        <IconButton icon="close" label="Close" class="-mr-2.5" @click="close" />
      </div>

      <div class="flex flex-col gap-3">
        <h3 class="text-small font-semibold text-mute">Layout</h3>
        <div role="radiogroup" aria-label="Layout" class="flex flex-col gap-3 lg:flex-row">
          <button
            v-for="option in LAYOUTS"
            :key="option.key"
            type="button"
            role="radio"
            :aria-checked="layout === option.key"
            class="flex min-w-0 flex-1 basis-0 flex-col gap-3 rounded-2xl border-2 p-3 text-left"
            :class="layout === option.key ? 'border-ink' : 'border-line'"
            @click="pickLayout(option.key)"
          >
            <span aria-hidden="true" class="relative block h-[104px] overflow-hidden rounded-[10px] bg-tile">
              <template v-if="option.key === 'rail'">
                <span class="absolute inset-y-0 left-0 w-[18px] border-r border-edge" />
                <span class="absolute top-3 left-1.5 size-1.5 rounded-full bg-ink" />
                <span
                  v-for="n in 3"
                  :key="n"
                  class="absolute left-1.5 size-1.5 rounded-full bg-faint"
                  :style="{ top: `${12 + n * 14}px` }"
                />
                <span class="absolute top-3.5 left-[24%] h-28 w-[45%] rounded-sm bg-faint" />
                <span class="absolute top-3.5 right-[6%] h-10 w-[19%] rounded-sm bg-screen" />
              </template>
              <template v-else-if="option.key === 'dock'">
                <span class="absolute top-3.5 left-1/2 h-28 w-[65%] -translate-x-1/2 rounded-sm bg-faint" />
                <span class="absolute bottom-2.5 left-1/2 h-4 w-16 -translate-x-1/2 rounded-full bg-ink" />
              </template>
              <template v-else>
                <span
                  class="absolute top-1/2 left-1.5 flex h-[70px] w-3.5 -translate-y-1/2 flex-col items-center justify-center gap-1.5 rounded-full border border-edge bg-surface"
                >
                  <span
                    v-for="n in 4"
                    :key="n"
                    class="size-1.5 rounded-full"
                    :class="n === 3 ? 'bg-ink' : 'bg-faint'"
                  />
                </span>
                <span class="absolute top-3.5 left-[28%] h-28 w-[42%] rounded-sm bg-faint" />
                <span class="absolute top-3.5 right-[6%] h-10 w-[18%] rounded-sm bg-screen" />
              </template>
            </span>
            <span class="flex flex-col gap-0.5 px-1 pb-1">
              <span class="flex items-center justify-between text-[15px] font-semibold">
                {{ option.label }}
                <AppIcon v-if="layout === option.key" name="checkmark-circle" :size="20" />
              </span>
              <span class="text-caption text-mute">{{ option.hint }}</span>
            </span>
          </button>
        </div>
        <p v-if="isCompact && layout === 'rail'" class="text-caption text-mute">
          On small screens, Rail uses the Pill.
        </p>
        <SwitchRow
          v-if="layout === 'rail'"
          :model-value="labels"
          label="Labels under the icons"
          hint="Shows each name in the Rail sidebar. When off, the sidebar is slimmer and names show on hover. Saved on this device."
          @update:model-value="setLabels"
        />
        <SwitchRow
          v-if="hasSpacing"
          :model-value="compactSpacing"
          label="Compact spacing"
          hint="Less space around your feed, so posts get wider. Saved on this device."
          @update:model-value="setCompactSpacing"
        />
        <SwitchRow
          v-if="hasHeader && !headerLocked"
          :model-value="pinned"
          label="Static header"
          :hint="headerHint"
          @update:model-value="setStaticHeader"
        />
      </div>

      <div class="flex flex-col gap-1">
        <h3 class="text-small font-semibold text-mute">Home</h3>
        <SwitchRow
          :model-value="suggestionsVisible"
          label="Suggested accounts"
          :hint="suggestionsHint"
          @update:model-value="setSuggestionsVisible"
        />
      </div>

      <div class="flex flex-col gap-3">
        <h3 class="text-small font-semibold text-mute">Theme</h3>
        <div role="radiogroup" aria-label="Theme" class="flex gap-1 rounded-full bg-tile p-1">
          <button
            v-for="option in THEMES"
            :key="option.key"
            type="button"
            role="radio"
            :aria-checked="preference === option.key"
            class="flex h-touch flex-1 basis-0 items-center justify-center gap-2 rounded-full text-[15px] font-semibold"
            :class="preference === option.key ? 'bg-primary text-on-primary' : ''"
            @click="pickTheme(option.key, $event)"
          >
            <AppIcon :name="option.icon" :size="18" />
            {{ option.label }}
          </button>
        </div>
      </div>

      <div class="flex flex-col gap-1">
        <h3 class="text-small font-semibold text-mute">Motion</h3>
        <SwitchRow
          :model-value="reduced"
          label="Reduce motion"
          :hint="
            systemReduced
              ? 'Your device asks for less motion, so animations are already off.'
              : accountReduced
                ? 'On for your account. You can turn it off in Accessibility settings.'
                : 'Turns off animated transitions on this device.'
          "
          :disabled="systemReduced || accountReduced"
          @update:model-value="setReduceMotion"
        />
      </div>
    </div>
  </ModalShell>
</template>
