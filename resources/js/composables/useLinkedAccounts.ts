import { useMutation, useQuery, useQueryClient } from '@tanstack/vue-query'
import { computed, ref } from 'vue'
import { keys } from '@/api/keys'
import { fetchLinkedAccounts, removeLinkedAccount, switchLinkedAccount, type LinkedAccount } from '@/api/linkedAccounts'
import { useSession } from '@/composables/useSession'
import { appConfig } from '@/lib/config'
import { getErrorMessage, getErrorStatus } from '@/lib/http'

export const SWITCHED_KEY = 'pf:switched-account'

const switching = ref<string | null>(null)

function rememberSwitch(username: string | null) {
  if (!username) {
    return
  }
  try {
    sessionStorage.setItem(SWITCHED_KEY, username)
  } catch {
    return
  }
}

function goHome(username: string | null) {
  rememberSwitch(username)
  window.location.assign('/')
}

export function addAccountUrl(account?: LinkedAccount): string {
  return account ? `/login?add=1&account=${encodeURIComponent(account.id)}` : '/login?add=1'
}

export function takeSwitchedNotice(): string | null {
  try {
    const name = sessionStorage.getItem(SWITCHED_KEY)
    sessionStorage.removeItem(SWITCHED_KEY)
    return name
  } catch {
    return null
  }
}

export function useLinkedAccounts() {
  const queryClient = useQueryClient()
  const { user } = useSession()

  const query = useQuery({
    queryKey: keys.linkedAccounts(),
    queryFn: fetchLinkedAccounts,
    enabled: computed(() => !appConfig.guest && !!user.value),
    staleTime: 60_000,
    refetchInterval: (current) => ((current.state.data?.accounts.length ?? 0) > 1 ? 120_000 : false),
    refetchIntervalInBackground: false,
  })

  const accounts = computed(() => query.data.value?.accounts ?? [])
  const active = computed(() => accounts.value.find((account) => account.is_active) ?? null)
  const others = computed(() => accounts.value.filter((account) => !account.is_active))
  const othersUnread = computed(() => others.value.reduce((total, account) => total + (account.unread ?? 0), 0))
  const canAdd = computed(() => query.data.value?.can_add ?? true)
  const error = ref('')

  const switchMutation = useMutation({
    mutationFn: (account: LinkedAccount) => switchLinkedAccount(account.id),
    onMutate: (account) => {
      switching.value = account.id
      error.value = ''
    },
    onSuccess: (data) => {
      queryClient.clear()
      goHome(data.active?.username ?? null)
    },
    onError: (failure, account) => {
      switching.value = null
      if (getErrorStatus(failure) === 409) {
        window.location.assign(addAccountUrl(account))
        return
      }
      error.value = getErrorMessage(failure, 'Could not switch accounts.')
      queryClient.invalidateQueries({ queryKey: keys.linkedAccounts() })
    },
  })

  const removeMutation = useMutation({
    mutationFn: (account: LinkedAccount) => removeLinkedAccount(account.id),
    onSuccess: (data) => {
      queryClient.clear()
      goHome(data.logged_in ? (data.active?.username ?? null) : null)
    },
    onError: (failure) => {
      error.value = getErrorMessage(failure, 'Could not log out of this account.')
    },
  })

  function switchTo(account: LinkedAccount) {
    if (account.is_active || switching.value) {
      return
    }
    if (account.needs_login) {
      window.location.assign(addAccountUrl(account))
      return
    }
    switchMutation.mutate(account)
  }

  function logoutCurrent() {
    if (active.value) {
      removeMutation.mutate(active.value)
    }
  }

  return {
    query,
    accounts,
    active,
    others,
    othersUnread,
    canAdd,
    error,
    switching: computed(() => switching.value),
    leaving: removeMutation.isPending,
    switchTo,
    logoutCurrent,
  }
}
