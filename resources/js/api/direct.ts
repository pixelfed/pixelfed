import { deleteJson, getJson, postJson } from '@/lib/http'
import type { Conversation, ConversationPage, DirectMessage, LinkCard, MessagePage } from '@/types/direct'

const BASE = '/api/v1.1/direct/conversations'

export interface MessageInput {
  message?: string
  media_ids?: string[]
  link_preview?: boolean
  language?: string
}

export function fetchConversations(cursor: string | null): Promise<ConversationPage> {
  const page = cursor ? `&cursor=${encodeURIComponent(cursor)}` : ''
  return getJson<ConversationPage>(`${BASE}?limit=20${page}`)
}

export function fetchConversation(id: string): Promise<Conversation> {
  return getJson<Conversation>(`${BASE}/${id}`)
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
