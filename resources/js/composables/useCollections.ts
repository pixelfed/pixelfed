import { useInfiniteQuery, useMutation, useQuery, useQueryClient, type InfiniteData } from '@tanstack/vue-query'
import { computed, toValue, type MaybeRefOrGetter } from 'vue'
import {
  addCollectionItems,
  createCollection,
  deleteCollection,
  fetchAccountCollections,
  fetchCollectedBy,
  fetchCollection,
  fetchCollectionItems,
  fetchSelfCollections,
  fetchStatusCollections,
  pinCollection,
  removeCollectionItem,
  removeFromAllCollections,
  removeFromCollection,
  unpinCollection,
  updateCollection,
  updateStatusCollections,
  type CollectionInput,
  type StatusCollectionsPage,
} from '@/api/collections'
import { keys } from '@/api/keys'
import type { Collection, CollectionItem, CollectionSort, CursorPage } from '@/types/pixelfed'
import type { AccountSettings } from '@/types/settings'
import { withDisplay } from '@/utils/profileDisplay'

export function useAccountCollections(accountId: MaybeRefOrGetter<string | undefined>) {
  return useInfiniteQuery({
    queryKey: computed(() => keys.accountCollections(toValue(accountId) ?? '')),
    queryFn: ({ pageParam }) => fetchAccountCollections(toValue(accountId) ?? '', pageParam),
    initialPageParam: null as string | null,
    getNextPageParam: (lastPage) => lastPage.meta.next_cursor,
    enabled: computed(() => !!toValue(accountId)),
  })
}

export function useSelfCollections(enabled: MaybeRefOrGetter<boolean> = true) {
  return useQuery({
    queryKey: keys.selfCollections(),
    queryFn: fetchSelfCollections,
    enabled: computed(() => toValue(enabled)),
    staleTime: 60_000,
  })
}

export function useCollection(id: MaybeRefOrGetter<string>) {
  return useQuery({
    queryKey: computed(() => keys.collection(toValue(id))),
    queryFn: () => fetchCollection(toValue(id)),
    staleTime: 60_000,
  })
}

export function useCollectionItems(
  id: MaybeRefOrGetter<string>,
  sort: MaybeRefOrGetter<CollectionSort | null>,
  enabled: MaybeRefOrGetter<boolean> = true,
) {
  return useInfiniteQuery({
    queryKey: computed(() => keys.collectionItems(toValue(id), toValue(sort) ?? 'default')),
    queryFn: ({ pageParam }) => fetchCollectionItems(toValue(id), toValue(sort), pageParam),
    initialPageParam: null as string | null,
    getNextPageParam: (lastPage) => lastPage.meta.next_cursor,
    enabled: computed(() => toValue(enabled)),
  })
}

export function useSaveCollection() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: ({ id, input }: { id?: string; input: CollectionInput }) =>
      id ? updateCollection(id, input) : createCollection(input),
    onSuccess: (collection) => {
      queryClient.setQueryData(keys.collection(collection.id), collection)
      queryClient.invalidateQueries({ queryKey: keys.collections() })
    },
  })
}

export function useDeleteCollection() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: (collection: Collection) => deleteCollection(collection.id),
    onSuccess: (_result, collection) => {
      queryClient.removeQueries({ queryKey: keys.collection(collection.id) })
      queryClient.invalidateQueries({ queryKey: keys.collections() })
    },
  })
}

function dropItems(queryClient: ReturnType<typeof useQueryClient>, collectionId: string, statusIds: string[]) {
  queryClient.setQueriesData<InfiniteData<CursorPage<CollectionItem>, string | null>>(
    { queryKey: [...keys.collection(collectionId), 'items'] },
    (data) =>
      data
        ? {
            ...data,
            pages: data.pages.map((page) => ({
              ...page,
              data: page.data.filter((item) => !statusIds.includes(item.status.id)),
            })),
          }
        : data,
  )
}

export function useAddCollectionItems(collectionId: MaybeRefOrGetter<string>) {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: (statusIds: string[]) => addCollectionItems(toValue(collectionId), statusIds),
    onSuccess: (result) => {
      queryClient.setQueryData(keys.collection(result.collection.id), result.collection)
      queryClient.invalidateQueries({ queryKey: keys.collections() })
    },
  })
}

