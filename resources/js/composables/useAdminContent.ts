import {
  keepPreviousData,
  useInfiniteQuery,
  useMutation,
  useQuery,
  useQueryClient,
  type InfiniteData,
} from '@tanstack/vue-query'
import { computed, toValue, type MaybeRefOrGetter } from 'vue'
import {
  actOnGroup,
  actOnPost,
  actOnStarterKit,
  browseRemoteEmoji,
  bulkAccountContent,
  clearGroupImages,
  closeStarterKitReports,
  copyGroupImages,
  copyEmoji,
  deleteEmoji,
  dismissEmojiStorage,
  fetchAccountContent,
  fetchAccountConversation,
  fetchAccountMessages,
  fetchEmoji,
  fetchEmojiStorage,
  fetchGroups,
  fetchHashtags,
  fetchPost,
  fetchPosts,
  fetchStarterKitReports,
  fetchStarterKits,
  fetchStories,
  importRemoteEmoji,
  removeAccountMessage,
  removeStory,
  restoreStory,
  runEmojiStorage,
  unblockStarterKitServer,
  unlockAccountConversation,
  updateEmoji,
  updateEmojiLimits,
  updateEmojiSettings,
  updateGroupSettings,
  updateHashtag,
  updateStarterKitPicks,
  updateStarterKitSettings,
  updateStorySettings,
  uploadEmoji,
} from '@/api/admin'
import { keys } from '@/api/keys'
import type {
  AccountContentAction,
  AccountContentItem,
  AccountContentPage,
  AccountContentParams,
  AccountConversationPage,
  AccountMessageUnlockInput,
  AccountScope,
  AdminGroup,
  AdminHashtag,
  AdminPostDetail,
  EmojiFilter,
  EmojiStorage,
  GroupAction,
  GroupFilter,
  GroupImageStats,
  GroupScope,
  GroupsPage,
  HashtagFilter,
  HashtagFlags,
  HashtagSort,
  HashtagsPage,
  PostAction,
  PostFilter,
  PostsPage,
  RemoteGroupFilter,
  StarterKitAction,
  StarterKitFilter,
  StarterKitsPage,
  StoriesPage,
  StoryFilter,
} from '@/types/admin'

export function usePosts(filter: MaybeRefOrGetter<PostFilter>, q: MaybeRefOrGetter<string>) {
  return useInfiniteQuery({
    queryKey: computed(() => keys.adminPostList(toValue(filter), toValue(q))),
    queryFn: ({ pageParam }) => fetchPosts(toValue(filter), toValue(q), pageParam),
    initialPageParam: null as string | null,
    getNextPageParam: (last) => last.meta.next_max_id ?? undefined,
    staleTime: 30_000,
    placeholderData: (previous) => previous,
  })
}

export function useAccountContent(
  scope: MaybeRefOrGetter<AccountScope>,
  id: MaybeRefOrGetter<string>,
  params: MaybeRefOrGetter<AccountContentParams>,
) {
  return useInfiniteQuery({
    queryKey: computed(() => {
      const current = toValue(params)
      return keys.adminAccountContentList(
        toValue(scope),
        toValue(id),
        current.type,
        current.filters.join(','),
        current.q,
        current.since,
      )
    }),
    queryFn: ({ pageParam }) => fetchAccountContent(toValue(scope), toValue(id), toValue(params), pageParam),
    initialPageParam: null as string | null,
    getNextPageParam: (last) => last.meta.next_cursor ?? undefined,
    staleTime: 30_000,
    placeholderData: (previous) => previous,
  })
}

