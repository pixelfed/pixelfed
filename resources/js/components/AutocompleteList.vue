<script setup lang="ts">
import Avatar from '@/components/Avatar.vue'
import EmojiText from '@/components/EmojiText.vue'
import GroupAvatar from '@/components/groups/GroupAvatar.vue'
import type { Autocomplete } from '@/composables/useAutocomplete'

withDefaults(
  defineProps<{
    autocomplete: Autocomplete
    placement?: 'above' | 'below'
  }>(),
  {
    placement: 'above',
  },
)

const LABELS = {
  '@': 'Suggested people',
  '#': 'Suggested hashtags',
  ':': 'Suggested emoji',
  '!': 'Suggested groups',
} as const
</script>

<template>
  <ul
    v-show="autocomplete.open.value"
    :id="`${autocomplete.uid}-list`"
    role="listbox"
    :aria-label="LABELS[autocomplete.token.value?.sigil ?? '@']"
    class="absolute left-0 z-30 flex w-[300px] max-w-[calc(100vw-2rem)] flex-col rounded-2xl border border-line bg-surface p-1.5 shadow-dock"
    :class="placement === 'above' ? 'bottom-full mb-2' : 'top-full mt-1'"
  >
    <li
      v-for="(item, position) in autocomplete.items.value"
      :id="`${autocomplete.uid}-option-${position}`"
      :key="item.key"
      role="option"
      :aria-selected="position === autocomplete.highlighted.value"
      class="flex min-h-12 cursor-pointer items-center gap-2.5 rounded-[10px] px-2.5"
      :class="position === autocomplete.highlighted.value ? 'bg-tile' : 'hover:bg-tile'"
      @mousedown.prevent="autocomplete.choose(item)"
      @mouseenter="autocomplete.highlighted.value = position"
    >
      <Avatar v-if="autocomplete.token.value?.sigil === '@'" :src="item.avatar" :name="item.username" :size="32" />
      <GroupAvatar
        v-else-if="autocomplete.token.value?.sigil === '!'"
        :src="item.avatar"
        :name="item.username"
        :size="32"
      />
      <img v-else-if="item.image" :src="item.image" alt="" class="size-8 shrink-0 object-contain" draggable="false" />
      <span
        v-else-if="item.glyph"
        aria-hidden="true"
        class="flex size-8 shrink-0 items-center justify-center font-emoji text-[24px] leading-none"
      >
        {{ item.glyph }}
      </span>
      <span
        v-else
        aria-hidden="true"
        class="flex size-8 shrink-0 items-center justify-center rounded-full bg-tile font-bold text-mute"
      >
        #
      </span>
      <span class="flex min-w-0 flex-col">
        <span class="truncate font-semibold">{{ item.label }}</span>
        <span v-if="item.sub" class="truncate text-caption text-mute">
          <EmojiText :text="item.sub" :emojis="item.emojis" />
        </span>
      </span>
    </li>
  </ul>
</template>
