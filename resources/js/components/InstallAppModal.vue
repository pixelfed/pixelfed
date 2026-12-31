<script setup lang="ts">
import { computed } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import { brand } from '@/lib/brand'
import { appConfig } from '@/lib/config'
import { usePwaInstall } from '@/lib/pwa'
import type { IconName } from '@/utils/ionicons'

const { guide, closeGuide } = usePwaInstall()

const steps = computed<{ icon: IconName; before: string; strong: string; after: string }[]>(() =>
  guide === 'mac-safari'
    ? [
        { icon: 'share-outline', before: 'Choose File in the menu bar, or click', strong: 'Share', after: '' },
        { icon: 'add-circle-outline', before: 'Choose', strong: 'Add to Dock', after: '' },
        { icon: 'download-outline', before: 'Click', strong: 'Add', after: '' },
      ]
    : [
        { icon: 'share-outline', before: 'Tap', strong: 'Share', after: 'in the browser toolbar' },
        { icon: 'add-circle-outline', before: 'Scroll down and tap', strong: 'Add to Home Screen', after: '' },
        { icon: 'download-outline', before: 'Tap', strong: 'Add', after: '' },
      ],
)
</script>

<template>
  <ModalShell label="Install the app" panel="w-full max-w-[400px]" @close="closeGuide">
    <div class="flex w-full flex-col gap-5 rounded-2xl bg-surface p-6" data-install-guide>
      <header class="flex items-start justify-between gap-3">
        <div class="flex items-center gap-3">
          <img
            :src="brand.images.touch ?? '/img/pwa/apple-touch-icon.png'"
            alt=""
            class="size-12 rounded-[12px] ring-1 ring-line"
          />
          <div class="flex flex-col leading-[1.3]">
            <h2 class="text-[17px] font-semibold">Install {{ appConfig.name }}</h2>
            <p class="text-small text-mute">
              {{
                guide === 'mac-safari'
                  ? 'Keep it in your Dock like any other app.'
                  : 'Open it from your Home Screen like any other app.'
              }}
            </p>
          </div>
        </div>
        <span class="-mt-2 -mr-2">
          <IconButton icon="close" label="Close" :size="20" @click="closeGuide" />
        </span>
      </header>
      <ol class="flex flex-col gap-3">
        <li v-for="(step, index) in steps" :key="index" class="flex items-center gap-3 text-[15px]">
          <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-tile">
            <AppIcon :name="step.icon" :size="18" />
          </span>
          <span>
            {{ step.before }}
            <strong class="font-semibold">{{ step.strong }}</strong>
            {{ step.after }}
          </span>
        </li>
      </ol>
    </div>
  </ModalShell>
</template>