export function useAccountContentBulk(scope: MaybeRefOrGetter<AccountScope>, id: MaybeRefOrGetter<string>) {
  const queryClient = useQueryClient()

  const patch = (item: AccountContentItem, sensitive: boolean): AccountContentItem => ({
    ...item,
    sensitive,
    actions: item.actions.map((action) =>
      action === 'cw' || action === 'uncw' ? (sensitive ? 'uncw' : 'cw') : action,
    ),
  })

  return useMutation({
    mutationFn: ({ action, items }: { action: AccountContentAction; items: string[] }) =>
      bulkAccountContent(toValue(scope), toValue(id), action, items),
    onSuccess: (_result, { action, items }) => {
      const touched = new Set(items)
      const queryKey = keys.adminAccountContent(toValue(scope), toValue(id))
      queryClient.setQueriesData<InfiniteData<AccountContentPage>>({ queryKey }, (data) =>
        data
          ? {
              ...data,
              pages: data.pages.map((page) => ({
                ...page,
                data:
                  action === 'remove'
                    ? page.data.filter((item) => !touched.has(item.key))
                    : page.data.map((item) => (touched.has(item.key) ? patch(item, action === 'cw') : item)),
              })),
            }
          : data,
      )
      void Promise.all([
        queryClient.invalidateQueries({ queryKey, refetchType: 'none' }),
        queryClient.invalidateQueries({ queryKey: keys.adminPosts(), refetchType: 'none' }),
        queryClient.invalidateQueries({ queryKey: keys.adminUsers(), refetchType: 'none' }),
        queryClient.invalidateQueries({ queryKey: keys.adminRemoteAccounts(), refetchType: 'none' }),
        queryClient.invalidateQueries({ queryKey: keys.adminReports() }),
        queryClient.invalidateQueries({ queryKey: keys.adminCounts() }),
      ])
    },
  })
}

export function useAccountMessages(
  scope: MaybeRefOrGetter<AccountScope>,
  id: MaybeRefOrGetter<string>,
  enabled: MaybeRefOrGetter<boolean> = true,
) {
  return useInfiniteQuery({
    queryKey: computed(() => keys.adminAccountMessageList(toValue(scope), toValue(id))),
    queryFn: ({ pageParam }) => fetchAccountMessages(toValue(scope), toValue(id), pageParam),
    initialPageParam: 1,
    getNextPageParam: (last) => (last.meta.has_more ? last.meta.page + 1 : undefined),
    enabled: computed(() => toValue(enabled)),
    staleTime: 15_000,
  })
}

export function useAccountConversation(
  scope: MaybeRefOrGetter<AccountScope>,
  id: MaybeRefOrGetter<string>,
  conversationId: MaybeRefOrGetter<string | null>,
) {
  return useInfiniteQuery({
    queryKey: computed(() => keys.adminAccountConversation(toValue(scope), toValue(id), toValue(conversationId) ?? '')),
    queryFn: ({ pageParam }) =>
      fetchAccountConversation(toValue(scope), toValue(id), toValue(conversationId) ?? '', pageParam),
    initialPageParam: null as string | null,
    getNextPageParam: (last) => last.meta.before ?? undefined,
    enabled: computed(() => !!toValue(conversationId)),
    retry: false,
    staleTime: 15_000,
  })
}

export function useUnlockConversation(scope: MaybeRefOrGetter<AccountScope>, id: MaybeRefOrGetter<string>) {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: ({ conversationId, input }: { conversationId: string; input: AccountMessageUnlockInput }) =>
      unlockAccountConversation(toValue(scope), toValue(id), conversationId, input),
    onSuccess: (_result, { conversationId }) => {
      queryClient.removeQueries({
        queryKey: keys.adminAccountConversation(toValue(scope), toValue(id), conversationId),
      })
      void queryClient.invalidateQueries({ queryKey: keys.adminAccountMessageList(toValue(scope), toValue(id)) })
    },
  })
}

export function useRemoveAccountMessage(scope: MaybeRefOrGetter<AccountScope>, id: MaybeRefOrGetter<string>) {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: ({ conversationId, messageId }: { conversationId: string; messageId: string }) =>
      removeAccountMessage(toValue(scope), toValue(id), conversationId, messageId),
    onSuccess: (_result, { conversationId, messageId }) => {
      queryClient.setQueryData<InfiniteData<AccountConversationPage>>(
        keys.adminAccountConversation(toValue(scope), toValue(id), conversationId),
        (data) =>
          data
            ? {
                ...data,
                pages: data.pages.map((page) => ({
                  ...page,
                  messages: page.messages.filter((message) => message.id !== messageId),
                })),
              }
            : data,
      )
      void Promise.all([
        queryClient.invalidateQueries({ queryKey: keys.adminAccountMessageList(toValue(scope), toValue(id)) }),
        queryClient.invalidateQueries({
          queryKey: keys.adminAccountContent(toValue(scope), toValue(id)),
          refetchType: 'none',
        }),
        queryClient.invalidateQueries({ queryKey: keys.adminReports() }),
        queryClient.invalidateQueries({ queryKey: keys.adminCounts() }),
      ])
    },
  })
}

