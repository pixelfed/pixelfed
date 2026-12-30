import { deleteJson, getJson, postJson } from '@/lib/http'
import type { YearReview, YearReviewSummary } from '@/types/yearReview'

export function fetchYearReviews(): Promise<YearReviewSummary[]> {
  return getJson<YearReviewSummary[]>('/api/v1.2/year-reviews')
}

export function fetchYearReview(year: number): Promise<YearReview> {
  return getJson<YearReview>(`/api/v1.2/year-reviews/${year}`)
}

export function buildYearReview(year: number, timezone: string | null): Promise<YearReview> {
  return postJson<YearReview>(`/api/v1.2/year-reviews/${year}`, timezone ? { timezone } : {})
}

export function hideYearReviewPhoto(year: number, id: string): Promise<YearReview> {
  return postJson<YearReview>(`/api/v1.2/year-reviews/${year}/photos/${id}/hide`)
}

export function unhideYearReviewPhoto(year: number, id: string): Promise<YearReview> {
  return deleteJson<YearReview>(`/api/v1.2/year-reviews/${year}/photos/${id}/hide`)
}
