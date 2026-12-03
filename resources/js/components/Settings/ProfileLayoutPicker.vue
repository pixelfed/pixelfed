<script setup lang="ts">
import { useMutation, useQueryClient } from '@tanstack/vue-query'
import { onMounted, ref, watch } from 'vue'
import { keys } from '@/api/keys'
import { updateAccountSettings } from '@/api/settings'
import AppIcon from '@/components/AppIcon.vue'
import { getErrorMessage } from '@/lib/http'
import type { ProfileLayout } from '@/types/pixelfed'

const props = defineProps<{
  current?: ProfileLayout
}>()

const queryClient = useQueryClient()
const root = ref<HTMLElement | null>(null)
const layout = ref<ProfileLayout>(props.current ?? 'classic')

const OPTIONS: { key: ProfileLayout; label: string; hint: string }[] = [
  { key: 'classic', label: 'Classic', hint: 'Avatar beside your details' },
  { key: 'centered', label: 'Centered', hint: 'Everything in the middle' },
  { key: 'banner', label: 'Banner', hint: 'Your newest photos across the top' },
  { key: 'compact', label: 'Compact', hint: 'One row, photos start sooner' },
]

const save = useMutation({
  mutationFn: (value: ProfileLayout) => updateAccountSettings({ profile_layout: value }),
  onSuccess: () => queryClient.invalidateQueries({ queryKey: keys.profiles() }),
})

watch(
  () => props.current,
  (value) => {
    if (value && !save.isPending.value) {
      layout.value = value
    }
  },
)

function pick(value: ProfileLayout) {
  if (value === layout.value) {
    return
  }
  const previous = layout.value
  layout.value = value
  save.mutate(value, {
    onError: () => {
      layout.value = previous
    },
  })
}

onMounted(() => {
  if (window.location.hash === '#profile-layout') {
    root.value?.scrollIntoView({ block: 'start' })
  }
})
</script>

<template>
  <section
    id="profile-layout"
    ref="root"
    aria-labelledby="profile-layout-title"
    class="flex scroll-mt-6 flex-col gap-2.5 pt-2"
  >
    <h3 id="profile-layout-title" class="text-small font-semibold text-mute">Profile layout</h3>
    <div role="radiogroup" aria-labelledby="profile-layout-title" class="grid grid-cols-2 gap-2.5">
      <button
        v-for="option in OPTIONS"
        :key="option.key"
        type="button"
        role="radio"
        :aria-checked="layout === option.key"
        class="flex min-w-0 flex-col gap-2.5 rounded-2xl border-2 p-2.5 text-left"
        :class="layout === option.key ? 'border-ink' : 'border-line'"
        @click="pick(option.key)"
      >
        <span aria-hidden="true" class="relative block h-[92px] overflow-hidden rounded-[10px] bg-tile">
          <template v-if="option.key === 'classic'">
            <span class="absolute top-[18px] left-3.5 size-11 rounded-full bg-faint" />
            <span class="absolute top-5 left-[72px] h-1.5 w-[38%] rounded-full bg-faint" />
            <span class="absolute top-8 left-[72px] h-[5px] w-[26%] rounded-full bg-screen" />
            <span class="absolute top-[46px] left-[72px] h-2.5 w-[18%] rounded-full bg-ink" />
            <span class="absolute top-[46px] left-[calc(72px+20%)] h-2.5 w-[18%] rounded-full bg-faint" />
            <span class="absolute top-[62px] left-[72px] h-[5px] w-[46%] rounded-full bg-screen" />
          </template>
          <template v-else-if="option.key === 'centered'">
            <span class="absolute top-2.5 left-1/2 size-8 -translate-x-1/2 rounded-full bg-faint" />
            <span class="absolute top-12 left-1/2 h-1.5 w-[34%] -translate-x-1/2 rounded-full bg-faint" />
            <span class="absolute top-[60px] left-1/2 h-[5px] w-[50%] -translate-x-1/2 rounded-full bg-screen" />
            <span class="absolute top-[72px] left-[calc(50%-24px)] h-[9px] w-5 rounded-full bg-ink" />
            <span class="absolute top-[72px] left-[calc(50%+4px)] h-[9px] w-5 rounded-full bg-faint" />
          </template>
          <template v-else-if="option.key === 'banner'">
            <span class="absolute inset-x-2 top-2 flex h-8 gap-0.5 overflow-hidden rounded-md">
              <span class="flex-1 bg-faint" />
              <span class="flex-1 bg-screen" />
              <span class="flex-1 bg-faint" />
            </span>
            <span class="absolute top-[26px] left-3.5 size-[30px] rounded-full bg-faint ring-[3px] ring-tile" />
            <span class="absolute top-[46px] right-3.5 h-[9px] w-6 rounded-full bg-ink" />
            <span class="absolute top-[62px] left-3.5 h-1.5 w-[34%] rounded-full bg-faint" />
            <span class="absolute top-[74px] left-3.5 h-[5px] w-[50%] rounded-full bg-screen" />
          </template>
          <template v-else>
            <span class="absolute top-[22px] left-3 size-[26px] rounded-full bg-faint" />
            <span class="absolute top-6 left-[46px] h-1.5 w-[24%] rounded-full bg-faint" />
            <span class="absolute top-[35px] left-[46px] h-[5px] w-[16%] rounded-full bg-screen" />
            <span class="absolute top-[26px] right-3 h-2 w-[30%] rounded-full bg-screen" />
            <span class="absolute top-[58px] left-3 h-[5px] w-[80%] rounded-full bg-screen" />
            <span class="absolute top-[68px] left-3 h-[5px] w-[60%] rounded-full bg-screen" />
          </template>
        </span>
        <span class="flex flex-col gap-0.5 px-1 pb-1">
          <span class="flex items-center justify-between gap-1 text-[15px] font-semibold">
            {{ option.label }}
            <AppIcon v-if="layout === option.key" name="checkmark-circle" :size="18" />
          </span>
          <span class="text-caption text-mute">{{ option.hint }}</span>
        </span>
      </button>
    </div>
    <p v-if="save.isError.value" class="text-small text-like" role="alert">
      {{ getErrorMessage(save.error.value, 'Not saved. Try again.') }}
    </p>
    <p v-else class="text-caption text-mute">Everyone who visits your profile on the web sees this layout.</p>
  </section>
</template>
