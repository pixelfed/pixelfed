import { useInfiniteQuery, useMutation, useQueryClient, type InfiniteData } from '@tanstack/vue-query'
import { useRouter } from 'vue-router'
import { archiveStatus, fetchArchives, unarchiveStatus } from '@/api/archives'
import { keys } from '@/api/keys'
import { forgetOwnPost } from '@/composables/useOwnPosts'
import { patchStatus } from '@/composables/useStatusActions'
import { useToast } from '@/composables/useToast'
import { getErrorMessage } from '@/lib/http'
import { keepPe, type Paginated } from '@/lib/pagination'
import type { Status } from '@/types/pixelfed'

type Pages = InfiniteData<Paginated<Status>, string | null>

export function useArchives(enabled: () => boolean = () => true) {
  return useInfiniteQuery({
    queryKey: keys.archives(),
    queryFn: ({ pageParam }) => fetchArchives(pageParam),
    initialPageParam: null as string | null,
    getNextPageParam: (lastPage) => keepPe(lastPage.next),
    enabled,
  })
}

function without(old: Pages | undefined, id: string): Pages | undefined {
  if (!old) {
    return old
  }
  const keep = (item: Status) => item.id !== id && item.reblog?.id !== id
  return { ...old, pages: old.pages.map((page) => ({ ...page, data: page.data.filter(keep) })) }
}

export function useArchiveActions() {
  const queryClient = useQueryClient()
  const toast = useToast()
  const router = useRouter()

  function refreshProfile(status: Status) {
    queryClient.invalidateQueries({ queryKey: keys.accountStatuses(status.account.id) })
    queryClient.invalidateQueries({ queryKey: keys.profiles() })
  }

  const archive = useMutation({
    mutationFn: (status: Status) => archiveStatus(status.id),
    onSuccess: (result, status) => {
      forgetOwnPost(status.id)
      queryClient.setQueriesData<Pages>({ queryKey: keys.timelines() }, (old) => without(old, status.id))
      patchStatus(queryClient, status.id, (current) => ({ ...current, ...result, account: current.account }))
      refreshProfile(status)
      queryClient.invalidateQueries({ queryKey: keys.archives() })
      toast.show({
        message: 'Post archived. Only you can see it now.',
        icon: 'archive-outline',
        action: { label: 'View archive', run: () => router.push({ name: 'archive' }) },
      })
    },
    onError: (error) => toast.show({ message: getErrorMessage(error, 'That did not work. Try again.') }),
  })

  const unarchive = useMutation({
    mutationFn: (status: Status) => unarchiveStatus(status.id),
    onSuccess: (result, status) => {
      queryClient.setQueryData<Pages>(keys.archives(), (old) => without(old, status.id))
      patchStatus(queryClient, status.id, (current) => ({ ...current, ...result, archived_at: null }))
      refreshProfile(status)
      toast.show({
        message: "Post unarchived. It's back on your profile.",
        icon: 'unarchive-outline',
        action: { label: 'Undo', run: () => archive.mutate({ ...status, ...result }) },
      })
    },
    onError: (error) => toast.show({ message: getErrorMessage(error, 'That did not work. Try again.') }),
  })

  return { archive, unarchive }
}
