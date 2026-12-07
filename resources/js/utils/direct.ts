import type { Conversation, DirectMessage, StoryContext } from '@/types/direct'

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
