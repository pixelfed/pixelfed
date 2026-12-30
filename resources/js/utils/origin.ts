import { appConfig } from '@/lib/config'

export interface Origin {
  url: string
  host: string
}

export function remoteOrigin(url: string | null | undefined): Origin | null {
  if (!url) {
    return null
  }
  let parsed: URL
  try {
    parsed = new URL(url)
  } catch {
    return null
  }
  if (parsed.protocol !== 'https:' && parsed.protocol !== 'http:') {
    return null
  }
  const host = parsed.host.toLowerCase()
  if (host === appConfig.domain.toLowerCase() || host === window.location.host.toLowerCase()) {
    return null
  }
  return { url: parsed.href, host: parsed.hostname.replace(/^www\./, '') }
}
