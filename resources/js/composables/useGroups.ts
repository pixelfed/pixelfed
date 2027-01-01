import {
  keepPreviousData,
  useInfiniteQuery,
  useMutation,
  useQuery,
  useQueryClient,
  type InfiniteData,
  type QueryClient,
  type QueryKey,
} from '@tanstack/vue-query'
import { isAxiosError } from 'axios'
import { computed, toValue, type MaybeRefOrGetter } from 'vue'
import {
  cancelGroupRequest,
  createGroup,
  createGroupComment,
  createGroupPost,
  deleteGroupComment,
  deleteGroupPost,
  endGroupPoll,
  fetchDiscoverGroups,
  fetchDiscoverTopics,
  fetchGroup,
  fetchGroupComment,
  fetchGroupCommentLikes,
  fetchGroupComments,
  fetchGroupHistory,
  fetchGroupMedia,
  fetchGroupMembers,
  fetchGroupPost,
  fetchGroupPinned,
  fetchGroupPollVoters,
  fetchGroupPostLikes,
  fetchGroupPosts,
  fetchGroupRequests,
  fetchGroupsConfig,
  fetchGroupsFeed,
  fetchGroupsFeedLayout,
  fetchGroupStaff,
  fetchGroupTopicPosts,
  fetchGroupTopics,
  fetchSimilarGroupPosts,
  fetchGrowingGroups,
  fetchMyGroups,
  fetchYourGroups,
  handleGroupRequest,
  hideDiscoverGroup,
  joinGroup,
  leaveGroup,
  likeGroupComment,
  likeGroupPost,
  markGroupsSeen,
  previewGroupDraft,
  searchGroupPosts,
  searchGroups,
  setGroupPostLocked,
  setGroupPostPinned,
  unhideDiscoverGroup,
  updateGroupComment,
  voteGroupPoll,
  updateGroupPost,
  updateGroupsFeedLayout,
  type GroupSort,
} from '@/api/groups'
import { keys } from '@/api/keys'
import type { CommentFocusTarget } from '@/composables/useCommentFocus'
import { useGroupsPrefs } from '@/composables/useGroupsPrefs'
import { useQuietLanguage } from '@/composables/usePostLanguage'
import { useToast } from '@/composables/useToast'
import type {
  Group,
  GroupComment,
  GroupCommentEditInput,
  GroupCommentInput,
  GroupCommentSort,
  GroupEditKind,
  GroupFeedLayout,
  GroupInput,
  GroupMember,
  GroupPoll,
  GroupPost,
  GroupPostEditInput,
  GroupPostInput,
  GroupRanking,
  GroupScope,
  YourGroup,
} from '@/types/groups'
import type { CursorPage, SearchResults } from '@/types/pixelfed'
import { SIMILAR_MIN_WORDS, searchWords, type GroupSearchParams } from '@/utils/groupSearch'

type Pages<T> = InfiniteData<CursorPage<T>, string | null>

const POST_LISTS = ['posts', 'media', 'topic', 'search']
export const FEED_COMMENT_STEP = 5

function nextCursor<T>(page: CursorPage<T>): string | null {
  return page.meta.next_cursor
}

function isPostList(key: QueryKey, groupId: string): boolean {
  if (key[1] !== 'groups') {
    return false
  }
  return key[2] === 'feed' || (key[2] === 'view' && key[3] === groupId && POST_LISTS.includes(String(key[4])))
}

function isCommentList(key: QueryKey, groupId: string, postId: string): boolean {
  return key[1] === 'groups' && key[2] === 'view' && key[3] === groupId && key[5] === postId && key[6] === 'comments'
}

function mapPages<T extends { id: string }>(data: Pages<T> | undefined, update: (item: T) => T | null) {
  if (!data) {
    return data
  }
  return {
    ...data,
    pages: data.pages.map((page) => ({
      ...page,
      data: page.data.flatMap((item) => {
        const next = update(item)
        return next ? [next] : []
      }),
    })),
  }
}

export function patchGroupPost(
  queryClient: QueryClient,
  groupId: string,
  postId: string,
  update: (post: GroupPost) => GroupPost | null,
) {
  queryClient.setQueriesData<Pages<GroupPost>>({ predicate: (query) => isPostList(query.queryKey, groupId) }, (data) =>
    mapPages(data, (post) => (post.id === postId ? update(post) : post)),
  )
  queryClient.setQueryData<GroupPost>(keys.groupPost(groupId, postId), (old) => (old ? (update(old) ?? old) : old))
  queryClient.setQueryData<GroupPost[]>(keys.groupPinned(groupId), (old) =>
    old?.flatMap((post) => {
      if (post.id !== postId) {
        return [post]
      }
      const next = update(post)
      return next ? [next] : []
    }),
  )
}

function patchComments(
  queryClient: QueryClient,
  groupId: string,
  postId: string,
  update: (comment: GroupComment) => GroupComment | null,
) {
  queryClient.setQueriesData<Pages<GroupComment>>(
    { predicate: (query) => isCommentList(query.queryKey, groupId, postId) },
    (data) => mapPages(data, update),
  )
}

function patchPreview(post: GroupPost, update: (comment: GroupComment) => GroupComment | null): GroupPost {
  const latest = post.latest_comment ? update(post.latest_comment) : null
  const top = post.top_comment ? update(post.top_comment) : null
  return { ...post, latest_comment: latest, top_comment: top }
}

