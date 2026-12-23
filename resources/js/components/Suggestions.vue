<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import AccountRow from '@/components/AccountRow.vue'
import AppIcon from '@/components/AppIcon.vue'
import DropdownItem from '@/components/DropdownItem.vue'
import DropdownMenu from '@/components/DropdownMenu.vue'
import { useSession } from '@/composables/useSession'
import { useFollow } from '@/composables/useFollow'
import { useDismissSuggestion, useSuggestedAccounts } from '@/composables/useSuggestedAccounts'
import { useSuggestionsVisible } from '@/composables/useSuggestionsVisible'
import { useToast } from '@/composables/useToast'
import type { Account } from '@/types/pixelfed'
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
const dismissal = useDismissSuggestion()
const { stateOf, labelOf, toggle } = useFollow()
const { setSuggestionsVisible } = useSuggestionsVisible()
const toast = useToast()

const section = ref<HTMLElement | null>(null)
const offset = ref(0)
const loadingMore = ref(false)
const announcement = ref('')
const refocus = ref<{ id: string; index: number } | null>(null)

const pool = computed(() => suggestions.accounts.value.filter((account) => account.id !== user.value?.id))
const start = computed(() => (offset.value < pool.value.length ? offset.value : 0))
const accounts = computed(() => pool.value.slice(start.value, start.value + props.limit))
const canShowOthers = computed(() => pool.value.length > props.limit || suggestions.hasNextPage.value)

async function loadMore() {
  if (loadingMore.value || !suggestions.hasNextPage.value) {
    return
  }
  loadingMore.value = true
  try {
    await suggestions.fetchNextPage()
  } finally {
    loadingMore.value = false
  }
}

watch(
  () => accounts.value.length,
  (length) => {
    if (length > 0 && length < props.limit) {
      void loadMore()
    }
  },
)

async function showOthers() {
  const next = start.value + props.limit
  if (next + props.limit > pool.value.length) {
    await loadMore()
  }
  offset.value = next < pool.value.length ? next : 0
  announcement.value = offset.value === 0 ? 'Back to the first suggestions' : 'Showing other suggestions'
}

watch(
  accounts,
  (list) => {
    const pending = refocus.value
    if (!pending || list.some((account) => account.id === pending.id)) {
      return
    }
    refocus.value = null
    const buttons = section.value?.querySelectorAll<HTMLElement>('[data-suggestion-dismiss]') ?? []
    const target = buttons[Math.min(pending.index, buttons.length - 1)]
    if (target) {
      target.focus()
    } else {
      section.value?.querySelector<HTMLElement>('[data-suggestions-menu]')?.focus()
    }
  },
  { flush: 'post' },
)

function dismiss(account: Account, index: number) {
  announcement.value = `${account.acct} dismissed`
  refocus.value = { id: account.id, index }
  dismissal.mutate(account.id, {
    onError: () => toast.show({ message: "Couldn't dismiss that suggestion" }),
  })
}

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
    ref="section"
    aria-label="Suggested for you"
    class="flex flex-col"
    :class="variant === 'card' ? 'rounded-tile bg-tile px-6 pt-4 pb-5' : ''"
  >
    <div class="flex min-h-touch items-center justify-between gap-2">
      <h2 class="font-semibold text-mute">Suggested for you</h2>
      <div class="-mr-2.5 flex items-center">
        <button
          v-if="canShowOthers"
          type="button"
          aria-label="Show other suggestions"
          title="Show other suggestions"
          class="flex size-touch shrink-0 items-center justify-center rounded-full text-mute hover:text-ink disabled:opacity-50"
          :class="variant === 'card' ? 'hover:bg-screen' : 'hover:bg-tile'"
          :disabled="loadingMore"
          data-suggestions-refresh
          @click="showOthers"
        >
          <AppIcon name="refresh-outline" :size="18" />
        </button>
        <DropdownMenu label="Suggestion options" title="Suggested for you" :width="280">
          <template #trigger="{ toggle: open, expanded }">
            <button
              type="button"
              aria-label="Suggestion options"
              aria-haspopup="menu"
              :aria-expanded="expanded"
              class="flex size-touch shrink-0 items-center justify-center rounded-full"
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
    </div>

    <AccountRow
      v-for="(account, index) in accounts"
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
      <button
        type="button"
        :aria-label="`Dismiss ${account.acct}`"
        title="Dismiss"
        class="-mr-3 flex size-touch shrink-0 items-center justify-center rounded-full text-mute hover:text-ink"
        data-suggestion-dismiss
        @click="dismiss(account, index)"
      >
        <AppIcon name="close" :size="16" />
      </button>
    </AccountRow>

    <p class="sr-only" aria-live="polite">{{ announcement }}</p>
  </section>
</template>
