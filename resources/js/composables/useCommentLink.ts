import { useQuery, useQueryClient, type InfiniteData, type QueryClient } from '@tanstack/vue-query'
import { isAxiosError } from 'axios'
import { computed, ref, toValue, type MaybeRefOrGetter } from 'vue'
import { keys } from '@/api/keys'
import { fetchComments, fetchStatus, type CommentPage } from '@/api/statuses'
import type { CommentFocusTarget } from '@/composables/useCommentFocus'
import type { usePostModal } from '@/composables/usePostModal'
import type { Status } from '@/types/pixelfed'

type CommentData = InfiniteData<CommentPage, string | null>

export type LinkedCommentData = CommentData & { path: string[] }

const MAX_DEPTH = 12
const MAX_PAGES = 5

async function statusOrNull(queryClient: QueryClient, id: string): Promise<Status | null> {
  try {
    return await queryClient.fetchQuery({
      queryKey: keys.status(id),
      queryFn: () => fetchStatus(id),
      staleTime: 30_000,
    })
  } catch (error) {
    const status = isAxiosError(error) ? error.response?.status : null
    if (status === 403 || status === 404 || status === 410) {
      return null
    }
    throw error
  }
}

async function climb(
  queryClient: QueryClient,
  comment: Status,
  postId: string | null = null,
): Promise<{ post: Status | null; path: Status[] } | null> {
  const path = [comment]
  let current = comment
  for (let hop = 0; hop < MAX_DEPTH; hop++) {
    const parentId = current.in_reply_to_id
    if (!parentId) {
      return null
    }
    if (parentId === postId) {
      return { post: null, path }
    }
    const parent = await statusOrNull(queryClient, parentId)
    if (!parent) {
      return null
    }
    if (!parent.in_reply_to_id) {
      return postId && parent.id !== postId ? null : { post: parent, path }
    }
    path.unshift(parent)
    current = parent
  }
  return null
}

function hasChild(data: CommentData | undefined, id: string): boolean {
  return !!data?.pages.some((page) => page.data.some((item) => item.id === id))
}

async function prefetchReplies(queryClient: QueryClient, parentId: string, childId: string) {
  const key = keys.commentList(parentId, 'oldest')
  if (hasChild(queryClient.getQueryData<CommentData>(key), childId)) {
    return
  }
  const pages: CommentPage[] = []
  const pageParams: (string | null)[] = []
  let cursor: string | null = null
  for (let index = 0; index < MAX_PAGES; index++) {
    const page: CommentPage = await fetchComments(parentId, 'oldest', cursor)
    pages.push(page)
    pageParams.push(cursor)
    cursor = page.meta.next_cursor
    if (!cursor || page.data.some((item) => item.id === childId)) {
      break
    }
  }
  queryClient.setQueryData<CommentData>(key, { pages, pageParams })
}

async function loadLinkedComment(
  queryClient: QueryClient,
  postId: string,
  focus: CommentFocusTarget,
): Promise<LinkedCommentData> {
  const empty: LinkedCommentData = { pages: [{ data: [], meta: { next_cursor: null } }], pageParams: [null], path: [] }
  const [target] = await Promise.all([
    statusOrNull(queryClient, focus.comment),
    focus.thread !== focus.comment ? statusOrNull(queryClient, focus.thread).catch(() => null) : null,
  ])
  const found = target ? await climb(queryClient, target, postId) : null
  if (!found) {
    return empty
  }
  const { path } = found
  for (let index = 0; index < path.length - 1; index++) {
    await prefetchReplies(queryClient, path[index].id, path[index + 1].id)
  }
  return {
    pages: [{ data: [path[0]], meta: { next_cursor: null } }],
    pageParams: [null],
    path: path.map((item) => item.id),
  }
}

export function useLinkedComment(postId: MaybeRefOrGetter<string>, focus: MaybeRefOrGetter<CommentFocusTarget | null>) {
  const queryClient = useQueryClient()

  return useQuery({
    queryKey: computed(() => [
      ...keys.commentThread('linked'),
      toValue(postId),
      toValue(focus)?.thread ?? '',
      toValue(focus)?.comment ?? '',
    ]),
    queryFn: () => {
      const target = toValue(focus)
      return target
        ? loadLinkedComment(queryClient, toValue(postId), target)
        : Promise.resolve<LinkedCommentData>({ pages: [], pageParams: [], path: [] })
    },
    enabled: computed(() => !!toValue(focus)),
    refetchOnWindowFocus: false,
    retry: false,
  })
}

export function useOpenComment(open: ReturnType<typeof usePostModal>['open']) {
  const queryClient = useQueryClient()
  const pending = ref(false)

  async function openComment(comment: Status, siblings: Status[] = []) {
    if (!comment.in_reply_to_id) {
      open(comment, siblings)
      return
    }
    pending.value = true
    const found = await climb(queryClient, comment).catch(() => null)
    pending.value = false
    if (found?.post) {
      open(found.post, [], { thread: found.path[0].id, comment: comment.id })
    } else {
      open(comment, siblings)
    }
  }

  return { openComment, pending }
}