export function usePost(id: MaybeRefOrGetter<string | null>) {
  return useQuery({
    queryKey: computed(() => keys.adminPost(toValue(id) ?? '')),
    queryFn: () => fetchPost(toValue(id) ?? ''),
    enabled: computed(() => !!toValue(id)),
    staleTime: 30_000,
    retry: false,
  })
}

export function usePostAction() {
  const queryClient = useQueryClient()

  const patchTiles = (update: (page: PostsPage) => PostsPage) => {
    queryClient.setQueriesData<InfiniteData<PostsPage>>({ queryKey: [...keys.adminPosts(), 'list'] }, (data) =>
      data ? { ...data, pages: data.pages.map(update) } : data,
    )
  }

  return useMutation({
    mutationFn: ({ id, action }: { id: string; action: PostAction }) => actOnPost(id, action),
    onSuccess: (result, { id }) => {
      if ('deleted' in result) {
        queryClient.removeQueries({ queryKey: keys.adminPost(id) })
        patchTiles((page) => ({ ...page, data: page.data.filter((tile) => tile.id !== id) }))
      } else {
        const detail = result as AdminPostDetail
        queryClient.setQueryData(keys.adminPost(id), detail)
        patchTiles((page) => ({
          ...page,
          data: page.data.map((tile) => (tile.id === id ? { ...tile, sensitive: detail.sensitive } : tile)),
        }))
      }
      void Promise.all([
        queryClient.invalidateQueries({ queryKey: [...keys.adminPosts(), 'list'], refetchType: 'none' }),
        queryClient.invalidateQueries({ queryKey: keys.adminReports() }),
        queryClient.invalidateQueries({ queryKey: keys.adminCounts() }),
        queryClient.invalidateQueries({ queryKey: keys.adminOverview() }),
      ])
    },
  })
}

export function useHashtags(
  filter: MaybeRefOrGetter<HashtagFilter>,
  sort: MaybeRefOrGetter<HashtagSort>,
  q: MaybeRefOrGetter<string>,
  page: MaybeRefOrGetter<number>,
) {
  return useQuery({
    queryKey: computed(() => keys.adminHashtagList(toValue(filter), toValue(sort), toValue(q), toValue(page))),
    queryFn: () => fetchHashtags(toValue(filter), toValue(sort), toValue(q), toValue(page)),
    staleTime: 30_000,
    placeholderData: keepPreviousData,
  })
}

export function useUpdateHashtag() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: ({ id, flags }: { id: string; flags: HashtagFlags }) => updateHashtag(id, flags),
    onSuccess: (tag: AdminHashtag) => {
      queryClient.setQueriesData<HashtagsPage>({ queryKey: [...keys.adminHashtags(), 'list'] }, (data) =>
        data ? { ...data, data: data.data.map((item) => (item.id === tag.id ? tag : item)) } : data,
      )
      void queryClient.invalidateQueries({ queryKey: keys.adminHashtags(), refetchType: 'none' })
    },
  })
}

export function useEmoji(
  filter: MaybeRefOrGetter<EmojiFilter>,
  category: MaybeRefOrGetter<string | null>,
  q: MaybeRefOrGetter<string>,
  page: MaybeRefOrGetter<number>,
) {
  return useQuery({
    queryKey: computed(() => keys.adminEmojiList(toValue(filter), toValue(category) ?? '', toValue(q), toValue(page))),
    queryFn: () => fetchEmoji(toValue(filter), toValue(category), toValue(q), toValue(page)),
    staleTime: 30_000,
    placeholderData: keepPreviousData,
  })
}

function useEmojiChanged() {
  const queryClient = useQueryClient()

  return () => queryClient.invalidateQueries({ queryKey: keys.adminEmoji() })
}

export function useUploadEmoji() {
  const changed = useEmojiChanged()

  return useMutation({
    mutationFn: uploadEmoji,
    onSuccess: () => {
      void changed()
    },
  })
}

export function useUpdateEmoji() {
  const changed = useEmojiChanged()

  return useMutation({
    mutationFn: ({ id, input }: { id: string; input: Parameters<typeof updateEmoji>[1] }) => updateEmoji(id, input),
    onSuccess: () => {
      void changed()
    },
  })
}

export function useDeleteEmoji() {
  const changed = useEmojiChanged()

  return useMutation({
    mutationFn: (id: string) => deleteEmoji(id),
    onSuccess: () => {
      void changed()
    },
  })
}

