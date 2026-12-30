import { useInfiniteQuery, useMutation, useQuery, useQueryClient, type InfiniteData } from '@tanstack/vue-query'
import { computed, toValue, type MaybeRefOrGetter } from 'vue'
import { keys } from '@/api/keys'
import { requireSignIn } from '@/lib/auth'
import { fetchTag, fetchTagTimeline, followTag, unfollowTag } from '@/api/tags'
import { keepPe, type Paginated } from '@/lib/pagination'
import type { Tag } from '@/types/pixelfed'
import type { FollowedTag } from '@/types/settings'

type FollowedPages = InfiniteData<Paginated<FollowedTag>>

function syncFollowed(pages: FollowedPages | undefined, tag: Tag, following: boolean): FollowedPages | undefined {
  if (!pages) {
    return pages
  }
  const name = tag.name.toLowerCase()
  const without = pages.pages.map((page) => ({
    ...page,
    data: page.data.filter((item) => item.name.toLowerCase() !== name),
  }))
  if (following && without[0]) {
    without[0] = { ...without[0], data: [{ name: tag.name, url: tag.url ?? '', following: true }, ...without[0].data] }
  }
  return { ...pages, pages: without }
}

export function useTag(name: MaybeRefOrGetter<string>) {
  return useQuery({
    queryKey: computed(() => keys.tag(toValue(name))),
    queryFn: () => fetchTag(toValue(name)),
    staleTime: 60_000,
  })
}

export function useTagTimeline(
  name: MaybeRefOrGetter<string>,
  media: MaybeRefOrGetter<boolean> = true,
  sensitive: MaybeRefOrGetter<boolean> = false,
) {
  return useInfiniteQuery({
    queryKey: computed(() =>
      keys.timeline(`${toValue(media) ? 'tag' : 'tag-all'}${toValue(sensitive) ? '-nsfw' : ''}:${toValue(name)}`),
    ),
    queryFn: ({ pageParam }) => fetchTagTimeline(toValue(name), pageParam, toValue(media), toValue(sensitive)),
    initialPageParam: null as string | null,
    getNextPageParam: (lastPage) => keepPe(lastPage.next),
  })
}

export function useTagFollow() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: (tag: Tag) => (tag.following ? unfollowTag(tag.name) : followTag(tag.name)),
    onMutate: (tag) => {
      if (!requireSignIn()) {
        throw new Error('Sign in required')
      }
      queryClient.setQueryData<Tag>(keys.tag(tag.name), (old) => (old ? { ...old, following: !tag.following } : old))
    },
    onError: (_error, tag) => {
      queryClient.setQueryData<Tag>(keys.tag(tag.name), (old) => (old ? { ...old, following: tag.following } : old))
    },
    onSuccess: (_result, tag) => {
      queryClient.setQueryData<FollowedPages>(keys.followedTags(), (old) => syncFollowed(old, tag, !tag.following))
      queryClient.invalidateQueries({ queryKey: keys.followedTags() })
    },
  })
}
