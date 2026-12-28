export type AltTextLayout = 'list' | 'split' | 'focus'

export interface AltTextCounts {
  total: number
  missing: number
}

export interface AltTextPhoto {
  id: string
  status_id: string
  created_at: string | null
  text: string
  position: number
  album: number
  url: string
  preview_url: string
  width: number | null
  height: number | null
}

export interface AltTextPage {
  data: AltTextPhoto[]
  meta: AltTextCounts & { next_cursor: string | null }
}

export interface AltTextSquare {
  color: string | null
  total: number
  missing: number
  last: { status_id: string; id: string }
}

export interface AltTextSquares {
  per: number
  squares: AltTextSquare[]
}

export interface AltTextSaved extends AltTextCounts {
  id: string
  description: string
}