function patchComment(queryClient: QueryClient, groupId: string, comment: GroupComment, fields: Partial<GroupComment>) {
  const update = (item: GroupComment) => (item.id === comment.id ? { ...item, ...fields } : item)
  patchComments(queryClient, groupId, comment.post_id, update)
  patchGroupPost(queryClient, groupId, comment.post_id, (post) => patchPreview(post, update))
}

function freshKey(groupId: string, postId: string) {
  return keys.groupComments(groupId, postId, 'fresh')
}

function freshRepliesKey(groupId: string, postId: string, rootId: string) {
  return [...keys.groupComments(groupId, postId, rootId), 'fresh'] as const
}

function emptyFresh(): Pages<GroupComment> {
  return { pages: [{ data: [], meta: { next_cursor: null } }], pageParams: [null] }
}

function pushFresh(data: Pages<GroupComment> | undefined, comment: GroupComment): Pages<GroupComment> {
  const base = data ?? emptyFresh()
  const [first, ...rest] = base.pages
  if (first.data.some((item) => item.id === comment.id)) {
    return base
  }
  return { ...base, pages: [{ ...first, data: [...first.data, comment] }, ...rest] }
}

function prepend<T>(data: Pages<T> | undefined, item: T): Pages<T> | undefined {
  if (!data || data.pages.length === 0) {
    return data
  }
  const [first, ...rest] = data.pages
  return { ...data, pages: [{ ...first, data: [item, ...first.data] }, ...rest] }
}

function append<T>(data: Pages<T> | undefined, item: T): Pages<T> | undefined {
  if (!data || data.pages.length === 0) {
    return data
  }
  const last = data.pages[data.pages.length - 1]
  if (last.meta.next_cursor) {
    return data
  }
  return { ...data, pages: [...data.pages.slice(0, -1), { ...last, data: [...last.data, item] }] }
}

function storeGroup(queryClient: QueryClient, group: Group) {
  queryClient.setQueryData<Group>(keys.group(group.id), (old) => ({
    ...group,
    members_preview: group.members_preview ?? old?.members_preview,
  }))
}

export function useGroupsConfig() {
  return useQuery({
    queryKey: keys.groupsConfig(),
    queryFn: fetchGroupsConfig,
    staleTime: 5 * 60_000,
    retry: false,
  })
}

export function useMyGroups(enabled: MaybeRefOrGetter<boolean> = true) {
  return useInfiniteQuery({
    queryKey: keys.myGroups(),
    queryFn: ({ pageParam }) => fetchMyGroups(pageParam),
    initialPageParam: null as string | null,
    getNextPageParam: nextCursor,
    enabled: computed(() => toValue(enabled)),
    staleTime: 60_000,
    retry: false,
  })
}

export function useYourGroups(search: MaybeRefOrGetter<string>, enabled: MaybeRefOrGetter<boolean> = true) {
  return useInfiniteQuery({
    queryKey: computed(() => keys.yourGroups(toValue(search))),
    queryFn: ({ pageParam }) => fetchYourGroups(pageParam, toValue(search) || null),
    initialPageParam: null as string | null,
    getNextPageParam: nextCursor,
    enabled: computed(() => toValue(enabled)),
    staleTime: 30_000,
    retry: false,
  })
}

function clearNewPosts(queryClient: QueryClient, groupId: string | null) {
  queryClient.setQueriesData<Pages<YourGroup>>({ queryKey: [...keys.myGroups(), 'activity'] }, (data) =>
    mapPages(data, (item) =>
      (item.activity?.new_posts ?? 0) > 0 && (groupId === null || item.id === groupId)
        ? { ...item, activity: { ...item.activity, new_posts: 0, more: false } }
        : item,
    ),
  )
}

export function useMarkGroupsSeen() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: markGroupsSeen,
    onMutate: () => clearNewPosts(queryClient, null),
    onSettled: () => queryClient.invalidateQueries({ queryKey: [...keys.myGroups(), 'activity'] }),
  })
}

export function useDiscoverGroups(
  category: MaybeRefOrGetter<string | null>,
  sort: MaybeRefOrGetter<GroupSort>,
  enabled: MaybeRefOrGetter<boolean> = true,
) {
  const { hideJoined } = useGroupsPrefs()

  return useInfiniteQuery({
    queryKey: computed(() => keys.discoverGroups(toValue(category) ?? 'all', toValue(sort), hideJoined.value)),
    queryFn: ({ pageParam }) =>
      fetchDiscoverGroups(toValue(category), toValue(sort), pageParam, { hideJoined: hideJoined.value }),
    initialPageParam: null as string | null,
    getNextPageParam: nextCursor,
    enabled: computed(() => toValue(enabled)),
    staleTime: 60_000,
    retry: false,
  })
}

export function useDiscoverTopics(enabled: MaybeRefOrGetter<boolean> = true) {
  return useQuery({
    queryKey: keys.discoverTopics(),
    queryFn: () => fetchDiscoverTopics(),
    select: (page) => page.data,
    enabled: computed(() => toValue(enabled)),
    staleTime: 300_000,
    retry: false,
  })
}

