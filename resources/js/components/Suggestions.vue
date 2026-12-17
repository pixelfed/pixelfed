<script setup lang="ts">
import { computed } from 'vue'
import AccountRow from '@/components/AccountRow.vue'
import AppIcon from '@/components/AppIcon.vue'
import DropdownItem from '@/components/DropdownItem.vue'
import DropdownMenu from '@/components/DropdownMenu.vue'
import { useSession } from '@/composables/useSession'
import { useFollow } from '@/composables/useFollow'
import { useSuggestedAccounts } from '@/composables/useSuggestedAccounts'
import { useSuggestionsVisible } from '@/composables/useSuggestionsVisible'
import { useToast } from '@/composables/useToast'
import { pluralize } from '@/utils/format'

const props = withDefaults(
  defineProps<{
    variant?: 'list' | 'card'
    limit?: number
  }>(),
  {
    variant: 'list',
    limit: 4,
  },
)

const { user } = useSession()
const suggestions = useSuggestedAccounts()
const { stateOf, labelOf, toggle } = useFollow()
const { setSuggestionsVisible } = useSuggestionsVisible()
const toast = useToast()

const accounts = computed(() =>
  (suggestions.data.value ?? []).filter((account) => account.id !== user.value?.id).slice(0, props.limit),
)

function hide() {
  setSuggestionsVisible(false)
  toast.show({
    message: 'Suggestions hidden. Turn them back on in Appearance.',
    icon: 'eye-off-outline',
    action: { label: 'Undo', run: () => setSuggestionsVisible(true) },
  })
}
</script>

<template>
  <section
    v-if="accounts.length"
    aria-label="Suggested for you"
    class="flex flex-col"
    :class="variant === 'card' ? 'rounded-tile bg-tile px-6 pt-4 pb-5' : ''"
  >
    <div class="flex min-h-touch items-center justify-between gap-2">
      <h2 class="font-semibold text-mute">Suggested for you</h2>
      <DropdownMenu label="Suggestion options" title="Suggested for you" :width="280">
        <template #trigger="{ toggle: open, expanded }">
          <button
            type="button"
            aria-label="Suggestion options"
            aria-haspopup="menu"
            :aria-expanded="expanded"
            class="-mr-2.5 flex size-touch shrink-0 items-center justify-center rounded-full"
            :class="
              variant === 'card'
                ? ['hover:bg-screen', expanded ? 'bg-screen' : '']
                : ['hover:bg-tile', expanded ? 'bg-tile' : '']
            "
            data-suggestions-menu
            @click="open"
          >
            <AppIcon name="ellipsis-horizontal" :size="20" />
          </button>
        </template>

        <DropdownItem icon="eye-off-outline" sub="Turn them back on in Appearance" @select="hide">
          Hide suggestions
        </DropdownItem>
      </DropdownMenu>
    </div>

    <AccountRow
      v-for="account in accounts"
      :key="account.id"
      :name="account.acct"
      :avatar="account.avatar"
      :sub="pluralize(account.followers_count, 'follower', 'followers')"
      :to="{ name: 'profile', params: { username: account.acct } }"
    >
      <button
        type="button"
        class="min-h-touch pl-2 text-small font-semibold"
        :class="stateOf(account.id) === 'none' ? 'text-accent' : 'text-mute'"
        :aria-pressed="stateOf(account.id) !== 'none'"
        @click="toggle(account)"
      >
        {{ labelOf(account.id) }}
      </button>
    </AccountRow>
  </section>
</template>
