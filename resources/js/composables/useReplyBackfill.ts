import type { MaybeRefOrGetter } from 'vue'
import { fetchReplyBackfill, type ReplyBackfill } from '@/api/statuses'
import { useBackfill } from '@/composables/useBackfill'

export function useReplyBackfill(
  id: MaybeRefOrGetter<string>,
  initial: MaybeRefOrGetter<ReplyBackfill | null | undefined>,
  onFound: () => Promise<void> | void,
) {
  return useBackfill(id, initial, (key) => fetchReplyBackfill(key).then((res) => res.backfill), onFound)
}
