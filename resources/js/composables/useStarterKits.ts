import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/vue-query'
import { computed, toValue, type MaybeRefOrGetter } from 'vue'
import { keys } from '@/api/keys'
import {
  addStarterKitAccount,
  createStarterKit,
  deleteStarterKit,
  fetchAccountStarterKits,
  fetchKitSuggestions,
  fetchStarterKit,
  followAllInKit,
  leaveStarterKit,
  removeStarterKitItem,
  searchKitPeople,
  unfollowInKit,
  updateStarterKit,
  type StarterKitInput,
} from '@/api/starterKits'
import { setFollowState } from '@/composables/useFollow'
import type { Account, Relationship, StarterKit, StarterKitDecision, StarterKitItemState } from '@/types/pixelfed'

export interface KitPick {
  account: Account
  decision: StarterKitDecision | null
  itemId: string | null
  state: StarterKitItemState | null
}

export interface SaveKitResult {
  kit: StarterKit
  failed: string[]
}

export function useStarterKit(id: MaybeRefOrGetter<string>) {
  return useQuery({
    queryKey: computed(() => keys.starterKit(toValue(id))),
    queryFn: () => fetchStarterKit(toValue(id)),
    staleTime: 30_000,
  })
}

export function useAccountStarterKits(
  accountId: MaybeRefOrGetter<string | undefined>,
  enabled: MaybeRefOrGetter<boolean> = true,
) {
  return useQuery({
    queryKey: computed(() => keys.accountStarterKits(toValue(accountId) ?? '')),
    queryFn: () => fetchAccountStarterKits(toValue(accountId) ?? ''),
    enabled: computed(() => !!toValue(accountId) && toValue(enabled)),
    staleTime: 30_000,
  })
}

export function useKitPeople(query: MaybeRefOrGetter<string>, kitId: MaybeRefOrGetter<string | null>) {
  return useQuery({
    queryKey: computed(() => keys.kitPeople(toValue(query).trim().toLowerCase(), toValue(kitId) ?? '')),
    queryFn: () => searchKitPeople(toValue(query).trim(), toValue(kitId)),
    enabled: computed(() => toValue(query).trim().length > 0),
    placeholderData: keepPreviousData,
    staleTime: 30_000,
  })
}

export function useKitSuggestions(kitId: MaybeRefOrGetter<string | null>, enabled: MaybeRefOrGetter<boolean> = true) {
  return useQuery({
    queryKey: computed(() => keys.kitSuggestions(toValue(kitId) ?? '')),
    queryFn: () => fetchKitSuggestions(toValue(kitId)),
    enabled: computed(() => toValue(enabled)),
    staleTime: 60_000,
  })
}

export function useSaveStarterKit() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: async ({
      id,
      input,
      picks,
      initial,
    }: {
      id: string | null
      input: Omit<StarterKitInput, 'account_ids'>
      picks: KitPick[]
      initial: KitPick[]
    }): Promise<SaveKitResult> => {
      if (!id) {
        const kit = await createStarterKit({ ...input, account_ids: picks.map((pick) => pick.account.id) })
        return { kit, failed: [] }
      }

      const kit = await updateStarterKit(id, input)
      const failed: string[] = []
      const keep = new Set(picks.map((pick) => pick.account.id))
      const before = new Set(initial.map((pick) => pick.account.id))

      for (const pick of initial) {
        if (!keep.has(pick.account.id) && pick.itemId) {
          try {
            await removeStarterKitItem(id, pick.itemId)
          } catch {
            failed.push(pick.account.acct)
          }
        }
      }

      for (const pick of picks) {
        if (!before.has(pick.account.id)) {
          try {
            await addStarterKitAccount(id, pick.account.id)
          } catch {
            failed.push(pick.account.acct)
          }
        }
      }

      return { kit, failed }
    },
    onSettled: () => {
      queryClient.invalidateQueries({ queryKey: keys.starterKits() })
      queryClient.invalidateQueries({ queryKey: keys.profiles() })
    },
  })
}

export function useDeleteStarterKit() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: (id: string) => deleteStarterKit(id),
    onSuccess: (_result, id) => {
      queryClient.removeQueries({ queryKey: keys.starterKit(id) })
      queryClient.invalidateQueries({ queryKey: keys.starterKits() })
      queryClient.invalidateQueries({ queryKey: keys.profiles() })
    },
  })
}

function applyRelationships(
  queryClient: ReturnType<typeof useQueryClient>,
  ids: string[],
  relationships: Record<string, Relationship | null | undefined>,
) {
  for (const id of ids) {
    const relationship = relationships[id]
    setFollowState(id, relationship ?? { following: false, requested: false })
    if (relationship) {
      queryClient.setQueryData(keys.relationship(id), relationship)
    } else {
      queryClient.invalidateQueries({ queryKey: keys.relationship(id) })
    }
  }
}

export function useFollowAllInKit(id: MaybeRefOrGetter<string>) {
  const queryClient = useQueryClient()

  const follow = useMutation({
    mutationFn: () => followAllInKit(toValue(id)),
    onSuccess: (result) => {
      applyRelationships(queryClient, [...result.followed, ...result.requested], result.relationships)
      queryClient.invalidateQueries({ queryKey: keys.starterKit(toValue(id)) })
    },
  })

  const undo = useMutation({
    mutationFn: (accountIds: string[]) => unfollowInKit(toValue(id), accountIds),
    onSuccess: (result, accountIds) => {
      applyRelationships(queryClient, accountIds, result.relationships)
      queryClient.invalidateQueries({ queryKey: keys.starterKit(toValue(id)) })
    },
  })

  return { follow, undo }
}

export function useLeaveStarterKit() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: ({ kitId, itemId }: { kitId: string; itemId: string }) => leaveStarterKit(kitId, itemId),
    onSuccess: (_result, { kitId }) => {
      queryClient.invalidateQueries({ queryKey: keys.starterKit(kitId) })
      queryClient.invalidateQueries({ queryKey: keys.notifications() })
    },
  })
}
