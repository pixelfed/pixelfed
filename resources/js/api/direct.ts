import { deleteJson, getJson, postJson } from '@/lib/http'
import type {
  Conversation,
  ConversationAction,
  ConversationPage,
  ConversationState,
  DirectMessage,
  Inbox,
  LinkCard,
  MarkAllRead,
  MessageLikeState,
  MessagePage,
} from '@/types/direct'

const BASE = '/api/v1.1/direct/conversations'
const V12 = '/api/v1.2/direct/conversations'

export interface MessageInput {
  message?: string
  media_ids?: string[]
  link_preview?: boolean
  language?: string
}

export function fetchConversations(cursor: string | null, inbox: Inbox = 'primary'): Promise<ConversationPage> {
  const page = cursor ? `&cursor=${encodeURIComponent(cursor)}` : ''
  return getJson<ConversationPage>(`${V12}?limit=20&filter=${inbox}${page}`)
}

export function markAllConversationsRead(inbox: Inbox): Promise<MarkAllRead> {
  return postJson<MarkAllRead>(`${V12}/read`, { filter: inbox })
}

export function updateConversation(id: string, action: ConversationAction): Promise<ConversationState> {
  return postJson<ConversationState>(`${BASE}/${id}/${action}`)
}

export function fetchConversation(id: string): Promise<Conversation> {
  return getJson<Conversation>(`${V12}/${id}`)
}

export function createConversation(recipientIds: string[]): Promise<Conversation> {
  return postJson<Conversation>(BASE, { recipient_ids: recipientIds })
}

export function fetchMessages(id: string, maxId: string | null): Promise<MessagePage> {
  const page = maxId ? `&max_id=${encodeURIComponent(maxId)}` : ''
  return getJson<MessagePage>(`/api/v1.2/direct/conversations/${id}/messages?limit=30${page}`)
}

export interface ConversationChat {
  chat: boolean
  software: string | null
  host: string | null
}

export function fetchConversationChat(id: string): Promise<ConversationChat> {
  return getJson<ConversationChat>(`/api/v1.2/direct/conversations/${id}/chat`)
}

export function sendMessage(id: string, input: MessageInput): Promise<DirectMessage> {
  return postJson<DirectMessage>(`/api/v1.2/direct/conversations/${id}/messages`, input)
}

export function fetchLinkPreview(url: string): Promise<{ card: LinkCard | null; pending?: boolean }> {
  return getJson<{ card: LinkCard | null; pending?: boolean }>(
    `/api/v1.2/direct/link-preview?url=${encodeURIComponent(url)}`,
  )
}

export function markConversationRead(id: string): Promise<unknown> {
  return postJson(`${BASE}/${id}/read`)
}

export function deleteMessage(id: string, messageId: string): Promise<unknown> {
  return deleteJson(`${BASE}/${id}/messages/${messageId}`)
}

export function likeMessage(id: string, messageId: string): Promise<MessageLikeState> {
  return postJson<MessageLikeState>(`${V12}/${id}/messages/${messageId}/like`)
}

export function unlikeMessage(id: string, messageId: string): Promise<MessageLikeState> {
  return deleteJson<MessageLikeState>(`${V12}/${id}/messages/${messageId}/like`)
}
