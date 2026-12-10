<script setup lang="ts">
import { computed } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import RichText from '@/components/RichText.vue'
import TranslateLine from '@/components/TranslateLine.vue'
import { useSession } from '@/composables/useSession'
import { useTranslatable } from '@/composables/useTranslation'
import type { Account } from '@/types/pixelfed'

const props = withDefaults(
  defineProps<{
    account: Account
    lines?: number
    center?: boolean
    small?: boolean
  }>(),
  {
    lines: 3,
    center: false,
    small: false,
  },
)

const hasBio = computed(() => !!(props.account.note?.trim() || props.account.note_text?.trim()))
const website = computed(() => props.account.website?.trim() || '')
const location = computed(() => props.account.location?.trim() || '')
const visible = computed(() => hasBio.value || !!website.value || !!location.value)

const { user } = useSession()
const tr = useTranslatable(() => ({
  kind: 'bio',
  id: props.account.id,
  html: props.account.note,
  text: props.account.note_text,
  mine: user.value?.id === props.account.id,
}))
</script>

<template>
  <div v-if="visible" class="flex min-w-0 flex-col gap-2" :class="center ? 'items-center text-center' : ''">
    <RichText
      v-if="hasBio"
      :html="tr.html.value ?? account.note"
      :text="tr.text.value ?? account.note_text"
      :emojis="account.emojis"
      :max-lines="lines"
      less-label="less"
      class="max-w-[60ch] text-ink-soft"
      :class="small ? 'text-[14px] leading-[1.45]' : 'text-[15px] leading-[1.45]'"
    />
    <TranslateLine v-if="hasBio" :t="tr" :class="center ? 'justify-center' : ''" />
    <div
      v-if="website || location"
      class="flex flex-wrap gap-x-4 gap-y-1.5"
      :class="[small ? 'text-small' : 'text-[14px]', center ? 'justify-center' : '']"
    >
      <span v-if="location" class="inline-flex min-w-0 items-center gap-1.5 text-mute">
        <AppIcon name="location-outline" :size="15" class="shrink-0" />
        <span class="truncate">{{ location }}</span>
      </span>
      <a
        v-if="website"
        :href="website"
        rel="me noopener nofollow"
        target="_blank"
        class="inline-flex min-w-0 items-center gap-1.5 font-semibold text-accent"
      >
        <AppIcon name="link-outline" :size="15" class="shrink-0" />
        <span class="truncate">{{ website.replace(/^https?:\/\//, '').replace(/\/$/, '') }}</span>
      </a>
    </div>
  </div>
</template>
