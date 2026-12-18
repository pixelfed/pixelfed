import { describe, expect, it } from 'vitest'
import type { MediaAttachment } from '@/types/pixelfed'
import { needsFrame, posterUrl } from '@/utils/media'

const VIDEO = 'https://cdn.example/m/_v2/1/clip.mp4'

function media(extra: Partial<MediaAttachment>): MediaAttachment {
  return { id: '1', type: 'video', url: VIDEO, ...extra }
}

describe('posterUrl', () => {
  it('uses a real poster image', () => {
    const item = media({ preview_url: 'https://cdn.example/m/_v2/1/clip_thumb.jpeg' })
    expect(posterUrl(item)).toBe('https://cdn.example/m/_v2/1/clip_thumb.jpeg')
    expect(needsFrame(item)).toBe(false)
  })

  it('ignores a preview that is the video itself', () => {
    const item = media({ preview_url: VIDEO })
    expect(posterUrl(item)).toBeUndefined()
    expect(needsFrame(item)).toBe(true)
  })

  it('ignores previews that point at video files', () => {
    for (const preview of ['https://a.example/v.mp4?x=1', 'https://a.example/v.webm', 'https://a.example/v.MOV#t=1']) {
      expect(posterUrl(media({ preview_url: preview }))).toBeUndefined()
    }
  })

  it('ignores a preview that matches the remote video', () => {
    const item = media({
      url: 'https://cdn.example/cache/9',
      remote_url: 'https://remote.example/v/9',
      preview_url: 'https://remote.example/v/9',
    })
    expect(posterUrl(item)).toBeUndefined()
  })

  it('still treats the placeholder as missing', () => {
    expect(posterUrl(media({ preview_url: 'https://pixelfed.test/storage/no-preview.png' }))).toBeUndefined()
  })

  it('keeps image previews that match the image', () => {
    const item: MediaAttachment = {
      id: '2',
      type: 'image',
      url: 'https://cdn.example/a.jpg',
      preview_url: 'https://cdn.example/a.jpg',
    }
    expect(posterUrl(item)).toBe('https://cdn.example/a.jpg')
  })
})