export function useRemoveCollectionItems(collectionId: MaybeRefOrGetter<string>) {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: async (statusIds: string[]) => {
      let collection: Collection | null = null
      for (const statusId of statusIds) {
        const result = await removeCollectionItem(toValue(collectionId), statusId)
        collection = result.collection
      }
      return collection
    },
    onSuccess: (collection, statusIds) => {
      dropItems(queryClient, toValue(collectionId), statusIds)
      if (collection) {
        queryClient.setQueryData(keys.collection(collection.id), collection)
      }
      queryClient.invalidateQueries({ queryKey: keys.accountCollections(collection?.account.id ?? '') })
      queryClient.invalidateQueries({ queryKey: keys.selfCollections() })
    },
  })
}

export function useStatusCollections(statusId: MaybeRefOrGetter<string>, enabled: MaybeRefOrGetter<boolean> = true) {
  return useInfiniteQuery({
    queryKey: computed(() => keys.statusCollections(toValue(statusId))),
    queryFn: ({ pageParam }) => fetchStatusCollections(toValue(statusId), pageParam),
    initialPageParam: null as string | null,
    getNextPageParam: (lastPage) => lastPage.meta.next_cursor,
    enabled: computed(() => toValue(enabled)),
    staleTime: 0,
  })
}

export function useToggleStatusCollection(statusId: MaybeRefOrGetter<string>) {
  const queryClient = useQueryClient()
  const key = () => keys.statusCollections(toValue(statusId))

  function mark(collectionId: string, contains: boolean) {
    queryClient.setQueryData<InfiniteData<StatusCollectionsPage, string | null>>(key(), (data) =>
      data
        ? {
            ...data,
            pages: data.pages.map((page) => ({
              ...page,
              data: page.data.map((entry) =>
                entry.id === collectionId
                  ? { ...entry, contains, post_count: Math.max(0, entry.post_count + (contains ? 1 : -1)) }
                  : entry,
              ),
            })),
          }
        : data,
    )
  }

  return useMutation({
    mutationFn: ({ collection, add }: { collection: Collection; add: boolean }) =>
      updateStatusCollections(toValue(statusId), add ? { add: [collection.id] } : { remove: [collection.id] }),
    onMutate: ({ collection, add }) => {
      mark(collection.id, add)
    },
    onError: (_error, { collection, add }) => {
      mark(collection.id, !add)
    },
    onSettled: (_result, _error, { collection }) => {
      queryClient.invalidateQueries({ queryKey: keys.collection(collection.id) })
      queryClient.invalidateQueries({ queryKey: keys.accountCollections(collection.account.id) })
      queryClient.invalidateQueries({ queryKey: keys.selfCollections() })
    },
  })
}

export function useCollectedBy(statusId: MaybeRefOrGetter<string>, enabled: MaybeRefOrGetter<boolean> = true) {
  return useInfiniteQuery({
    queryKey: computed(() => keys.collectedBy(toValue(statusId))),
    queryFn: ({ pageParam }) => fetchCollectedBy(toValue(statusId), pageParam),
    initialPageParam: null as string | null,
    getNextPageParam: (lastPage) => lastPage.meta.next_cursor,
    enabled: computed(() => toValue(enabled)),
    staleTime: 0,
  })
}

export function useRemoveFromCollections(statusId: MaybeRefOrGetter<string>) {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: (collection: Pick<Collection, 'id'> | 'all') =>
      collection === 'all'
        ? removeFromAllCollections(toValue(statusId))
        : removeFromCollection(toValue(statusId), collection.id),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: keys.collections() })
    },
  })
}

export function usePinCollection() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: ({ id, pin }: { id: string; pin: boolean }) => (pin ? pinCollection(id) : unpinCollection(id)),
    onSuccess: (result) => {
      queryClient.setQueryData<Collection>(keys.collection(result.id), (old) =>
        old ? { ...old, pinned: result.pinned } : old,
      )
      queryClient.setQueryData<AccountSettings>(keys.settings('account'), (old) =>
        old
          ? {
              ...old,
              profile_display: { ...withDisplay(old.profile_display), pinned_collections: result.pinned_collections },
            }
          : old,
      )
      queryClient.invalidateQueries({ queryKey: keys.profiles() })
    },
  })
}