export function useGrowingGroups(
  scope: MaybeRefOrGetter<GroupScope>,
  by: MaybeRefOrGetter<GroupRanking>,
  limit: number,
  enabled: MaybeRefOrGetter<boolean> = true,
) {
  const { hideJoined } = useGroupsPrefs()

  return useInfiniteQuery({
    queryKey: computed(() => keys.growingGroups(toValue(scope), toValue(by), limit, hideJoined.value)),
    queryFn: ({ pageParam }) => fetchGrowingGroups(toValue(scope), toValue(by), pageParam, limit, hideJoined.value),
    initialPageParam: null as string | null,
    getNextPageParam: nextCursor,
    enabled: computed(() => toValue(enabled)),
    staleTime: 120_000,
    retry: false,
  })
}

export function useRecentGroups(limit: number, enabled: MaybeRefOrGetter<boolean> = true) {
  const { hideJoined } = useGroupsPrefs()

  return useInfiniteQuery({
    queryKey: computed(() => keys.recentGroups(limit, hideJoined.value)),
    queryFn: ({ pageParam }) =>
      fetchDiscoverGroups(null, 'new', pageParam, { recent: true, limit, hideJoined: hideJoined.value }),
    initialPageParam: null as string | null,
    getNextPageParam: nextCursor,
    enabled: computed(() => toValue(enabled)),
    staleTime: 120_000,
    retry: false,
  })
}

function patchDiscover(queryClient: QueryClient, update: (group: Group) => Group | null) {
  queryClient.setQueriesData<Pages<Group>>({ queryKey: [...keys.groups(), 'discover'] }, (data) =>
    mapPages(data, update),
  )
}

export function useHideDiscoverGroup() {
  const queryClient = useQueryClient()
  const toast = useToast()

  const unhide = useMutation({
    mutationFn: (group: Group) => unhideDiscoverGroup(group.id),
    onSettled: () => {
      queryClient.invalidateQueries({ queryKey: [...keys.groups(), 'discover'] })
    },
  })

  return useMutation({
    mutationFn: (group: Group) => hideDiscoverGroup(group.id),
    onMutate: (group) => {
      patchDiscover(queryClient, (item) => (item.id === group.id ? null : item))
    },
    onSuccess: (_result, group) => {
      toast.show({
        message: `${group.name} won’t be suggested`,
        icon: 'eye-off-outline',
        action: { label: 'Undo', run: () => unhide.mutate(group) },
      })
    },
    onError: () => {
      queryClient.invalidateQueries({ queryKey: [...keys.groups(), 'discover'] })
      toast.show({ message: 'That group could not be hidden. Try again.' })
    },
  })
}

export function useGroupSearch(q: MaybeRefOrGetter<string>, remoteOnly: MaybeRefOrGetter<boolean> = false) {
  return useQuery({
    queryKey: computed(() => keys.groupSearch(toValue(q).trim(), toValue(remoteOnly))),
    queryFn: () => searchGroups(toValue(q).trim(), toValue(remoteOnly)),
    enabled: computed(() => toValue(q).trim().length >= 2),
    staleTime: 60_000,
    retry: false,
  })
}

export function useGroupsFeed(
  enabled: MaybeRefOrGetter<boolean> = true,
  group: MaybeRefOrGetter<string | null> = null,
) {
  const queryClient = useQueryClient()

  return useInfiniteQuery({
    queryKey: computed(() => keys.groupsFeedFor(toValue(group))),
    queryFn: async ({ pageParam }) => {
      const id = toValue(group)
      const page = await fetchGroupsFeed(pageParam, id)
      if (id && pageParam === null) {
        clearNewPosts(queryClient, id)
      }
      return page
    },
    initialPageParam: null as string | null,
    getNextPageParam: nextCursor,
    enabled: computed(() => toValue(enabled)),
    retry: false,
  })
}

export const FEED_LAYOUTS: GroupFeedLayout[] = ['column', 'sidebar', 'compact', 'cards']
const FEED_LAYOUT_KEY = 'pf:groups-feed-layout'

function storedFeedLayout(): GroupFeedLayout | undefined {
  try {
    const value = localStorage.getItem(FEED_LAYOUT_KEY)
    return FEED_LAYOUTS.find((item) => item === value)
  } catch {
    return undefined
  }
}

function storeFeedLayout(layout: GroupFeedLayout) {
  try {
    localStorage.setItem(FEED_LAYOUT_KEY, layout)
  } catch {}
}

export function useGroupsFeedLayout(enabled: MaybeRefOrGetter<boolean> = true) {
  return useQuery({
    queryKey: keys.groupsFeedLayout(),
    queryFn: async () => {
      const result = await fetchGroupsFeedLayout()
      storeFeedLayout(result.layout)
      return result
    },
    placeholderData: () => {
      const layout = storedFeedLayout()
      return layout ? { layout } : undefined
    },
    staleTime: Infinity,
    enabled: computed(() => toValue(enabled)),
    retry: false,
  })
}

export function useUpdateGroupsFeedLayout() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: (layout: GroupFeedLayout) => updateGroupsFeedLayout(layout),
    onMutate: (layout) => {
      const previous = queryClient.getQueryData<{ layout: GroupFeedLayout }>(keys.groupsFeedLayout())
      queryClient.setQueryData(keys.groupsFeedLayout(), { layout })
      storeFeedLayout(layout)
      return { previous }
    },
    onError: (_error, _layout, context) => {
      if (context?.previous) {
        queryClient.setQueryData(keys.groupsFeedLayout(), context.previous)
        storeFeedLayout(context.previous.layout)
      }
    },
    onSuccess: (result) => {
      queryClient.setQueryData(keys.groupsFeedLayout(), result)
      storeFeedLayout(result.layout)
    },
  })
}

