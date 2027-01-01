import { describe, expect, it } from 'vitest'
import type { Collection, CollectionThumbnail } from '@/types/pixelfed'
import { collectionCover, collectionCoverVideo } from '@/utils/collections'

const VIDEO = 'https://cdn.example/m/_v2/1/clip.mp4'
const POSTER = 'https://cdn.example/m/_v2/1/clip_thumb.jpeg'
const PLACEHOLDER = 'https://pixelfed.test/storage/no-preview.png'

function thumb(extra: Partial<CollectionThumbnail>): CollectionThumbnail {
  return {
    status_id: '1',
    type: 'video',
    url: VIDEO,
    preview_url: PLACEHOLDER,
    blurhash: null,
    ...extra,
  }
}

function collection(thumbnail: CollectionThumbnail | null): Collection {
  return { thumbnail } as Collection
}

describe('collectionCoverVideo', () => {
  it('returns the video when the poster is the no-preview placeholder', () => {
    expect(collectionCoverVideo(thumb({}))).toBe(VIDEO)
    expect(collectionCover(collection(thumb({})))).toBeNull()
  })

  it('returns the video when the preview is the video file itself', () => {
    expect(collectionCoverVideo(thumb({ preview_url: VIDEO }))).toBe(VIDEO)
  })

  it('keeps a real poster image as the cover', () => {
    const item = thumb({ preview_url: POSTER })
    expect(collectionCoverVideo(item)).toBeNull()
    expect(collectionCover(collection(item))).toBe(POSTER)
  })

  it('does not treat image covers as videos', () => {
    const item = thumb({ type: 'image', url: POSTER, preview_url: POSTER })
    expect(collectionCoverVideo(item)).toBeNull()
    expect(collectionCover(collection(item))).toBe(POSTER)
  })

  it('handles a missing thumbnail', () => {
    expect(collectionCoverVideo(null)).toBeNull()
    expect(collectionCover(collection(null))).toBeNull()
  })
})
