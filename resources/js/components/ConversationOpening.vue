<script setup lang="ts">
import { useQuery } from '@tanstack/vue-query'
import { computed } from 'vue'
import { fetchAccount } from '@/api/accounts'
import { keys } from '@/api/keys'
import AppIcon from '@/components/AppIcon.vue'
import Avatar from '@/components/Avatar.vue'

const props = withDefaults(
  defineProps<{
    accountId: string
    error?: string
    variant?: 'rail' | 'dock'
  }>(),
  {
    error: '',
    variant: 'rail',
  },
)

const emit = defineEmits<{
  compose: []
}>()

const account = useQuery({
  queryKey: computed(() => keys.account(props.accountId)),
  queryFn: () => fetchAccount(props.accountId),
  staleTime: 5 * 60_000,
  retry: false,
})

const acct = computed(() => account.data.value?.acct ?? '')
const profile = computed(() => (acct.value ? { name: 'profile', params: { username: acct.value } } : null))
</script>

<template>
  <section
    data-conversation-opening
    :aria-busy="error ? undefined : 'true'"
    class="flex min-w-0 flex-1 flex-col items-center justify-center gap-4 p-8 text-center"
    :class="variant === 'dock' ? 'rounded-tile bg-tile' : ''"
  >
    <span class="relative">
      <Avatar
        v-if="account.data.value"
        :src="account.data.value.avatar"
        :name="account.data.value.username"
        :size="72"
      />
      <span v-else class="flex size-[72px] items-center justify-center rounded-full border-2 border-ink">
        <AppIcon name="paper-plane-outline" :size="30" />
      </span>
    </span>

    <template v-if="error">
      <div class="flex flex-col gap-1" role="alert">
        <h2 class="font-display text-title">{{ acct ? `Can't message ${acct}` : "Can't start this chat" }}</h2>
        <p class="max-w-[360px] text-pretty text-mute">{{ error }}</p>
      </div>
      <div class="flex flex-wrap justify-center gap-2">
        <RouterLink
          v-if="profile"
          :to="profile"
          class="inline-flex h-touch items-center justify-center rounded-full border-[1.5px] border-ink px-[18px] text-[15px] font-semibold"
        >
          View profile
        </RouterLink>
        <button
          type="button"
          class="inline-flex h-touch items-center justify-center rounded-full bg-primary px-[18px] text-[15px] font-semibold text-on-primary"
          @click="emit('compose')"
        >
          New message
        </button>
      </div>
    </template>

    <p v-else class="flex items-center gap-2 text-mute" aria-live="polite">
      <span aria-hidden="true" class="size-4 rounded-full border-2 border-line border-t-ink motion-safe:animate-spin" />
      {{ acct ? `Opening your chat with ${acct}` : 'Opening your chat' }}
    </p>
  </section>
</template>
