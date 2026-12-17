import { useInfiniteQuery, useMutation, useQuery, useQueryClient, type InfiniteData } from '@tanstack/vue-query'
import { computed, toValue, type MaybeRefOrGetter } from 'vue'
import type { UnreadCounts } from '@/api/counts'
import {
  createConversation,
  deleteMessage,
  fetchConversation,
  fetchConversationChat,
  fetchConversations,
  fetchMessages,
  likeMessage,
  markAllConversationsRead,
  markConversationRead,
  sendMessage,
  unlikeMessage,
  updateConversation,
  type MessageInput,
} from '@/api/direct'
import { keys } from '@/api/keys'
import { useQuietLanguage } from '@/composables/usePostLanguage'
import { useSession } from '@/composables/useSession'
import { patchCounts, refreshCounts } from '@/composables/useUnreadCounts'
import { getErrorStatus } from '@/lib/http'
import type {
  Conversation,
  ConversationAction,
  ConversationPage,
  DirectMessage,
  Inbox,
  MessageLikeState,
  MessagePage,
} from '@/types/direct'
import { applyLike } from '@/utils/direct'

type ConversationData = InfiniteData<ConversationPage, string | null>
type MessageData = InfiniteData<MessagePage, string | null>

export function useConversations(inbox: MaybeRefOrGetter<Inbox> = 'primary') {
  return useInfiniteQuery({
    queryKey: computed(() => keys.conversationList(toValue(inbox))),
    queryFn: ({ pageParam }) => fetchConversations(pageParam, toValue(inbox)),
    initialPageParam: null as string | null,
    getNextPageParam: (lastPage) => lastPage.meta.next_cursor,
    refetchInterval: 30_000,
  })
}

export function useConversationChat(id: MaybeRefOrGetter<string | undefined>) {
  return useQuery({
    queryKey: computed(() => keys.conversationChat(toValue(id) ?? '')),
    queryFn: () => fetchConversationChat(toValue(id) ?? ''),
    enabled: computed(() => !!toValue(id)),
    staleTime: 10 * 60_000,
    retry: false,
  })
}

export function useConversation(id: MaybeRefOrGetter<string | undefined>) {
  const queryClient = useQueryClient()

  return useQuery({
    queryKey: computed(() => keys.conversation(toValue(id) ?? '')),
    queryFn: () => fetchConversation(toValue(id) ?? ''),
    enabled: computed(() => !!toValue(id)),
    placeholderData: () => cachedConversation(queryClient, toValue(id) ?? ''),
  })
}

export function useMessages(id: MaybeRefOrGetter<string | undefined>) {
  return useInfiniteQuery({
    queryKey: computed(() => keys.messages(toValue(id) ?? '')),
    queryFn: ({ pageParam }) => fetchMessages(toValue(id) ?? '', pageParam),
    initialPageParam: null as string | null,
    getNextPageParam: (lastPage) => (lastPage.meta.has_more ? lastPage.meta.oldest_id : null),
    enabled: computed(() => !!toValue(id)),
    refetchInterval: 15_000,
  })
}

function cachedConversation(queryClient: ReturnType<typeof useQueryClient>, id: string): Conversation | undefined {
  return (
    queryClient.getQueryData<Conversation>(keys.conversation(id)) ??
    queryClient
      .getQueriesData<ConversationData>({ queryKey: keys.conversations() })
      .flatMap(([, data]) => data?.pages.flatMap((page) => page.data) ?? [])
      .find((conversation) => conversation.id === id)
  )
}

function patchConversation(
  queryClient: ReturnType<typeof useQueryClient>,
  id: string,
  patch: (conversation: Conversation) => Conversation,
) {
  queryClient.setQueriesData<ConversationData>({ queryKey: keys.conversations() }, (old) => {
    if (!old) {
      return old
    }
    return {
      ...old,
      pages: old.pages.map((page) => ({
        ...page,
        data: page.data.map((conversation) => (conversation.id === id ? patch(conversation) : conversation)),
      })),
    }
  })
  queryClient.setQueryData<Conversation>(keys.conversation(id), (old) => (old ? patch(old) : old))
}

export function useSendMessage(id: MaybeRefOrGetter<string | undefined>) {
  const queryClient = useQueryClient()
  const quietLanguage = useQuietLanguage()

  return useMutation({
    mutationFn: async (input: MessageInput) =>
      sendMessage(toValue(id) ?? '', { ...input, language: input.language ?? (await quietLanguage(input.message)) }),
    onSuccess: (message: DirectMessage) => {
      const key = message.conversation_id
      const before = cachedConversation(queryClient, key)
      queryClient.setQueryData<MessageData>(keys.messages(key), (old) => {
        if (!old || old.pages.length === 0) {
          return old
        }
        const [first, ...rest] = old.pages
        if (first.data.some((item) => item.id === message.id)) {
          return old
        }
        return { ...old, pages: [{ ...first, data: [message, ...first.data] }, ...rest] }
      })
      patchConversation(queryClient, key, (conversation) => ({
        ...conversation,
        state: conversation.state === 'request' ? 'active' : conversation.state,
        hidden: false,
        last_message: message,
        updated_at: message.created_at,
      }))
      if (before && (before.state === 'request' || before.hidden)) {
        queryClient.invalidateQueries({ queryKey: keys.conversations() })
        refreshCounts(queryClient)
      }
    },
  })
}

