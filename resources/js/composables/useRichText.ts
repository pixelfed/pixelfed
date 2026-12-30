import { computed, toValue, type MaybeRefOrGetter } from 'vue'
import { parseRich, richLength, type RichSource } from '@/utils/richText'

export function useRichText(source: MaybeRefOrGetter<RichSource>) {
  const nodes = computed(() => parseRich(toValue(source)))
  const length = computed(() => richLength(nodes.value))

  return {
    nodes,
    length,
  }
}
