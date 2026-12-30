import { useInfiniteQuery, useMutation, useQuery, useQueryClient } from '@tanstack/vue-query'
import { computed, toValue, type MaybeRefOrGetter } from 'vue'
import { keys } from '@/api/keys'
import {
  approveCommentRequest,
  createCommentBlock,
  declineCommentRequest,
  deleteCommentBlock,
  fetchCommentBlocks,
  fetchCommentRequests,
  fetchCommentSettings,
  fetchProtectedReach,
  removeComment,
  updateCommentSettings,
  type CommentBlockInput,
  type CommentRequest,
  type CommentSettingsInput,
} from '@/api/protectedComments'
import { useSiteConfig } from '@/composables/useSiteConfig'
import { patchStatus, removeStatus } from '@/composables/useStatusActions'
import { useToast } from '@/composables/useToast'
import type { Status } from '@/types/pixelfed'

export function useProtectedCommentsAvailable() {
  const { config } = useSiteConfig()
  return computed(() => config.value?.features?.protected_comments === true)
}

export function isProtected(status: Status | null | undefined): boolean {
  return !!status?.protected_comments?.enabled
}

export function useCommentSettings(id: MaybeRefOrGetter<string>, enabled: MaybeRefOrGetter<boolean>) {
  return useQuery({
    queryKey: computed(() => keys.commentSettings(toValue(id))),
    queryFn: () => fetchCommentSettings(toValue(id)),
    enabled: computed(() => toValue(enabled)),
    staleTime: 30_000,
  })
}

export function useUpdateCommentSettings(id: MaybeRefOrGetter<string>) {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: (input: CommentSettingsInput) => updateCommentSettings(toValue(id), input),
    onSuccess: (settings) => {
      const target = toValue(id)
      queryClient.setQueryData(keys.commentSettings(target), settings)
      patchStatus(queryClient, target, (status) => ({
        ...status,
        protected_comments: status.protected_comments
          ? { ...status.protected_comments, policy: settings.policy, locked: settings.locked }
          : status.protected_comments,
      }))
    },
  })
}

export function useCommentRequests(id: MaybeRefOrGetter<string>, enabled: MaybeRefOrGetter<boolean>) {
  const query = useInfiniteQuery({
    queryKey: computed(() => keys.commentRequests(toValue(id))),
    queryFn: ({ pageParam }) => fetchCommentRequests(toValue(id), pageParam),
    initialPageParam: null as string | null,
    getNextPageParam: (lastPage) => lastPage.next,
    enabled: computed(() => toValue(enabled)),
    staleTime: 15_000,
  })

  const items = computed(() => query.data.value?.pages.flatMap((page) => page.data) ?? [])

  return { query, items }
}

function refreshThread(queryClient: ReturnType<typeof useQueryClient>, rootId: string) {
  queryClient.invalidateQueries({ queryKey: keys.commentRequests(rootId) })
  queryClient.invalidateQueries({ queryKey: keys.commentSettings(rootId) })
  queryClient.invalidateQueries({ queryKey: keys.comments() })
  queryClient.invalidateQueries({ queryKey: keys.status(rootId) })
}

export function useDecideCommentRequest(rootId: MaybeRefOrGetter<string>) {
  const queryClient = useQueryClient()
  const toast = useToast()

  return useMutation({
    mutationFn: ({ request, approve }: { request: CommentRequest; approve: boolean }) =>
      approve
        ? approveCommentRequest(request.id, request.comment_revision)
        : declineCommentRequest(request.id, request.comment_revision),
    onError: () => {
      queryClient.invalidateQueries({ queryKey: keys.commentRequests(toValue(rootId)) })
    },
    onSuccess: (decision) => {
      refreshThread(queryClient, toValue(rootId))
      toast.show({
        message: decision.state === 'admitted' ? 'Comment approved' : 'Comment declined',
        icon: decision.state === 'admitted' ? 'checkmark-outline' : 'close-outline',
      })
    },
  })
}

export function useRemoveComment(rootId: MaybeRefOrGetter<string>) {
  const queryClient = useQueryClient()
  const toast = useToast()

  return useMutation({
    mutationFn: (comment: Status) => removeComment(toValue(rootId), comment.id),
    onSuccess: (_decision, comment) => {
      removeStatus(queryClient, comment)
      refreshThread(queryClient, toValue(rootId))
      toast.show({ message: 'Comment removed', icon: 'trash-outline' })
    },
  })
}

export function useCommentBlocks(statusId: MaybeRefOrGetter<string | null>, enabled: MaybeRefOrGetter<boolean> = true) {
  return useQuery({
    queryKey: computed(() => keys.commentBlocks(toValue(statusId))),
    queryFn: () => fetchCommentBlocks(toValue(statusId)),
    enabled: computed(() => toValue(enabled)),
  })
}

export function useBlockFromComments() {
  const queryClient = useQueryClient()
  const toast = useToast()

  return useMutation({
    mutationFn: (input: CommentBlockInput) => createCommentBlock(input),
    onSuccess: (block, input) => {
      queryClient.invalidateQueries({ queryKey: [...keys.all, 'comment-blocks'] })
      if (input.status_id) {
        refreshThread(queryClient, input.status_id)
      } else {
        queryClient.invalidateQueries({ queryKey: [...keys.all, 'comment-requests'] })
      }
      const who = block.account ? block.account.acct : (block.domain ?? 'They')
      toast.show({
        message: block.status_id ? `${who} can't comment on this post now` : `${who} can't comment on your posts now`,
        icon: 'ban-outline',
      })
    },
  })
}

export function useUnblockComments() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: (id: string) => deleteCommentBlock(id),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: [...keys.all, 'comment-blocks'] })
    },
  })
}

export function useProtectedReach(enabled: MaybeRefOrGetter<boolean>) {
  return useQuery({
    queryKey: keys.protectedReach(),
    queryFn: fetchProtectedReach,
    enabled: computed(() => toValue(enabled)),
    staleTime: 10 * 60_000,
  })
}
