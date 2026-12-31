<script setup lang="ts">
import { computed } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import { useInstance } from '@/composables/useInstance'
import { loginHereUrl } from '@/lib/auth'
import type { SensitiveProfileLabels } from '@/types/pixelfed'
import { sensitiveLabelText } from '@/utils/sensitiveProfile'

const props = withDefaults(
  defineProps<{
    mode: 'guest' | 'viewer'
    acct: string | null
    labels: SensitiveProfileLabels | null
    subject?: 'profile' | 'post'
  }>(),
  {
    subject: 'profile',
  },
)

const emit = defineEmits<{
  view: []
  back: []
}>()

const instance = useInstance()
const canRegister = computed(() => props.mode === 'guest' && instance.data.value?.registrations !== false)
const chips = computed(() => sensitiveLabelText(props.labels))
const who = computed(() => props.acct || 'this account')
const title = computed(() => (props.mode === 'guest' ? `Log in to see this ${props.subject}` : 'Sensitive profile'))
const body = computed(() =>
  props.mode === 'guest'
    ? `Moderators marked ${who.value} as sensitive, so you need an account to view it.`
    : `Moderators marked ${who.value} as sensitive.`,
)
const primary =
  'inline-flex h-touch items-center justify-center rounded-full bg-primary px-[18px] text-[15px] font-semibold text-on-primary'
const secondary =
  'inline-flex h-touch items-center justify-center rounded-full border-[1.5px] border-ink px-[18px] text-[15px] font-semibold text-ink'
</script>

<template>
  <section class="flex flex-col items-center gap-3 py-14 text-center" aria-labelledby="sensitive-notice-heading">
    <span class="mb-1 flex size-16 items-center justify-center rounded-full border-[1.5px] border-ink">
      <AppIcon name="eye-off-outline" :size="28" />
    </span>
    <h1 id="sensitive-notice-heading" class="font-display text-title">{{ title }}</h1>
    <p class="max-w-[36ch] text-mute">{{ body }}</p>
    <ul v-if="chips.length" aria-label="May include" class="mt-1 flex flex-wrap justify-center gap-1.5">
      <li
        v-for="chip in chips"
        :key="chip"
        class="inline-flex h-8 items-center rounded-full bg-tile px-3 text-small font-semibold"
      >
        {{ chip }}
      </li>
    </ul>
    <div class="mt-3 flex w-full flex-col items-stretch justify-center gap-2 min-[420px]:w-auto min-[420px]:flex-row">
      <template v-if="mode === 'guest'">
        <a :href="loginHereUrl()" :class="primary">Log in</a>
        <a v-if="canRegister" href="/register" :class="secondary">Create account</a>
      </template>
      <template v-else>
        <button type="button" :class="primary" @click="emit('view')">View profile</button>
        <button type="button" :class="secondary" @click="emit('back')">Go back</button>
      </template>
    </div>
    <p v-if="mode === 'viewer'" class="mt-1 max-w-[40ch] text-caption text-mute">
      You won't see this again for this profile for 24 hours on this device.
    </p>
  </section>
</template>