export function useGroup(id: MaybeRefOrGetter<string>) {
  return useQuery({
    queryKey: computed(() => keys.group(toValue(id))),
    queryFn: () => fetchGroup(toValue(id)),
    staleTime: 60_000,
    retry: false,
  })
}

export function useGroupSnapshot(group: MaybeRefOrGetter<Group>) {
  return useQuery({
    queryKey: computed(() => keys.group(toValue(group).id)),
    queryFn: () => fetchGroup(toValue(group).id),
    initialData: () => toValue(group),
    enabled: false,
  })
}

export function useGroupPosts(id: MaybeRefOrGetter<string>, enabled: MaybeRefOrGetter<boolean> = true) {
  const queryClient = useQueryClient()

  return useInfiniteQuery({
    queryKey: computed(() => keys.groupPosts(toValue(id))),
    queryFn: async ({ pageParam }) => {
      const page = await fetchGroupPosts(toValue(id), pageParam)
      if (pageParam === null) {
        clearNewPosts(queryClient, toValue(id))
      }
      return page
    },
    initialPageParam: null as string | null,
    getNextPageParam: nextCursor,
    enabled: computed(() => toValue(enabled)),
    retry: false,
  })
}

export function useGroupPinned(id: MaybeRefOrGetter<string>, enabled: MaybeRefOrGetter<boolean> = true) {
  return useQuery({
    queryKey: computed(() => keys.groupPinned(toValue(id))),
    queryFn: () => fetchGroupPinned(toValue(id)),
    enabled: computed(() => toValue(enabled)),
    retry: false,
  })
}

export function usePinGroupPost() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: ({ post, pinned }: { post: GroupPost; pinned: boolean }) =>
      setGroupPostPinned(post.group_id, post.id, pinned),
    onSuccess: (updated, { post }) => {
      patchGroupPost(queryClient, post.group_id, post.id, (item) => ({ ...item, pinned: !!updated.pinned }))
      queryClient.invalidateQueries({ queryKey: keys.groupPinned(post.group_id) })
      queryClient.invalidateQueries({ queryKey: keys.groupPosts(post.group_id) })
    },
  })
}

export function useLockGroupPost() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: ({ post, locked }: { post: GroupPost; locked: boolean }) =>
      setGroupPostLocked(post.group_id, post.id, locked),
    onSuccess: (updated, { post }) => {
      patchGroupPost(queryClient, post.group_id, post.id, (item) => ({
        ...item,
        comments_disabled: updated.comments_disabled,
      }))
    },
  })
}

export function useGroupMedia(id: MaybeRefOrGetter<string>, enabled: MaybeRefOrGetter<boolean> = true) {
  return useInfiniteQuery({
    queryKey: computed(() => keys.groupMedia(toValue(id))),
    queryFn: ({ pageParam }) => fetchGroupMedia(toValue(id), pageParam),
    initialPageParam: null as string | null,
    getNextPageParam: nextCursor,
    enabled: computed(() => toValue(enabled)),
    retry: false,
  })
}

export function useGroupTopics(id: MaybeRefOrGetter<string>, enabled: MaybeRefOrGetter<boolean> = true) {
  return useQuery({
    queryKey: computed(() => keys.groupTopics(toValue(id))),
    queryFn: () => fetchGroupTopics(toValue(id)),
    enabled: computed(() => toValue(enabled)),
    staleTime: 5 * 60_000,
    retry: false,
  })
}

export function useGroupTopicPosts(
  id: MaybeRefOrGetter<string>,
  tag: MaybeRefOrGetter<string>,
  enabled: MaybeRefOrGetter<boolean> = true,
) {
  return useInfiniteQuery({
    queryKey: computed(() => keys.groupTopicPosts(toValue(id), toValue(tag).toLowerCase())),
    queryFn: ({ pageParam }) => fetchGroupTopicPosts(toValue(id), toValue(tag), pageParam),
    initialPageParam: null as string | null,
    getNextPageParam: nextCursor,
    enabled: computed(() => toValue(enabled) && !!toValue(tag)),
    retry: false,
  })
}

export function useGroupPostSearch(
  id: MaybeRefOrGetter<string>,
  params: MaybeRefOrGetter<GroupSearchParams>,
  enabled: MaybeRefOrGetter<boolean> = true,
) {
  return useInfiniteQuery({
    queryKey: computed(() => {
      const value = toValue(params)
      return keys.groupPostSearch(toValue(id), value.q.trim().toLowerCase(), value.sort, value.range, value.photos)
    }),
    queryFn: ({ pageParam }) => searchGroupPosts(toValue(id), toValue(params), pageParam),
    initialPageParam: null as string | null,
    getNextPageParam: nextCursor,
    enabled: computed(() => toValue(enabled) && toValue(params).q.trim().length > 0),
    staleTime: 60_000,
    retry: false,
  })
}

export function useGroupDraftPreview(
  id: MaybeRefOrGetter<string>,
  text: MaybeRefOrGetter<string>,
  enabled: MaybeRefOrGetter<boolean> = true,
) {
  return useQuery({
    queryKey: computed(() => keys.groupDraftPreview(toValue(id), toValue(text))),
    queryFn: () => previewGroupDraft(toValue(id), toValue(text)),
    enabled: computed(() => toValue(enabled) && toValue(text).trim().length > 0),
    placeholderData: keepPreviousData,
    staleTime: 60_000,
    gcTime: 60_000,
    retry: false,
  })
}

