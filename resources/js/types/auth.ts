import type { CustomEmoji } from '@/types/pixelfed'

export interface MastodonAuthConfig {
  default_only: boolean
  custom_only: boolean
}

export type MastodonRedirectResult =
  | { domain: string; ready: true; dsh: string }
  | { domain: string; ready: false; action: 'incompatible_domain' | 'blocked_domain' }

export type MastodonSessionAction = 'onboard' | 'redirect_existing_user' | 'max_uses_reached'

export interface MastodonProfile {
  id: string
  username: string
  acct: string
  display_name: string
  emojis?: CustomEmoji[]
  note: string
  avatar: string
  url: string
  _webfinger: string
  _domain: string
}

export interface MastodonFollowing {
  id: string
  username: string
  acct: string
  display_name?: string
  emojis?: CustomEmoji[]
  avatar?: string
  url: string
}

export interface MastodonSignupInput {
  username: string
  email: string
  name: string
  password: string
  password_confirmation: string
}

export type MastodonLoginResult = { action: '2fa'; redirect: string } | number[]
