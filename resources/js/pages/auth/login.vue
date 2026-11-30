<script setup lang="ts">
import { computed, reactive } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useLogin } from '@/composables/useSession'
import { appConfig } from '@/lib/config'
import { getErrorMessage } from '@/lib/http'

const route = useRoute()
const router = useRouter()
const login = useLogin()

const form = reactive({
  email: '',
  password: '',
  remember: true,
})

const error = computed(() => (login.error.value ? getErrorMessage(login.error.value) : null))

function nextPath(): string {
  const next = route.query.next
  return typeof next === 'string' && next.startsWith('/') && !next.startsWith('//') ? next : '/'
}

async function submit() {
  const result = await login.mutateAsync({ ...form }).catch(() => null)

  if (!result) {
    return
  }

  if (result.status === 'pending') {
    window.location.assign(result.url)
    return
  }

  await router.replace(nextPath())
}
</script>

<template>
  <main class="flex min-h-dvh items-center justify-center bg-bg px-6 text-ink">
    <form class="flex w-full max-w-[360px] flex-col gap-4" @submit.prevent="submit">
      <h1 class="font-display text-display">Log in.</h1>
      <p class="text-mute">{{ appConfig.domain }}</p>

      <label class="flex flex-col gap-2">
        <span class="text-small font-semibold">Email</span>
        <input
          v-model="form.email"
          type="email"
          autocomplete="username"
          required
          class="h-[52px] rounded-2xl bg-tile px-4 text-[15px] outline-none focus-visible:outline-2 focus-visible:outline-ink"
        />
      </label>

      <label class="flex flex-col gap-2">
        <span class="text-small font-semibold">Password</span>
        <input
          v-model="form.password"
          type="password"
          autocomplete="current-password"
          required
          class="h-[52px] rounded-2xl bg-tile px-4 text-[15px] outline-none focus-visible:outline-2 focus-visible:outline-ink"
        />
      </label>

      <p v-if="error" role="alert" class="text-small text-ink">{{ error }}</p>

      <button
        type="submit"
        class="h-[52px] rounded-full bg-ink text-[15px] font-semibold text-bg disabled:opacity-60"
        :disabled="login.isPending.value"
      >
        Log in
      </button>
    </form>
  </main>
</template>