function patchMessage(
  queryClient: ReturnType<typeof useQueryClient>,
  conversationId: string,
  messageId: string,
  patch: (message: DirectMessage) => DirectMessage,
) {
  queryClient.setQueryData<MessageData>(keys.messages(conversationId), (old) =>
    old
      ? {
          ...old,
          pages: old.pages.map((page) => ({
            ...page,
            data: page.data.map((item) => (item.id === messageId ? patch(item) : item)),
          })),
        }
      : old,
  )
}

export function useLikeMessage() {
  const queryClient = useQueryClient()
  const { user } = useSession()

  return useMutation({
    mutationFn: ({ message, like }: { message: DirectMessage; like: boolean }): Promise<MessageLikeState> =>
      like ? likeMessage(message.conversation_id, message.id) : unlikeMessage(message.conversation_id, message.id),
    onMutate: async ({ message, like }) => {
      const key = keys.messages(message.conversation_id)
      await queryClient.cancelQueries({ queryKey: key })
      const previous = queryClient.getQueryData<MessageData>(key)
      patchMessage(queryClient, message.conversation_id, message.id, (item) => applyLike(item, like, user.value?.id))
      return { previous }
    },
    onError: (_error, { message }, context) => {
      if (context?.previous) {
        queryClient.setQueryData(keys.messages(message.conversation_id), context.previous)
      }
    },
    onSuccess: (state) => {
      patchMessage(queryClient, state.conversation_id, state.id, (item) => ({
        ...item,
        liked: state.liked,
        likes_count: state.likes_count,
        liked_by: state.liked_by,
      }))
      queryClient.invalidateQueries({ queryKey: keys.conversations() })
    },
  })
}

export function useDeleteMessage() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: async (message: DirectMessage) => {
      try {
        await deleteMessage(message.conversation_id, message.id)
      } catch (error) {
        if (getErrorStatus(error) !== 404) {
          throw error
        }
      }
      return message
    },
    onSuccess: async (message) => {
      const key = message.conversation_id
      await queryClient.cancelQueries({ queryKey: keys.messages(key) })
      const data = queryClient.setQueryData<MessageData>(keys.messages(key), (old) =>
        old
          ? {
              ...old,
              pages: old.pages.map((page) => ({ ...page, data: page.data.filter((item) => item.id !== message.id) })),
            }
          : old,
      )
      const newest = data?.pages.flatMap((page) => page.data)[0] ?? null
      patchConversation(queryClient, key, (conversation) =>
        conversation.last_message?.id === message.id ? { ...conversation, last_message: newest } : conversation,
      )
      queryClient.invalidateQueries({ queryKey: keys.conversations() })
    },
  })
}

export function useMarkConversationRead() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: (id: string) => markConversationRead(id),
    onMutate: (id) => {
      patchConversation(queryClient, id, (conversation) => ({ ...conversation, unread_count: 0 }))
    },
    onSuccess: () => {
      if ((queryClient.getQueryData<UnreadCounts>(keys.counts())?.messages.primary ?? 0) > 0) {
        refreshCounts(queryClient)
      }
    },
  })
}

export function useConversationAction() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: ({ id, action }: { id: string; action: ConversationAction }) => updateConversation(id, action),
    onSuccess: (state) => {
      patchConversation(queryClient, state.id, (conversation) => ({
        ...conversation,
        state: state.state,
        unread_count: state.unread_count,
        muted: state.muted,
        hidden: state.hidden,
      }))
      queryClient.invalidateQueries({ queryKey: keys.conversations() })
      refreshCounts(queryClient)
    },
  })
}

export function useMarkAllRead() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: (inbox: Inbox) => markAllConversationsRead(inbox),
    onSuccess: (result, inbox) => {
      queryClient.setQueryData<ConversationData>(keys.conversationList(inbox), (old) =>
        old
          ? {
              ...old,
              pages: old.pages.map((page) => ({
                ...page,
                data: page.data.map((conversation) => ({ ...conversation, unread_count: 0 })),
              })),
            }
          : old,
      )
      patchCounts(queryClient, (counts) => ({ ...counts, messages: result.counts }))
      queryClient.invalidateQueries({ queryKey: keys.conversations() })
    },
  })
}

export function useStartConversation() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: (recipientIds: string[]) => createConversation(recipientIds),
    onSuccess: (conversation) => {
      queryClient.setQueryData(keys.conversation(conversation.id), conversation)
      queryClient.invalidateQueries({ queryKey: keys.conversations() })
    },
  })
}