export function useGroupSimilarPosts(
  id: MaybeRefOrGetter<string>,
  text: MaybeRefOrGetter<string>,
  enabled: MaybeRefOrGetter<boolean> = true,
) {
  return useQuery({
    queryKey: computed(() => keys.groupSimilar(toValue(id), toValue(text).trim().toLowerCase())),
    queryFn: () => fetchSimilarGroupPosts(toValue(id), toValue(text).trim()),
    enabled: computed(() => toValue(enabled) && searchWords(toValue(text)).length >= SIMILAR_MIN_WORDS),
    placeholderData: keepPreviousData,
    staleTime: 5 * 60_000,
    retry: false,
  })
}

export function useGroupStaff(id: MaybeRefOrGetter<string>) {
  return useQuery({
    queryKey: computed(() => keys.groupStaff(toValue(id))),
    queryFn: () => fetchGroupStaff(toValue(id)),
    staleTime: 5 * 60_000,
    retry: false,
  })
}

export function useGroupMembers(
  id: MaybeRefOrGetter<string>,
  role: 'all' | 'staff',
  enabled: MaybeRefOrGetter<boolean> = true,
) {
  return useInfiniteQuery({
    queryKey: computed(() => keys.groupMembers(toValue(id), role)),
    queryFn: ({ pageParam }) => fetchGroupMembers(toValue(id), role, pageParam),
    initialPageParam: null as string | null,
    getNextPageParam: nextCursor,
    enabled: computed(() => toValue(enabled)),
    retry: false,
  })
}

export function useGroupRequests(id: MaybeRefOrGetter<string>, enabled: MaybeRefOrGetter<boolean> = true) {
  return useInfiniteQuery({
    queryKey: computed(() => keys.groupRequests(toValue(id))),
    queryFn: ({ pageParam }) => fetchGroupRequests(toValue(id), pageParam),
    initialPageParam: null as string | null,
    getNextPageParam: nextCursor,
    enabled: computed(() => toValue(enabled)),
    retry: false,
  })
}

export function useGroupPost(id: MaybeRefOrGetter<string>, postId: MaybeRefOrGetter<string>) {
  return useQuery({
    queryKey: computed(() => keys.groupPost(toValue(id), toValue(postId))),
    queryFn: () => fetchGroupPost(toValue(id), toValue(postId)),
    retry: false,
  })
}

export function useGroupComments(
  id: MaybeRefOrGetter<string>,
  postId: MaybeRefOrGetter<string>,
  parent: MaybeRefOrGetter<string | null> = null,
  enabled: MaybeRefOrGetter<boolean> = true,
  sort: MaybeRefOrGetter<GroupCommentSort> = 'oldest',
) {
  return useInfiniteQuery({
    queryKey: computed(() =>
      toValue(parent)
        ? keys.groupComments(toValue(id), toValue(postId), toValue(parent) ?? 'root')
        : [...keys.groupComments(toValue(id), toValue(postId), 'root'), toValue(sort)],
    ),
    queryFn: ({ pageParam }) =>
      fetchGroupComments(toValue(id), toValue(postId), toValue(parent), pageParam, toValue(sort)),
    initialPageParam: null as string | null,
    getNextPageParam: nextCursor,
    enabled: computed(() => toValue(enabled)),
    retry: false,
  })
}

const LINKED_REPLY_PAGES = 5

async function findGroupComment(id: string, commentId: string): Promise<GroupComment | null> {
  try {
    return await fetchGroupComment(id, commentId)
  } catch (error) {
    const status = isAxiosError(error) ? error.response?.status : null
    if (status === 403 || status === 404) {
      return null
    }
    throw error
  }
}

async function loadLinkedThread(
  queryClient: QueryClient,
  id: string,
  postId: string,
  focus: CommentFocusTarget,
): Promise<Pages<GroupComment>> {
  const empty = { pages: [{ data: [] as GroupComment[], meta: { next_cursor: null } }], pageParams: [null] }
  const [target, hinted] = await Promise.all([
    findGroupComment(id, focus.comment),
    focus.thread !== focus.comment ? findGroupComment(id, focus.thread) : Promise.resolve(null),
  ])
  if (!target || target.post_id !== postId) {
    return empty
  }
  const rootId = target.in_reply_to_id
  const root = !rootId ? target : hinted?.id === rootId ? hinted : await findGroupComment(id, rootId)
  if (!root) {
    return empty
  }
  if (rootId) {
    const pages: CursorPage<GroupComment>[] = []
    const pageParams: (string | null)[] = []
    let cursor: string | null = null
    for (let index = 0; index < LINKED_REPLY_PAGES; index++) {
      const page: CursorPage<GroupComment> = await fetchGroupComments(id, postId, rootId, cursor)
      pages.push(page)
      pageParams.push(cursor)
      cursor = page.meta.next_cursor
      if (!cursor || page.data.some((item) => item.id === target.id)) {
        break
      }
    }
    queryClient.setQueryData<Pages<GroupComment>>(keys.groupComments(id, postId, rootId), { pages, pageParams })
  }
  return { pages: [{ data: [root], meta: { next_cursor: null } }], pageParams: [null] }
}

