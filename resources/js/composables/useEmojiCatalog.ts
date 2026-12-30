import { useQuery } from '@tanstack/vue-query'
import { computed, shallowRef, toValue, type MaybeRefOrGetter } from 'vue'
import { fetchCustomEmojis } from '@/api/emoji'
import { customPickerEmoji, emojiLocale, loadEmojiCatalog, type EmojiCatalog } from '@/lib/emoji/data'

export const emojiCatalog = shallowRef<EmojiCatalog | null>(null)
const failed = shallowRef(false)
let loading: Promise<EmojiCatalog | null> | null = null

export function loadCatalog(): Promise<EmojiCatalog | null> {
  if (!loading) {
    failed.value = false
    loading = loadEmojiCatalog(emojiLocale())
      .then((result) => {
        emojiCatalog.value = result
        return result
      })
      .catch(() => {
        failed.value = true
        loading = null
        return null
      })
  }
  return loading
}

export function useCustomEmojis(enabled: MaybeRefOrGetter<boolean> = true) {
  const query = useQuery({
    queryKey: ['custom-emojis'],
    queryFn: fetchCustomEmojis,
    staleTime: 60 * 60 * 1000,
    gcTime: Infinity,
    enabled: computed(() => toValue(enabled)),
  })

  return computed(() => customPickerEmoji(query.data.value))
}

export function useEmojiCatalog() {
  return {
    catalog: emojiCatalog,
    failed,
    load: loadCatalog,
    custom: useCustomEmojis(),
  }
}
