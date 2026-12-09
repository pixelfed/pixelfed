const CACHE = 'pf-share-v1'
const ID = /^[a-z0-9]{6,32}$/

interface SharedMeta {
  title?: string
  text?: string
  url?: string
  files?: { key: string; name: string; type: string }[]
}

export interface SharedPayload {
  files: File[]
  text: string
}

export function sharedText(parts: (string | null | undefined)[]): string {
  const clean = [...new Set(parts.map((part) => (part ?? '').trim()).filter(Boolean))]
  return clean.filter((part) => !clean.some((other) => other !== part && other.includes(part))).join('\n')
}

export async function takeShared(id: string): Promise<SharedPayload | null> {
  if (!ID.test(id) || typeof caches === 'undefined') {
    return null
  }
  try {
    const cache = await caches.open(CACHE)
    const metaResponse = await cache.match(`/__share/${id}`)
    if (!metaResponse) {
      return null
    }
    const meta = (await metaResponse.json()) as SharedMeta
    const files: File[] = []
    for (const item of meta.files ?? []) {
      const response = await cache.match(item.key)
      if (response) {
        const blob = await response.blob()
        files.push(new File([blob], item.name || 'shared', { type: item.type || blob.type }))
      }
      await cache.delete(item.key)
    }
    await cache.delete(`/__share/${id}`)
    return { files, text: sharedText([meta.text || meta.title, meta.url]) }
  } catch {
    return null
  }
}
