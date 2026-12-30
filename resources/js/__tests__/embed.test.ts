import { describe, expect, it } from 'vitest'
import {
  DEFAULT_EMBED_OPTIONS,
  embedIframeCode,
  embedLabel,
  embedScriptCode,
  embedSrc,
  type EmbedTarget,
} from '@/utils/embed'

const post: EmbedTarget = { kind: 'post', url: 'https://pixelfed.social/p/mono.walks/123', acct: 'mono.walks' }
const video: EmbedTarget = { ...post, video: true }
const profile: EmbedTarget = { kind: 'profile', url: 'https://pixelfed.social/mono.walks', acct: 'mono.walks' }

describe('embedLabel', () => {
  it('names photos, videos and profiles', () => {
    expect(embedLabel(post)).toBe('Photo by @mono.walks on Pixelfed')
    expect(embedLabel(video)).toBe('Video by @mono.walks on Pixelfed')
    expect(embedLabel(profile)).toBe('@mono.walks on Pixelfed')
  })
})

describe('embedSrc', () => {
  it('points at the embed page with only the changed options', () => {
    expect(embedSrc(post, DEFAULT_EMBED_OPTIONS)).toBe('https://pixelfed.social/p/mono.walks/123/embed')
    expect(embedSrc(post, { ...DEFAULT_EMBED_OPTIONS, caption: false, likes: false, theme: 'dark' })).toBe(
      'https://pixelfed.social/p/mono.walks/123/embed?caption=false&likes=false&theme=dark',
    )
  })

  it('uses the profile path and post count', () => {
    expect(embedSrc(profile, { ...DEFAULT_EMBED_OPTIONS, posts: 12 })).toBe(
      'https://pixelfed.social/mono.walks/embed?posts=12',
    )
    expect(embedSrc({ ...profile, url: 'https://pixelfed.social/@mono.walks/' }, DEFAULT_EMBED_OPTIONS)).toBe(
      'https://pixelfed.social/mono.walks/embed',
    )
  })

  it('can force a preview theme', () => {
    expect(embedSrc(post, DEFAULT_EMBED_OPTIONS, 'light')).toBe(
      'https://pixelfed.social/p/mono.walks/123/embed?theme=light',
    )
  })
})

describe('embed code', () => {
  it('builds the script snippet with a link inside', () => {
    expect(embedScriptCode(post, { ...DEFAULT_EMBED_OPTIONS, likes: false })).toBe(
      [
        '<blockquote class="pixelfed-embed" data-pixelfed="https://pixelfed.social/p/mono.walks/123" data-likes="false">',
        '  <a href="https://pixelfed.social/p/mono.walks/123">Photo by @mono.walks on Pixelfed</a>',
        '</blockquote>',
        '<script async src="https://pixelfed.social/embed.js"></script>',
      ].join('\n'),
    )
    expect(embedScriptCode(profile, { ...DEFAULT_EMBED_OPTIONS, posts: 6, theme: 'light' })).toContain(
      'data-posts="6" data-theme="light"',
    )
  })

  it('builds the iframe snippet with a height', () => {
    expect(embedIframeCode(post, DEFAULT_EMBED_OPTIONS, 640.4)).toBe(
      '<iframe src="https://pixelfed.social/p/mono.walks/123/embed" class="pixelfed__embed" title="Photo by @mono.walks on Pixelfed" width="400" height="640" style="max-width:100%;border:0" loading="lazy" allowfullscreen></iframe>',
    )
  })

  it('escapes attribute values', () => {
    const odd: EmbedTarget = { kind: 'post', url: 'https://pixelfed.social/p/a/1?x="y"&z', acct: 'a' }
    expect(embedScriptCode(odd, DEFAULT_EMBED_OPTIONS)).toContain(
      'data-pixelfed="https://pixelfed.social/p/a/1?x=&quot;y&quot;&amp;z"',
    )
  })
})
