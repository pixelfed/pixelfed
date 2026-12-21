<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import AppIcon from '@/components/AppIcon.vue'
import LicenseMark from '@/components/license/LicenseMark.vue'
import { licenseSummary, termIcon, termLabel, type LicenseInfo } from '@/utils/licenses'

const props = withDefaults(
  defineProps<{
    license: LicenseInfo
    who: string
    credit?: string | null
    tone?: 'light' | 'dark'
    head?: boolean
  }>(),
  {
    credit: null,
    tone: 'light',
    head: true,
  },
)

const { t } = useI18n()
const copied = ref(false)
const dark = computed(() => props.tone === 'dark')
const mute = computed(() => (dark.value ? 'text-[#a1a1a6]' : 'text-mute'))
const tile = computed(() => (dark.value ? 'bg-white/[0.08]' : 'bg-tile'))
const subtitle = computed(() =>
  props.license.open ? props.license.name : t('webui.license.keeps_all_rights', { who: props.who }),
)

async function copy() {
  if (!props.credit) {
    return
  }
  try {
    await navigator.clipboard.writeText(props.credit)
    copied.value = true
  } catch {
    copied.value = false
  }
}
</script>

<template>
  <div data-license-card class="flex flex-col gap-3.5" :class="dark ? 'text-[#f5f5f7]' : 'text-ink'">
    <div v-if="head" class="flex min-w-0 items-center gap-3">
      <span
        class="flex size-10 shrink-0 items-center justify-center rounded-full"
        :class="dark ? 'bg-white/10' : 'bg-tile'"
      >
        <LicenseMark :size="license.open ? 22 : 20" :reserved="!license.open" />
      </span>
      <span class="flex min-w-0 flex-col leading-[1.3]">
        <span class="font-semibold wrap-anywhere">{{ license.title }}</span>
        <span v-if="subtitle" class="text-small wrap-anywhere" :class="mute">{{ subtitle }}</span>
      </span>
    </div>

    <p class="text-[14px] leading-[1.5] text-pretty">{{ licenseSummary(license, who, t) }}</p>

    <ul v-if="license.terms.length" class="flex flex-wrap gap-1.5" :aria-label="t('webui.license.conditions')">
      <li
        v-for="term in license.terms"
        :key="term"
        class="flex h-[30px] items-center gap-1.5 rounded-full pr-3 pl-2.5 text-[13px] font-semibold"
        :class="tile"
      >
        <AppIcon :name="termIcon(term)" :size="15" class="shrink-0" />
        {{ termLabel(term, who, t) }}
      </li>
    </ul>

    <div v-if="credit" class="flex flex-col gap-2 rounded-2xl py-3 pr-3 pl-3.5" :class="tile" data-license-credit>
      <span class="text-caption font-semibold" :class="mute">{{ t('webui.license.credit') }}</span>
      <div class="flex items-start gap-2.5">
        <p class="min-w-0 flex-1 text-[13px] leading-[1.45] wrap-anywhere">{{ credit }}</p>
        <button
          type="button"
          class="flex h-[30px] shrink-0 items-center gap-1.5 rounded-full px-3 text-caption font-bold"
          :class="dark ? 'bg-[#f5f5f7] text-black' : 'bg-ink text-bg'"
          :aria-label="copied ? t('webui.license.credit_copied') : t('webui.license.copy_credit')"
          @click="copy"
        >
          <AppIcon :name="copied ? 'checkmark' : 'copy-outline'" :size="13" />
          {{ copied ? t('webui.common.copied') : t('webui.common.copy') }}
        </button>
      </div>
    </div>

    <a
      v-if="license.url"
      :href="license.url"
      target="_blank"
      rel="license noopener noreferrer"
      class="flex w-fit items-center gap-1.5 text-[13px] font-semibold underline underline-offset-[3px]"
    >
      {{ t('webui.license.read_license') }}
      <AppIcon name="open-outline" :size="14" />
    </a>
  </div>
</template>