export function useLinkedGroupThread(
  id: MaybeRefOrGetter<string>,
  postId: MaybeRefOrGetter<string>,
  focus: MaybeRefOrGetter<CommentFocusTarget | null>,
  enabled: MaybeRefOrGetter<boolean>,
) {
  const queryClient = useQueryClient()

  return useQuery({
    queryKey: computed(() => [
      ...keys.groupComments(toValue(id), toValue(postId), 'linked'),
      toValue(focus)?.thread ?? '',
      toValue(focus)?.comment ?? '',
    ]),
    queryFn: () => {
      const target = toValue(focus)
      return target
        ? loadLinkedThread(queryClient, toValue(id), toValue(postId), target)
        : Promise.resolve<Pages<GroupComment>>({ pages: [], pageParams: [] })
    },
    enabled: computed(() => !!toValue(focus) && toValue(enabled)),
    refetchOnWindowFocus: false,
    retry: false,
  })
}

export function useGroupFeedComments(
  id: MaybeRefOrGetter<string>,
  postId: MaybeRefOrGetter<string>,
  enabled: MaybeRefOrGetter<boolean>,
) {
  return useInfiniteQuery({
    queryKey: computed(() => [...keys.groupComments(toValue(id), toValue(postId), 'root'), 'top', 'feed']),
    queryFn: ({ pageParam }) =>
      fetchGroupComments(
        toValue(id),
        toValue(postId),
        null,
        pageParam,
        'top',
        pageParam ? FEED_COMMENT_STEP : FEED_COMMENT_STEP + 1,
      ),
    initialPageParam: null as string | null,
    getNextPageParam: nextCursor,
    enabled: computed(() => toValue(enabled)),
    retry: false,
  })
}

export function useFreshGroupComments(id: MaybeRefOrGetter<string>, postId: MaybeRefOrGetter<string>) {
  return useQuery({
    queryKey: computed(() => freshKey(toValue(id), toValue(postId))),
    queryFn: () => emptyFresh(),
    initialData: emptyFresh,
    staleTime: Infinity,
    gcTime: 30 * 60_000,
  })
}

/**
 * Replies you posted to one thread this session, so they show right away
 * whether or not the thread's replies are loaded, or all of them are.
 */
export function useFreshGroupReplies(
  id: MaybeRefOrGetter<string>,
  postId: MaybeRefOrGetter<string>,
  rootId: MaybeRefOrGetter<string>,
) {
  return useQuery({
    queryKey: computed(() => freshRepliesKey(toValue(id), toValue(postId), toValue(rootId))),
    queryFn: () => emptyFresh(),
    initialData: emptyFresh,
    staleTime: Infinity,
    gcTime: 30 * 60_000,
  })
}

export function useCreateGroup() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: (input: GroupInput) => createGroup(input),
    onSuccess: (group) => {
      storeGroup(queryClient, group)
      queryClient.invalidateQueries({ queryKey: keys.myGroups() })
      queryClient.invalidateQueries({ queryKey: keys.groupsConfig() })
      queryClient.invalidateQueries({ queryKey: [...keys.groups(), 'discover'] })
    },
  })
}

export type MembershipAction = 'join' | 'cancel' | 'leave'

export function useGroupMembership() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: ({ group, action }: { group: Group; action: MembershipAction }) =>
      action === 'join'
        ? joinGroup(group.id)
        : action === 'cancel'
          ? cancelGroupRequest(group.id)
          : leaveGroup(group.id),
    onSuccess: (group) => {
      patchDiscover(queryClient, (item) => (item.id === group.id ? { ...item, ...group, stats: item.stats } : item))
      storeGroup(queryClient, group)
      queryClient.invalidateQueries({ queryKey: keys.group(group.id) })
      queryClient.invalidateQueries({ queryKey: keys.myGroups() })
      queryClient.invalidateQueries({ queryKey: keys.groupsFeed() })
      queryClient.invalidateQueries({ queryKey: [...keys.groups(), 'search'] })
      queryClient.setQueriesData<SearchResults>({ queryKey: [...keys.all, 'search'] }, (data) =>
        data?.groups ? { ...data, groups: data.groups.map((item) => (item.id === group.id ? group : item)) } : data,
      )
    },
  })
}

export function useCreateGroupPost(groupId: MaybeRefOrGetter<string>) {
  const queryClient = useQueryClient()
  const quietLanguage = useQuietLanguage()

  return useMutation({
    mutationFn: async (input: GroupPostInput) =>
      createGroupPost(toValue(groupId), {
        ...input,
        language: input.language ?? (await quietLanguage([input.title, input.content].filter(Boolean).join('\n'))),
      }),
    onSuccess: (post) => {
      queryClient.setQueryData<Pages<GroupPost>>(keys.groupPosts(post.group_id), (data) => prepend(data, post))
      if (post.type === 'photo') {
        queryClient.setQueryData<Pages<GroupPost>>(keys.groupMedia(post.group_id), (data) => prepend(data, post))
      }
      queryClient.invalidateQueries({ queryKey: keys.groupTopics(post.group_id) })
      queryClient.invalidateQueries({ queryKey: keys.groupsFeed() })
    },
  })
}

export function useDeleteGroupPost() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: (post: GroupPost) => deleteGroupPost(post.group_id, post.id),
    onSuccess: (_result, post) => {
      patchGroupPost(queryClient, post.group_id, post.id, () => null)
      queryClient.removeQueries({ queryKey: keys.groupPost(post.group_id, post.id) })
      queryClient.invalidateQueries({ queryKey: keys.groupTopics(post.group_id) })
    },
  })
}

