export type EmbedTheme = 'auto' | 'light' | 'dark'

export type EmbedMode = 'script' | 'iframe'

export const EMBED_GRID_SIZES = [6, 9, 12] as const

export const EMBED_WIDTH = 400

export interface EmbedTarget {
  kind: 'post' | 'profile'
  url: string
  acct: string
  video?: boolean
}

export interface EmbedOptions {
  caption: boolean
  likes: boolean
  posts: number
  theme: EmbedTheme
}

export const DEFAULT_EMBED_OPTIONS: EmbedOptions = { caption: true, likes: true, posts: 9, theme: 'auto' }

function attr(value: string): string {
  return value.replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
}

export function embedLabel(target: EmbedTarget): string {
  if (target.kind === 'profile') {
    return `@${target.acct} on Pixelfed`
  }
  return `${target.video ? 'Video' : 'Photo'} by @${target.acct} on Pixelfed`
}

export function embedOrigin(target: EmbedTarget): string {
  return new URL(target.url).origin
}

export function embedSrc(target: EmbedTarget, options: EmbedOptions, theme: EmbedTheme = options.theme): string {
  const url = new URL(target.url)
  const path = url.pathname.replace(/\/+$/, '').replace(/^\/@/, '/')
  const params = new URLSearchParams()
  if (target.kind === 'post') {
    if (!options.caption) {
      params.set('caption', 'false')
    }
    if (!options.likes) {
      params.set('likes', 'false')
    }
  } else if (options.posts !== DEFAULT_EMBED_OPTIONS.posts) {
    params.set('posts', String(options.posts))
  }
  if (theme !== 'auto') {
    params.set('theme', theme)
  }
  const query = params.toString()
  return `${url.origin}${path}/embed${query ? `?${query}` : ''}`
}

export function embedScriptCode(target: EmbedTarget, options: EmbedOptions): string {
  const data: string[] = [`data-pixelfed="${attr(target.url)}"`]
  if (target.kind === 'post') {
    if (!options.caption) {
      data.push('data-caption="false"')
    }
    if (!options.likes) {
      data.push('data-likes="false"')
    }
  } else if (options.posts !== DEFAULT_EMBED_OPTIONS.posts) {
    data.push(`data-posts="${options.posts}"`)
  }
  if (options.theme !== 'auto') {
    data.push(`data-theme="${options.theme}"`)
  }
  return [
    `<blockquote class="pixelfed-embed" ${data.join(' ')}>`,
    `  <a href="${attr(target.url)}">${attr(embedLabel(target))}</a>`,
    '</blockquote>',
    `<script async src="${embedOrigin(target)}/embed.js"></script>`,
  ].join('\n')
}

export function embedIframeCode(target: EmbedTarget, options: EmbedOptions, height: number): string {
  return `<iframe src="${attr(embedSrc(target, options))}" class="pixelfed__embed" title="${attr(embedLabel(target))}" width="${EMBED_WIDTH}" height="${Math.max(1, Math.round(height))}" style="max-width:100%;border:0" loading="lazy" allowfullscreen></iframe>`
}
