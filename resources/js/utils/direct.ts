import type { Conversation, ConversationLike, DirectMessage, StoryContext } from '@/types/direct'
import type { Account } from '@/types/pixelfed'
import { CARD_NOUN, findUrls, linkHost, linkOnlyKind } from '@/utils/linkCards'

export function conversationTitle(conversation: Conversation): string {
  if (conversation.name) {
    return conversation.name
  }
  const names = conversation.participants.map((account) => account.acct)
  return names.length > 0 ? names.join(', ') : 'Conversation'
}

const STORY_TTL_MS = 86_400_000

function metaString(meta: Record<string, unknown> | null | undefined, key: string): string | null {
  const value = meta?.[key]
  return typeof value === 'string' && value !== '' ? value : null
}

export function storyContext(message: DirectMessage, now: number = Date.now()): StoryContext | null {
  if (message.type !== 'story:comment' && message.type !== 'story:react') {
    return null
  }
  const meta = message.meta ?? null
  const reaction = message.type === 'story:react'
  const expiresAt = metaString(meta, 'story_expires_at')
  const ends = expiresAt ? new Date(expiresAt).getTime() : new Date(message.created_at).getTime() + STORY_TTL_MS
  const mediaUrl = metaString(meta, 'story_media_url')
  const verb = reaction ? 'Reacted to' : 'Replied to'
  return {
    kind: reaction ? 'reaction' : 'reply',
    label: message.is_author ? `You ${verb.toLowerCase()} their story` : `${verb} your story`,
    mediaUrl,
    video: metaString(meta, 'story_type') === 'video' || /\.(mp4|webm|mov)(\?|$)/i.test(mediaUrl ?? ''),
    profileId: metaString(meta, 'story_profile_id'),
    reaction: reaction ? (metaString(meta, 'reaction') ?? message.text?.trim() ?? null) : null,
    expired: !mediaUrl || !Number.isFinite(ends) || ends <= now,
  }
}

export function messageText(message: DirectMessage): string {
  return storyContext(message)?.kind === 'reaction' ? '' : (message.text?.trim() ?? '')
}

export interface DeleteCopy {
  icon: 'trash-outline' | 'remove-circle-outline'
  item: string
  sub: string
  title: string
  body: string
  confirm: string
  pending: string
  failed: string
}

function hostOf(account: Account): string | null {
  const host = account.acct.split('@')[1]
  return host ? host : null
}

export function deleteCopy(message: DirectMessage, participants: Account[]): DeleteCopy {
  const kind = storyContext(message)?.kind ?? null
  const one = participants.length === 1 ? participants[0] : null
  const audience = one ? `you and ${one.username}` : 'everyone in this conversation'
  const oneHost = one ? hostOf(one) : null
  const elsewhere = participants.some((account) => hostOf(account) !== null)
  const servers =
    one && oneHost
      ? ` ${one.username} is on ${oneHost}, so their server is asked to remove it too.`
      : elsewhere
        ? ' Other servers in this conversation are asked to remove it too.'
        : ''
  const body = `It will be removed for ${audience}.${servers}`

  if (kind === 'reaction') {
    return {
      icon: 'remove-circle-outline',
      item: 'Remove reaction',
      sub: '',
      title: 'Remove this reaction?',
      body,
      confirm: 'Remove',
      pending: 'Removing',
      failed: 'Could not remove it. Try again.',
    }
  }

  return {
    icon: 'trash-outline',
    item: kind === 'reply' ? 'Delete reply' : 'Delete',
    sub: kind === 'reply' && one ? `Also removes it from ${one.username}’s messages` : '',
    title: kind === 'reply' ? 'Delete this reply?' : 'Delete this message?',
    body,
    confirm: 'Delete',
    pending: 'Deleting',
    failed: 'Could not delete it. Try again.',
  }
}

export function messagePreview(message: DirectMessage | null): string {
  if (!message) {
    return 'No messages yet'
  }
  const story = storyContext(message)
  if (story) {
    const said =
      story.kind === 'reaction'
        ? `${story.label} ${story.reaction ?? ''}`.trim()
        : `${story.label}: ${message.text?.trim() ?? ''}`
    return said
  }
  const body = message.text?.trim()
  const text = body || (message.media.length > 0 ? 'Sent a photo' : 'Sent a message')
  return message.is_author ? `You: ${text}` : text
}

export function inboxPreview(message: DirectMessage | null): string {
  const kind = message ? linkOnlyKind(message) : null
  if (!message || !kind) {
    return messagePreview(message)
  }
  const sent = message.is_author ? 'You sent' : 'Sent'
  if (kind === 'link') {
    return `${sent} a link: ${linkHost(findUrls(message.text ?? '', 1)[0] ?? '')}`
  }
  return `${sent} a ${CARD_NOUN[kind]}`
}

export function applyLike(message: DirectMessage, liked: boolean, viewerId: string | null | undefined): DirectMessage {
  const others = (message.liked_by ?? []).filter((id) => id !== viewerId)
  const likedBy = liked && viewerId ? [...others, viewerId] : others
  const change = liked === !!message.liked ? 0 : liked ? 1 : -1
  return {
    ...message,
    liked,
    liked_by: likedBy,
    likes_count: Math.max(0, (message.likes_count ?? 0) + change),
  }
}

export function likedByLabel(
  message: DirectMessage,
  participants: Account[],
  viewerId: string | null | undefined,
): string {
  const ids = message.liked_by ?? []
  const names = ids
    .filter((id) => id !== viewerId)
    .map((id) => participants.find((account) => account.id === id)?.username)
    .filter((name): name is string => !!name)
  if (message.liked) {
    names.push('you')
  }
  const hidden = Math.max(0, (message.likes_count ?? 0) - names.length)
  if (names.length === 0) {
    return hidden === 1 ? 'Liked by 1 person' : `Liked by ${hidden} people`
  }
  if (hidden > 0) {
    names.push(hidden === 1 ? '1 other' : `${hidden} others`)
  }
  const last = names.pop()
  return `Liked by ${names.length ? `${names.join(', ')} and ${last}` : last}`
}

export function likePreview(
  like: ConversationLike,
  participants: Account[],
  viewerId: string | null | undefined,
): string {
  const whose = like.message_author_id === viewerId ? 'your message' : 'a message'
  if (like.is_author || like.account_id === viewerId) {
    return `You liked ${whose}`
  }
  const name = participants.find((account) => account.id === like.account_id)?.username ?? 'Someone'
  return `${name} liked ${whose}`
}

export function latestLike(conversation: Conversation): ConversationLike | null {
  const like = conversation.last_like
  if (!like?.created_at) {
    return null
  }
  const last = conversation.last_message?.created_at
  return !last || new Date(like.created_at).getTime() >= new Date(last).getTime() ? like : null
}

export function dayLabel(input: string, now: Date = new Date()): string {
  const date = new Date(input)
  const startOfDay = (value: Date) => new Date(value.getFullYear(), value.getMonth(), value.getDate()).getTime()
  const days = Math.round((startOfDay(now) - startOfDay(date)) / 86_400_000)

  if (days <= 0) {
    return 'Today'
  }
  if (days === 1) {
    return 'Yesterday'
  }
  return date.toLocaleDateString(undefined, {
    month: 'short',
    day: 'numeric',
    year: date.getFullYear() === now.getFullYear() ? undefined : 'numeric',
  })
}