export function useUpdateGroupPost() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: ({ post, input }: { post: GroupPost; input: GroupPostEditInput }) =>
      updateGroupPost(post.group_id, post.id, input),
    onSuccess: (updated, { post }) => {
      patchGroupPost(queryClient, post.group_id, post.id, (item) => ({
        ...item,
        type: updated.type,
        title: updated.title ?? null,
        content_text: updated.content_text,
        content_html: updated.content_html ?? null,
        emojis: updated.emojis,
        language: updated.language ?? null,
        link: updated.link ?? null,
        media_attachments: updated.media_attachments,
        sensitive: updated.sensitive,
        spoiler_text: updated.spoiler_text,
        edited_at: updated.edited_at ?? null,
      }))
      queryClient.invalidateQueries({ queryKey: keys.groupMedia(post.group_id) })
      queryClient.invalidateQueries({ queryKey: keys.groupTopics(post.group_id) })
      queryClient.invalidateQueries({ queryKey: [...keys.group(post.group_id), 'topic'] })
      queryClient.invalidateQueries({ queryKey: keys.groupHistory(post.group_id, 'post', post.id) })
    },
  })
}

export function useUpdateGroupComment(groupId: MaybeRefOrGetter<string>) {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: ({ comment, input }: { comment: GroupComment; input: GroupCommentEditInput }) =>
      updateGroupComment(toValue(groupId), comment.id, input),
    onSuccess: (updated, { comment }) => {
      const gid = toValue(groupId)
      patchComment(queryClient, gid, comment, {
        content_text: updated.content_text,
        content_html: updated.content_html ?? null,
        emojis: updated.emojis,
        sensitive: updated.sensitive,
        spoiler_text: updated.spoiler_text,
        media_attachments: updated.media_attachments,
        edited_at: updated.edited_at ?? null,
      })
      queryClient.invalidateQueries({ queryKey: keys.groupHistory(gid, 'comment', comment.id) })
    },
  })
}

export function useGroupHistory(
  groupId: MaybeRefOrGetter<string>,
  kind: MaybeRefOrGetter<GroupEditKind>,
  itemId: MaybeRefOrGetter<string>,
  enabled: MaybeRefOrGetter<boolean> = true,
) {
  return useQuery({
    queryKey: computed(() => keys.groupHistory(toValue(groupId), toValue(kind), toValue(itemId))),
    queryFn: () => fetchGroupHistory(toValue(groupId), toValue(kind), toValue(itemId)),
    enabled: computed(() => toValue(enabled)),
    staleTime: 60_000,
  })
}

export function useGroupPostLike() {
  const queryClient = useQueryClient()

  const set = (post: GroupPost, favourited: boolean, count: number) =>
    patchGroupPost(queryClient, post.group_id, post.id, (item) => ({
      ...item,
      favourited,
      favourites_count: count,
    }))

  return useMutation({
    mutationFn: (post: GroupPost) => likeGroupPost(post.group_id, post.id, !post.favourited),
    onMutate: (post) => {
      set(post, !post.favourited, Math.max(0, post.favourites_count + (post.favourited ? -1 : 1)))
    },
    onSuccess: (state, post) => set(post, state.favourited, state.favourites_count),
    onError: (_error, post) => set(post, post.favourited, post.favourites_count),
  })
}

export function useCreateGroupComment(groupId: MaybeRefOrGetter<string>, postId: MaybeRefOrGetter<string>) {
  const queryClient = useQueryClient()
  const quietLanguage = useQuietLanguage()

  return useMutation({
    mutationFn: async (input: GroupCommentInput) =>
      createGroupComment(toValue(groupId), toValue(postId), {
        ...input,
        language: input.language ?? (await quietLanguage(input.content)),
      }),
    onSuccess: (comment) => {
      const gid = toValue(groupId)
      const parent = comment.in_reply_to_id
      if (parent) {
        queryClient.setQueryData<Pages<GroupComment>>(keys.groupComments(gid, comment.post_id, parent), (data) =>
          append(data, comment),
        )
        queryClient.setQueryData<Pages<GroupComment>>(freshRepliesKey(gid, comment.post_id, parent), (data) =>
          pushFresh(data, comment),
        )
      } else {
        const root = keys.groupComments(gid, comment.post_id, 'root')
        for (const [key] of queryClient.getQueriesData<Pages<GroupComment>>({ queryKey: root })) {
          if (key.includes('feed')) {
            continue
          }
          const sort = key[root.length]
          queryClient.setQueryData<Pages<GroupComment>>(key, (data) =>
            sort === 'oldest' ? append(data, comment) : prepend(data, comment),
          )
        }
        queryClient.setQueryData<Pages<GroupComment>>(freshKey(gid, comment.post_id), (data) =>
          pushFresh(data, comment),
        )
      }
      const bump = (item: GroupComment) => (item.id === parent ? { ...item, reply_count: item.reply_count + 1 } : item)
      if (parent) {
        patchComments(queryClient, gid, comment.post_id, bump)
      }
      patchGroupPost(queryClient, gid, comment.post_id, (post) => {
        const next = parent ? patchPreview(post, bump) : post
        return {
          ...next,
          reply_count: post.reply_count + 1,
          latest_comment: parent ? next.latest_comment : comment,
          top_level_count: post.top_level_count + (parent ? 0 : 1),
        }
      })
    },
  })
}

