import { keepPreviousData, useInfiniteQuery, useMutation, useQuery, useQueryClient } from '@tanstack/vue-query'
import { computed, toValue, type MaybeRefOrGetter } from 'vue'
import { keys } from '@/api/keys'
import { removeFeaturedCollection } from '@/api/settings'
import {
  addStarterKitAccount,
  createStarterKit,
  deleteStarterKit,
  fetchAccountStarterKits,
  fetchKitPicker,
  fetchKitSuggestions,
  fetchStarterKit,
  fetchStarterKitBrowse,
  fetchStarterKitExplore,
  followAllInKit,
  leaveStarterKit,
  removeStarterKitItem,
  searchKitPeople,
  unfollowInKit,
  updateStarterKit,
  type StarterKitBrowseParams,
  type StarterKitInput,
} from '@/api/starterKits'
import { setFollowState } from '@/composables/useFollow'
import { refreshHomeFeed } from '@/composables/useTimeline'
import type {
  Account,
  Relationship,
  StarterKit,
  StarterKitDecision,
  StarterKitItemRef,
  StarterKitItemState,
  StarterKitPicker,
  StarterKitPickerKit,
  StarterKitScope,
} from '@/types/pixelfed'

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

const SYNC_POLL_MS = 2500
const SYNC_POLLS = 40
const LIST_POLL_MS = 3000
const LIST_POLLS = 10

export function useStarterKit(id: MaybeRefOrGetter<string>) {
  return useQuery({
    queryKey: computed(() => keys.starterKit(toValue(id))),
    queryFn: () => fetchStarterKit(toValue(id)),
    staleTime: 30_000,
    refetchInterval: (query) => {
      const state = query.state.data?.sync?.state
      return (state === 'filling' || state === 'checking') && query.state.dataUpdateCount < SYNC_POLLS
        ? SYNC_POLL_MS
        : false
    },
  })
}

export function useStarterKitExplore(scope: MaybeRefOrGetter<StarterKitScope>, languages: MaybeRefOrGetter<string[]>) {
  return useQuery({
    queryKey: computed(() => keys.kitExplore(toValue(scope), toValue(languages).join(','))),
    queryFn: () => fetchStarterKitExplore(toValue(scope), toValue(languages)),
    placeholderData: keepPreviousData,
    staleTime: 60_000,
  })
}

export function useStarterKitBrowse(
  params: MaybeRefOrGetter<StarterKitBrowseParams>,
  enabled: MaybeRefOrGetter<boolean> = true,
) {
  return useInfiniteQuery({
    queryKey: computed(() => keys.kitBrowse({ ...toValue(params), q: toValue(params).q.trim() })),
    queryFn: ({ pageParam }) => fetchStarterKitBrowse(toValue(params), pageParam),
    initialPageParam: 0,
    getNextPageParam: (last) => last.meta.next_offset ?? undefined,
    placeholderData: keepPreviousData,
    enabled: computed(() => toValue(enabled)),
    staleTime: 60_000,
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
    refetchInterval: (query) =>
      query.state.data?.meta.syncing && query.state.dataUpdateCount < LIST_POLLS ? LIST_POLL_MS : false,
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

export function useKitPicker(accountId: MaybeRefOrGetter<string>, enabled: MaybeRefOrGetter<boolean> = true) {
  return useQuery({
    queryKey: computed(() => keys.kitPicker(toValue(accountId))),
    queryFn: () => fetchKitPicker(toValue(accountId)),
    enabled: computed(() => !!toValue(accountId) && toValue(enabled)),
    staleTime: 30_000,
    retry: false,
  })
}

const ACTIVE_ITEM: StarterKitItemState[] = ['pending', 'accepted']

export function useKitPickerChange(accountId: MaybeRefOrGetter<string>) {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: async ({ kit, add }: { kit: StarterKitPickerKit; add: boolean }): Promise<StarterKitItemRef | null> => {
      if (add) {
        return addStarterKitAccount(kit.id, toValue(accountId))
      }
      if (kit.item) {
        await removeStarterKitItem(kit.id, kit.item.id)
      }
      return null
    },
    onSuccess: (item, { kit }) => {
      const was = kit.item && ACTIVE_ITEM.includes(kit.item.state) ? 1 : 0
      const now = item && ACTIVE_ITEM.includes(item.state) ? 1 : 0
      queryClient.setQueryData<StarterKitPicker>(keys.kitPicker(toValue(accountId)), (current) =>
        current?.kits
          ? {
              ...current,
              kits: current.kits.map((entry) =>
                entry.id === kit.id
                  ? {
                      ...entry,
                      item: item ? { id: item.id, state: item.state } : null,
                      item_count: Math.max(0, entry.item_count + now - was),
                    }
                  : entry,
              ),
            }
          : current,
      )
      queryClient.invalidateQueries({
        queryKey: keys.starterKits(),
        predicate: (query) => !query.queryKey.includes('picker'),
      })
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
      if (result.followed.length) {
        refreshHomeFeed(queryClient)
      }
    },
  })

  const undo = useMutation({
    mutationFn: (accountIds: string[]) => unfollowInKit(toValue(id), accountIds),
    onSuccess: (result, accountIds) => {
      applyRelationships(queryClient, accountIds, result.relationships)
      queryClient.invalidateQueries({ queryKey: keys.starterKit(toValue(id)) })
      if (result.unfollowed.length) {
        refreshHomeFeed(queryClient)
      }
    },
  })

  return { follow, undo }
}

export function useLeaveStarterKit() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: ({
      kitId,
      itemId,
      featureId,
    }: {
      kitId: string | null
      itemId?: string | null
      featureId?: string | null
    }) => (featureId ? removeFeaturedCollection(featureId) : leaveStarterKit(kitId ?? '', itemId ?? '')),
    onSuccess: (_result, { kitId, featureId }) => {
      if (kitId) {
        queryClient.invalidateQueries({ queryKey: keys.starterKit(kitId) })
      }
      if (featureId) {
        queryClient.invalidateQueries({ queryKey: keys.settingsList('privacy', 'featured') })
      }
      queryClient.invalidateQueries({ queryKey: keys.notifications() })
    },
  })
}
