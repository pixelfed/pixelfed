<script setup lang="ts">
import { ref } from 'vue'
import AccountRow from '@/components/AccountRow.vue'
import MoreMenu from '@/components/MoreMenu.vue'
import Suggestions from '@/components/Suggestions.vue'
import { useLinkedAccounts } from '@/composables/useLinkedAccounts'
import { useSession } from '@/composables/useSession'
import { appConfig } from '@/lib/config'

const { user } = useSession()
const { othersUnread } = useLinkedAccounts()
const menuOpen = ref(false)
</script>

<template>
  <div class="flex flex-col gap-4">
    <AccountRow
      v-if="user"
      :name="user.username"
      :avatar="user.avatar"
      :sub="appConfig.domain"
      :to="{ name: 'profile', params: { username: user.username } }"
      :size="44"
    >
      <div class="relative">
        <button
          type="button"
          aria-haspopup="menu"
          :aria-expanded="menuOpen"
          :aria-label="othersUnread ? 'Switch accounts, new notifications in your other accounts' : 'Switch accounts'"
          class="relative min-h-touch pl-2 text-small font-semibold text-accent"
          data-switch-accounts
          @click="menuOpen = !menuOpen"
        >
          Switch
          <span v-if="othersUnread" aria-hidden="true" class="absolute top-2.5 -right-2 size-2 rounded-full bg-like" />
        </button>
        <MoreMenu v-if="menuOpen" placement="bottom-end" @close="menuOpen = false" />
      </div>
    </AccountRow>

    <Suggestions variant="list" :limit="4" />

    <nav aria-label="Footer" class="mt-2 flex flex-wrap gap-x-3.5 gap-y-1.5 text-caption text-mute">
      <RouterLink :to="{ name: 'about' }">About</RouterLink>
      <RouterLink :to="{ name: 'communityGuidelines' }">Community Guidelines</RouterLink>
      <a href="/site/help">Help</a>
      <RouterLink :to="{ name: 'newsroom' }">Newsroom</RouterLink>
      <RouterLink :to="{ name: 'terms' }">Terms</RouterLink>
      <RouterLink :to="{ name: 'privacy' }">Privacy</RouterLink>
      <a href="/site/language">Language</a>
    </nav>
  </div>
</template>
