export type PortfolioTemplate = 'gallery' | 'editorial' | 'darkroom' | 'index'
export type PortfolioLayout = 'grid' | 'masonry' | 'rows' | 'slideshow'
export type PortfolioShape = 'square' | 'portrait' | 'original'
export type PortfolioSpacing = 'none' | 'small' | 'large'
export type PortfolioTheme = 'light' | 'dark' | 'custom'
export type PortfolioFont = 'sans' | 'serif' | 'mono'
export type PortfolioSource = 'recent' | 'curated'
export type PortfolioSensitive = 'hide' | 'blur'

export interface PortfolioColors {
  background: string
  text: string
  accent: string
}

export interface PortfolioDisplaySettings {
  template: PortfolioTemplate
  layout: PortfolioLayout
  columns: number
  shape: PortfolioShape
  spacing: PortfolioSpacing
  theme: PortfolioTheme
  colors: PortfolioColors
  font: PortfolioFont
  title: string | null
  tagline: string | null
  statement: string | null
  cv: string | null
  cv_label: string | null
  source: PortfolioSource
  sensitive: PortfolioSensitive
  show_avatar: boolean
  show_bio: boolean
  show_captions: boolean
  show_license: boolean
  show_location: boolean
  show_date: boolean
  show_link: boolean
  show_profile_button: boolean
  show_website: boolean
  rss_enabled: boolean
  show_rss_button: boolean
}

export interface PortfolioSettings extends PortfolioDisplaySettings {
  active: boolean
  custom_colors: PortfolioColors
  cover_status_id: string | null
  galleries: string[]
}

export interface PortfolioEmoji {
  shortcode: string
  url: string
}

export interface PortfolioAccount {
  id: string
  username: string
  handle?: string | null
  display_name: string
  emojis?: PortfolioEmoji[]
  avatar: string | null
  bio: string | null
  website: string | null
  url: string | null
}

export interface PortfolioMedia {
  id: string
  type: 'image' | 'video'
  url: string
  preview_url: string
  blurhash: string | null
  focus?: { x: number; y: number } | null
  width: number | null
  height: number | null
  description: string | null
}

export interface PortfolioPost {
  id: string
  url: string | null
  created_at: string | null
  caption: string | null
  sensitive: boolean
  spoiler_text: string | null
  emojis?: PortfolioEmoji[]
  place: { name: string; country: string | null } | null
  license: { title: string; url: string | null } | null
  media: PortfolioMedia[]
}

export interface PortfolioGallery {
  id: string
  title: string
  description: string | null
  cover: { url: string; preview_url: string; blurhash: string | null; focus?: { x: number; y: number } | null } | null
  posts?: PortfolioPost[]
}

export interface PortfolioCover {
  status_id: string
  url: string
  blurhash: string | null
  focus?: { x: number; y: number } | null
}

export interface PortfolioUrls {
  portfolio: string
  profile: string | null
  rss: string | null
  app: string
}

export interface PortfolioPostDetail {
  gallery: string | null
  post: PortfolioPost
  previous_id: string | null
  next_id: string | null
}

export interface PortfolioFeedPage {
  gallery: string | null
  data: PortfolioPost[]
  next_cursor: string | null
}

export interface PortfolioBootstrap {
  base: string
  missing?: boolean
  account: PortfolioAccount
  settings: PortfolioDisplaySettings
  galleries: PortfolioGallery[]
  cover: PortfolioCover | null
  urls: PortfolioUrls
  feed?: PortfolioFeedPage
  post?: PortfolioPostDetail
  edit?: string
}

export type PortfolioTarget =
  | { name: 'home' }
  | { name: 'cv' }
  | { name: 'gallery'; id: string }
  | { name: 'post'; id: string; gallery?: string | null }
