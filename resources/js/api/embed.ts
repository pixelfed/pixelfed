import { getJson } from '@/lib/http'

export interface OEmbed {
  type: string
  title: string
  width: number
  height: number
  html: string
}

export function fetchOEmbed(url: string): Promise<OEmbed> {
  return getJson<OEmbed>(`/api/oembed?${new URLSearchParams({ url, maxwidth: '400' }).toString()}`, {
    skipAuthRedirect: true,
  })
}
