<script setup lang="ts">
import { computed } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import type { ProfileView } from '@/composables/useProfileView'
import type { ProfilePostStyle } from '@/types/pixelfed'
import { POST_STYLES } from '@/utils/profileDisplay'

const props = withDefaults(
  defineProps<{
    kind: ProfilePostStyle
    variant?: 'rail' | 'dock'
  }>(),
  {
    variant: 'rail',
  },
)

const model = defineModel<ProfileView>({ required: true })

const options = computed(() => {
  const own = POST_STYLES.find((item) => item.key === props.kind) ?? POST_STYLES[0]
  return [
    { key: 'layout' as const, label: own.label, icon: own.icon },
    { key: 'feed' as const, label: 'Feed', icon: 'view-feed' as const },
  ]
})
</script>

<template>
  <div
    role="radiogroup"
    aria-label="View posts as"
    data-profile-view-switch
    class="flex shrink-0"
    :class="variant === 'dock' ? 'gap-1 rounded-full bg-tile p-1' : 'gap-0.5'"
  >
    <button
      v-for="option in options"
      :key="option.key"
      type="button"
      role="radio"
      :aria-checked="model === option.key"
      :aria-label="option.label"
      class="flex size-touch items-center justify-center"
      :class="
        variant === 'dock'
          ? ['rounded-full', model === option.key ? 'bg-primary text-on-primary' : 'hover:bg-screen']
          : ['rounded-xl', model === option.key ? 'bg-tile' : 'text-mute hover:bg-tile']
      "
      @click="model = option.key"
    >
      <AppIcon :name="option.icon" :size="20" />
    </button>
  </div>
</template>