export function useCopyEmoji() {
  const changed = useEmojiChanged()

  return useMutation({
    mutationFn: ({ id, shortcode, shrink }: { id: string; shortcode?: string; shrink?: boolean }) =>
      copyEmoji(id, shortcode, shrink),
    onSuccess: () => {
      void changed()
    },
  })
}

export function useBrowseRemoteEmoji() {
  return useMutation({ mutationFn: browseRemoteEmoji })
}

export function useImportRemoteEmoji() {
  const changed = useEmojiChanged()

  return useMutation({
    mutationFn: importRemoteEmoji,
    onSuccess: (result) => {
      if (result.added) {
        void changed()
      }
    },
  })
}

export function useEmojiSettings() {
  const changed = useEmojiChanged()

  return useMutation({
    mutationFn: (enabled: boolean) => updateEmojiSettings(enabled),
    onSuccess: () => {
      void changed()
    },
  })
}

export function useEmojiStorage(enabled: MaybeRefOrGetter<boolean>) {
  return useQuery({
    queryKey: keys.adminEmojiStorage(),
    queryFn: fetchEmojiStorage,
    enabled: computed(() => toValue(enabled)),
    staleTime: 5_000,
    refetchInterval: (query) => (query.state.data?.run?.state === 'running' ? 1_500 : false),
  })
}

function useStorageChanged() {
  const queryClient = useQueryClient()

  return (data: EmojiStorage) => {
    queryClient.setQueryData(keys.adminEmojiStorage(), data)
    void queryClient.invalidateQueries({ queryKey: keys.adminEmoji(), refetchType: 'active' })
  }
}

export function useRunEmojiStorage() {
  const changed = useStorageChanged()

  return useMutation({
    mutationFn: runEmojiStorage,
    onSuccess: changed,
  })
}

export function useDismissEmojiStorage() {
  const changed = useStorageChanged()

  return useMutation({
    mutationFn: dismissEmojiStorage,
    onSuccess: changed,
  })
}

export function useEmojiLimits() {
  const changed = useEmojiChanged()

  return useMutation({
    mutationFn: updateEmojiLimits,
    onSuccess: () => {
      void changed()
    },
  })
}

export function useStories(filter: MaybeRefOrGetter<StoryFilter>, page: MaybeRefOrGetter<number>) {
  return useQuery({
    queryKey: computed(() => keys.adminStoryList(toValue(filter), toValue(page))),
    queryFn: () => fetchStories(toValue(filter), toValue(page)),
    staleTime: 20_000,
    refetchInterval: 60_000,
    refetchIntervalInBackground: false,
    placeholderData: keepPreviousData,
  })
}

export function useRemoveStory() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: (id: string) => removeStory(id),
    onSuccess: (_result, id) => {
      queryClient.setQueriesData<StoriesPage>({ queryKey: [...keys.adminStories(), 'list'] }, (data) =>
        data
          ? {
              ...data,
              data: data.data.filter((story) => story.id !== id),
              stats: { ...data.stats, live: Math.max(0, data.stats.live - 1) },
            }
          : data,
      )
      void queryClient.invalidateQueries({ queryKey: keys.adminStories(), refetchType: 'none' })
    },
  })
}

export function useRestoreStory() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: (id: string) => restoreStory(id),
    onSettled: () => {
      void queryClient.invalidateQueries({ queryKey: keys.adminStories() })
    },
  })
}

export function useStorySettings() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: updateStorySettings,
    onSuccess: (settings) => {
      queryClient.setQueriesData<StoriesPage>({ queryKey: [...keys.adminStories(), 'list'] }, (data) =>
        data ? { ...data, settings } : data,
      )
      void queryClient.invalidateQueries({ queryKey: keys.adminStories() })
    },
  })
}

export function useGroups(
  scope: MaybeRefOrGetter<GroupScope>,
  filter: MaybeRefOrGetter<GroupFilter | RemoteGroupFilter>,
  q: MaybeRefOrGetter<string>,
  page: MaybeRefOrGetter<number>,
) {
  return useQuery({
    queryKey: computed(() => keys.adminGroupList(toValue(scope), toValue(filter), toValue(q), toValue(page))),
    queryFn: () => fetchGroups(toValue(scope), toValue(filter), toValue(q), toValue(page)),
    staleTime: 30_000,
    placeholderData: keepPreviousData,
  })
}

