<script setup lang="ts">
import { computed, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'
import AppIcon from '@/components/AppIcon.vue'
import IconButton from '@/components/IconButton.vue'
import ModalShell from '@/components/ModalShell.vue'
import type { ProfileLink } from '@/types/pixelfed'
import type { IconName } from '@/utils/ionicons'
import { linkRel } from '@/utils/profileLinks'

const props = defineProps<{
  links: ProfileLink[]
  local: boolean
}>()

const emit = defineEmits<{
  close: []
}>()

const { t } = useI18n()
const route = useRoute()

const website = computed(() => props.links.filter((link) => link.kind === 'website'))
const fields = computed(() => props.links.filter((link) => link.kind !== 'website'))
const anyVerified = computed(() => props.links.some((link) => link.verified_at))
const rel = computed(() => linkRel(props.local))

function icon(link: ProfileLink): IconName {
  if (link.kind === 'website') {
    return 'globe-outline'
  }
  return link.url ? 'link-outline' : 'information-circle-outline'
}

watch(
  () => route.fullPath,
  () => emit('close'),
)
</script>

<template>
  <ModalShell
    :label="t('webui.common.links')"
    padding="p-0 sm:p-6"
    panel="mt-auto w-full sm:mt-0 sm:max-w-[440px]"
    @close="emit('close')"
  >
    <div
      class="flex max-h-[92dvh] w-full flex-col overflow-y-auto rounded-t-[26px] bg-surface px-5 pt-3 pb-[max(1.5rem,env(safe-area-inset-bottom))] sm:rounded-tile sm:pt-5"
      data-profile-links-sheet
    >
      <span class="mx-auto mb-2 h-[5px] w-9 shrink-0 rounded-full bg-edge sm:hidden" aria-hidden="true" />
      <header class="flex items-center justify-between gap-3 pb-1">
        <h2 class="font-display text-title-sm">{{ t('webui.common.links') }}</h2>
        <span class="-mr-2.5">
          <IconButton icon="close" :label="t('webui.common.close')" :size="20" @click="emit('close')" />
        </span>
      </header>

      <ul class="flex flex-col">
        <template v-for="(group, index) in [website, fields]" :key="index">
          <li v-if="index === 1 && website.length && fields.length" aria-hidden="true" class="my-1.5 h-px bg-line" />
          <li
            v-for="link in group"
            :key="`${link.kind}-${link.name}-${link.value}`"
            class="flex min-h-14 items-center gap-3 py-1.5"
            data-profile-link
          >
            <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-tile" aria-hidden="true">
              <AppIcon :name="icon(link)" :size="18" />
            </span>
            <span class="flex min-w-0 flex-1 flex-col">
              <span class="truncate text-caption text-mute">{{ link.name }}</span>
              <a
                v-if="link.url"
                :href="link.url"
                :rel="rel"
                target="_blank"
                class="truncate text-[15px] font-semibold text-ink hover:underline"
              >
                {{ link.value }}
              </a>
              <span v-else class="text-[15px] wrap-anywhere text-ink">{{ link.value }}</span>
            </span>
            <span
              v-if="link.verified_at"
              class="inline-flex h-6 shrink-0 items-center gap-1 rounded-full bg-ok-tint px-2 text-caption font-semibold text-ok-ink"
              data-profile-link-verified
            >
              <AppIcon name="checkmark-circle" :size="13" />
              {{ t('webui.common.verified') }}
            </span>
          </li>
        </template>
      </ul>

      <p v-if="anyVerified" class="mt-3 text-small leading-[1.45] text-mute">
        {{ t('webui.profile.links.verified_note') }}
      </p>
    </div>
  </ModalShell>
</template>