function setPoll(queryClient: QueryClient, post: GroupPost, poll: GroupPoll) {
  patchGroupPost(queryClient, post.group_id, post.id, (item) => ({ ...item, poll }))
}

export function useVoteGroupPoll() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: ({ post, choices }: { post: GroupPost; choices: number[] }) =>
      voteGroupPoll(post.group_id, post.id, choices),
    onSuccess: (poll, { post }) => {
      setPoll(queryClient, post, poll)
      queryClient.invalidateQueries({ queryKey: [...keys.groupPost(post.group_id, post.id), 'poll-voters'] })
    },
  })
}

export function useEndGroupPoll() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: (post: GroupPost) => endGroupPoll(post.group_id, post.id),
    onSuccess: (poll, post) => setPoll(queryClient, post, poll),
  })
}

export function useGroupPollVoters(
  post: MaybeRefOrGetter<GroupPost>,
  choice: MaybeRefOrGetter<number>,
  enabled: MaybeRefOrGetter<boolean> = true,
) {
  return useInfiniteQuery({
    queryKey: computed(() => [
      ...keys.groupPost(toValue(post).group_id, toValue(post).id),
      'poll-voters',
      toValue(choice),
    ]),
    queryFn: ({ pageParam }) =>
      fetchGroupPollVoters(toValue(post).group_id, toValue(post).id, toValue(choice), pageParam),
    initialPageParam: null as string | null,
    getNextPageParam: (last) => last.meta.next_cursor,
    enabled: computed(() => toValue(enabled)),
    retry: false,
  })
}

export function useGroupPostLikes(
  id: MaybeRefOrGetter<string>,
  postId: MaybeRefOrGetter<string>,
  enabled: MaybeRefOrGetter<boolean> = true,
) {
  return useInfiniteQuery({
    queryKey: computed(() => [...keys.groupPost(toValue(id), toValue(postId)), 'likes']),
    queryFn: ({ pageParam }) => fetchGroupPostLikes(toValue(id), toValue(postId), pageParam),
    initialPageParam: null as string | null,
    getNextPageParam: nextCursor,
    enabled: computed(() => toValue(enabled)),
    retry: false,
  })
}

export function useGroupCommentLikes(
  id: MaybeRefOrGetter<string>,
  commentId: MaybeRefOrGetter<string>,
  enabled: MaybeRefOrGetter<boolean> = true,
) {
  return useInfiniteQuery({
    queryKey: computed(() => [...keys.group(toValue(id)), 'comment', toValue(commentId), 'likes']),
    queryFn: ({ pageParam }) => fetchGroupCommentLikes(toValue(id), toValue(commentId), pageParam),
    initialPageParam: null as string | null,
    getNextPageParam: nextCursor,
    enabled: computed(() => toValue(enabled)),
    retry: false,
  })
}

export function useDeleteGroupComment(groupId: MaybeRefOrGetter<string>) {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: (comment: GroupComment) => deleteGroupComment(toValue(groupId), comment.id),
    onSuccess: (_result, comment) => {
      const gid = toValue(groupId)
      const removed = comment.in_reply_to_id ? 1 : 1 + comment.reply_count
      const update = (item: GroupComment) => {
        if (item.id === comment.id || item.in_reply_to_id === comment.id) {
          return null
        }
        return item.id === comment.in_reply_to_id ? { ...item, reply_count: Math.max(0, item.reply_count - 1) } : item
      }
      patchComments(queryClient, gid, comment.post_id, update)
      patchGroupPost(queryClient, gid, comment.post_id, (post) => ({
        ...patchPreview(post, update),
        reply_count: Math.max(0, post.reply_count - removed),
        top_level_count: Math.max(0, post.top_level_count - (comment.in_reply_to_id ? 0 : 1)),
      }))
    },
  })
}

export function useGroupCommentLike(groupId: MaybeRefOrGetter<string>) {
  const queryClient = useQueryClient()

  const set = (comment: GroupComment, favourited: boolean, count: number) =>
    patchComment(queryClient, toValue(groupId), comment, { favourited, favourites_count: count })

  return useMutation({
    mutationFn: (comment: GroupComment) => likeGroupComment(toValue(groupId), comment.id, !comment.favourited),
    onMutate: (comment) => {
      set(comment, !comment.favourited, Math.max(0, comment.favourites_count + (comment.favourited ? -1 : 1)))
    },
    onSuccess: (state, comment) => set(comment, state.favourited, state.favourites_count),
    onError: (_error, comment) => set(comment, comment.favourited, comment.favourites_count),
  })
}

export function useGroupRequestAction(groupId: MaybeRefOrGetter<string>) {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: ({ member, action }: { member: GroupMember; action: 'approve' | 'reject' }) =>
      handleGroupRequest(toValue(groupId), member.account.id, action),
    onSuccess: (result) => {
      const gid = toValue(groupId)
      queryClient.setQueryData<Pages<GroupMember>>(keys.groupRequests(gid), (data) =>
        data
          ? {
              ...data,
              pages: data.pages.map((page) => ({
                ...page,
                data: page.data.filter((item) => item.account.id !== result.profile_id),
              })),
            }
          : data,
      )
      queryClient.invalidateQueries({ queryKey: keys.groupAdmin(gid) })
      if (result.status === 'approved') {
        queryClient.invalidateQueries({ queryKey: keys.group(gid), exact: true })
        queryClient.invalidateQueries({ queryKey: [...keys.group(gid), 'members'] })
      }
    },
  })
}