export function useGroupAction() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: ({ id, action }: { id: string; action: GroupAction }) => actOnGroup(id, action),
    onSuccess: (group: AdminGroup) => {
      queryClient.setQueriesData<GroupsPage>({ queryKey: [...keys.adminGroups(), 'list'] }, (data) =>
        data ? { ...data, data: data.data.map((item) => (item.id === group.id ? group : item)) } : data,
      )
      void queryClient.invalidateQueries({ queryKey: keys.adminGroups(), refetchType: 'none' })
    },
  })
}

export function useGroupImages() {
  const queryClient = useQueryClient()
  const onSuccess = (images: GroupImageStats) => {
    queryClient.setQueriesData<GroupsPage>({ queryKey: [...keys.adminGroups(), 'list'] }, (data) =>
      data ? { ...data, settings: { ...data.settings, images } } : data,
    )
  }

  return {
    copy: useMutation({ mutationFn: copyGroupImages, onSuccess }),
    clear: useMutation({ mutationFn: clearGroupImages, onSuccess }),
  }
}

export function useStarterKits(
  filter: MaybeRefOrGetter<StarterKitFilter>,
  q: MaybeRefOrGetter<string>,
  page: MaybeRefOrGetter<number>,
) {
  return useQuery({
    queryKey: computed(() => keys.adminStarterKitList(toValue(filter), toValue(q), toValue(page))),
    queryFn: () => fetchStarterKits(toValue(filter), toValue(q), toValue(page)),
    staleTime: 30_000,
    placeholderData: keepPreviousData,
  })
}

export function useStarterKitAction() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: ({ id, action }: { id: string; action: StarterKitAction }) => actOnStarterKit(id, action),
    onSuccess: (result) => {
      queryClient.setQueriesData<StarterKitsPage>({ queryKey: [...keys.adminStarterKits(), 'list'] }, (data) => {
        if (!data) {
          return data
        }
        if ('removed' in result) {
          return { ...data, data: data.data.filter((item) => item.id !== result.id) }
        }
        return { ...data, data: data.data.map((item) => (item.id === result.id ? result : item)) }
      })
      void queryClient.invalidateQueries({ queryKey: keys.adminStarterKits() })
    },
  })
}

export function useStarterKitReports(id: MaybeRefOrGetter<string | null>) {
  return useQuery({
    queryKey: computed(() => keys.adminStarterKitReports(toValue(id) ?? '')),
    queryFn: () => fetchStarterKitReports(toValue(id) ?? ''),
    enabled: computed(() => !!toValue(id)),
    staleTime: 0,
  })
}

export function useCloseStarterKitReports() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: (id: string) => closeStarterKitReports(id),
    onSuccess: (kit) => {
      queryClient.setQueriesData<StarterKitsPage>({ queryKey: [...keys.adminStarterKits(), 'list'] }, (data) =>
        data ? { ...data, data: data.data.map((item) => (item.id === kit.id ? kit : item)) } : data,
      )
      void queryClient.invalidateQueries({ queryKey: keys.adminStarterKits() })
    },
  })
}

export function useStarterKitPicks() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: (ids: string[]) => updateStarterKitPicks(ids),
    onSuccess: ({ picks }) => {
      queryClient.setQueriesData<StarterKitsPage>({ queryKey: [...keys.adminStarterKits(), 'list'] }, (data) =>
        data
          ? {
              ...data,
              picks,
              data: data.data.map((item) => ({ ...item, picked: picks.some((pick) => pick.id === item.id) })),
            }
          : data,
      )
      void queryClient.invalidateQueries({ queryKey: keys.adminStarterKits() })
    },
  })
}

export function useStarterKitSettings() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: updateStarterKitSettings,
    onSuccess: (settings) => {
      queryClient.setQueriesData<StarterKitsPage>({ queryKey: [...keys.adminStarterKits(), 'list'] }, (data) =>
        data ? { ...data, settings } : data,
      )
    },
  })
}

export function useUnblockStarterKitServer() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: (domain: string) => unblockStarterKitServer(domain),
    onSuccess: (settings) => {
      queryClient.setQueriesData<StarterKitsPage>({ queryKey: [...keys.adminStarterKits(), 'list'] }, (data) =>
        data ? { ...data, settings } : data,
      )
      void queryClient.invalidateQueries({ queryKey: keys.adminStarterKits() })
    },
  })
}

export function useGroupSettings() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: updateGroupSettings,
    onSuccess: (settings) => {
      queryClient.setQueriesData<GroupsPage>({ queryKey: [...keys.adminGroups(), 'list'] }, (data) =>
        data ? { ...data, settings } : data,
      )
    },
  })
}
