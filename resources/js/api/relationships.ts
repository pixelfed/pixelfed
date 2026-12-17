import { deleteJson, postJson } from '@/lib/http'
import { getPaginated, type Paginated } from '@/lib/pagination'
import type { Account, Relationship } from '@/types/pixelfed'
import type { FollowedTag } from '@/types/settings'

export function fetchMutedAccounts(pageUrl: string | null): Promise<Paginated<Account>> {
  return getPaginated<Account>(pageUrl ?? '/api/v1/mutes?limit=40')
}

export function fetchBlockedAccounts(pageUrl: string | null): Promise<Paginated<Account>> {
  return getPaginated<Account>(pageUrl ?? '/api/v1/blocks?limit=40')
}

export function fetchDomainBlocks(pageUrl: string | null): Promise<Paginated<string>> {
  return getPaginated<string>(pageUrl ?? '/api/v1/domain_blocks?limit=100')
}

export function blockDomain(domain: string): Promise<unknown> {
  const value = domain.trim()
  const url = /^https?:\/\//i.test(value) ? value : `https://${value}`
  return postJson('/api/v1/domain_blocks', { domain: url })
}

export function unblockDomain(domain: string): Promise<unknown> {
  return deleteJson('/api/v1/domain_blocks', { data: { domain } })
}

export function fetchFollowedTags(pageUrl: string | null): Promise<Paginated<FollowedTag>> {
  return getPaginated<FollowedTag>(pageUrl ?? '/api/v1/followed_tags?limit=40')
}

export function unfollowTag(name: string): Promise<unknown> {
  return postJson(`/api/v1/tags/${encodeURIComponent(name)}/unfollow`)
}

export function muteAccount(id: string): Promise<Relationship> {
  return postJson<Relationship>(`/api/v1/accounts/${id}/mute`)
}

export function unmuteAccount(id: string): Promise<Relationship> {
  return postJson<Relationship>(`/api/v1/accounts/${id}/unmute`)
}

export function blockAccount(id: string): Promise<Relationship> {
  return postJson<Relationship>(`/api/v1/accounts/${id}/block`)
}

export function unblockAccount(id: string): Promise<Relationship> {
  return postJson<Relationship>(`/api/v1/accounts/${id}/unblock`)
}

export function removeFollower(id: string): Promise<Relationship> {
  return postJson<Relationship>(`/api/v1/accounts/${id}/remove_from_followers`)
}
