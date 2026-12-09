import { useInfiniteQuery, useMutation, useQuery, useQueryClient, type InfiniteData } from '@tanstack/vue-query'
import { computed, toValue, type MaybeRefOrGetter } from 'vue'
import {
  actOnAppeal,
  actOnAutospam,
  actOnReport,
  closeReportsByReporter,
  fetchAppeals,
  fetchAutospam,
  fetchAutospamStats,
  fetchMessage,
  fetchMessages,
  fetchReport,
  fetchReportCleanup,
  fetchReports,
  replyToMessage,
  resolveMessage,
  runReportCleanup,
  trainAutospam,
  updateAutospamSettings,
} from '@/api/admin'
import { keys } from '@/api/keys'
import type {
  AdminPageMeta,
  Appeal,
  AppealsPage,
  AppealStatus,
  AutospamAction,
  AutospamKind,
  AutospamPage,
  AutospamSettings,
  AutospamStats,
  AutospamStatus,
  ContactMessage,
  MessagesPage,
  MessageStatus,
  ReportAction,
  ReportFilters,
  ReportSource,
} from '@/types/admin'

function nextPage(last: { meta: AdminPageMeta }): number | undefined {
  return last.meta.has_more ? last.meta.page + 1 : undefined
}

function useCountsInvalidation() {
  const queryClient = useQueryClient()

  return () =>
    Promise.all([
      queryClient.invalidateQueries({ queryKey: keys.adminCounts() }),
      queryClient.invalidateQueries({ queryKey: keys.adminOverview() }),
    ])
}

export function useAdminReports(filters: MaybeRefOrGetter<ReportFilters>) {
  const current = computed(() => toValue(filters))

  return useInfiniteQuery({
    queryKey: computed(() =>
      keys.adminReportList(current.value.status, current.value.source, current.value.reason ?? 'all'),
    ),
    queryFn: ({ pageParam }) => fetchReports(current.value, pageParam),
    initialPageParam: 1,
    getNextPageParam: nextPage,
    staleTime: 15_000,
    refetchInterval: 60_000,
    refetchIntervalInBackground: false,
    placeholderData: (previous) => previous,
  })
}

export function useAdminReport(source: MaybeRefOrGetter<ReportSource>, id: MaybeRefOrGetter<string | null>) {
  return useQuery({
    queryKey: computed(() => keys.adminReport(toValue(source), toValue(id) ?? '')),
    queryFn: () => fetchReport(toValue(source), toValue(id) ?? ''),
    enabled: computed(() => !!toValue(id)),
    staleTime: 15_000,
    retry: false,
  })
}

export function useReportCleanup(enabled: MaybeRefOrGetter<boolean>) {
  return useQuery({
    queryKey: keys.adminReportCleanup(),
    queryFn: fetchReportCleanup,
    enabled: computed(() => toValue(enabled)),
    staleTime: 120_000,
  })
}

export function useReportAction() {
  const queryClient = useQueryClient()
  const invalidateCounts = useCountsInvalidation()

  return useMutation({
    mutationFn: ({ source, id, action }: { source: ReportSource; id: string; action: ReportAction }) =>
      actOnReport(source, id, action),
    onSuccess: () => {
      void Promise.all([queryClient.invalidateQueries({ queryKey: keys.adminReports() }), invalidateCounts()])
    },
  })
}

export function useCloseReporter() {
  const queryClient = useQueryClient()
  const invalidateCounts = useCountsInvalidation()

  return useMutation({
    mutationFn: (id: string) => closeReportsByReporter(id),
    onSuccess: () => {
      void Promise.all([queryClient.invalidateQueries({ queryKey: keys.adminReports() }), invalidateCounts()])
    },
  })
}

export function useRunReportCleanup() {
  const queryClient = useQueryClient()
  const invalidateCounts = useCountsInvalidation()

  return useMutation({
    mutationFn: runReportCleanup,
    onSuccess: () => {
      void Promise.all([queryClient.invalidateQueries({ queryKey: keys.adminReports() }), invalidateCounts()])
    },
  })
}

export function useAutospam(status: MaybeRefOrGetter<AutospamStatus>, kind: MaybeRefOrGetter<AutospamKind>) {
  return useInfiniteQuery({
    queryKey: computed(() => keys.adminAutospamList(toValue(status), toValue(kind))),
    queryFn: ({ pageParam }) => fetchAutospam(toValue(status), toValue(kind), pageParam),
    initialPageParam: 1,
    getNextPageParam: nextPage,
    staleTime: 15_000,
    refetchInterval: 60_000,
    refetchIntervalInBackground: false,
    placeholderData: (previous) => previous,
  })
}

export function useAutospamStats() {
  return useQuery({
    queryKey: keys.adminAutospamStats(),
    queryFn: fetchAutospamStats,
    staleTime: 30_000,
  })
}

function removeFromPages<T extends { data: { id: string }[] }>(
  data: InfiniteData<T> | undefined,
  ids: Set<string>,
): InfiniteData<T> | undefined {
  if (!data) {
    return data
  }
  return {
    ...data,
    pages: data.pages.map((page) => ({ ...page, data: page.data.filter((item) => !ids.has(item.id)) })),
  }
}

export function useAutospamAction() {
  const queryClient = useQueryClient()
  const invalidateCounts = useCountsInvalidation()

  return useMutation({
    mutationFn: ({ id, action }: { id: string; action: AutospamAction; accountId?: string | null }) =>
      actOnAutospam(id, action),
    onSuccess: (_result, { id, action, accountId }) => {
      const sameAccount = action === 'spam_account' || action === 'not_spam_account'
      for (const [key, data] of queryClient.getQueriesData<InfiniteData<AutospamPage>>({
        queryKey: keys.adminAutospam(),
      })) {
        if (!data || !('pages' in data)) {
          continue
        }
        const ids = new Set<string>([id])
        if (sameAccount && accountId) {
          for (const page of data.pages) {
            for (const item of page.data) {
              if (item.account?.id === accountId) {
                ids.add(item.id)
              }
            }
          }
        }
        queryClient.setQueryData(key, removeFromPages(data, ids))
      }
      return Promise.all([queryClient.invalidateQueries({ queryKey: keys.adminAutospam() }), invalidateCounts()])
    },
  })
}

export function useTrainAutospam() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: trainAutospam,
    onSuccess: () => queryClient.invalidateQueries({ queryKey: keys.adminAutospamStats() }),
  })
}

export function useAutospamSettings() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: (input: Partial<Pick<AutospamSettings, 'enabled' | 'filter'>>) => updateAutospamSettings(input),
    onSuccess: (settings) => {
      queryClient.setQueryData<AutospamStats>(keys.adminAutospamStats(), (stats) =>
        stats ? { ...stats, settings } : stats,
      )
    },
  })
}

export function useAppeals(status: MaybeRefOrGetter<AppealStatus>) {
  return useInfiniteQuery({
    queryKey: computed(() => keys.adminAppealList(toValue(status))),
    queryFn: ({ pageParam }) => fetchAppeals(toValue(status), pageParam),
    initialPageParam: 1,
    getNextPageParam: nextPage,
    staleTime: 15_000,
    placeholderData: (previous) => previous,
  })
}

export function useAppealAction() {
  const queryClient = useQueryClient()
  const invalidateCounts = useCountsInvalidation()

  return useMutation({
    mutationFn: ({ id, action, kind }: { id: string; action: 'approve' | 'dismiss'; kind?: Appeal['kind'] }) =>
      actOnAppeal(id, action, kind),
    onSuccess: (_result, { id }) => {
      queryClient.setQueryData<InfiniteData<AppealsPage>>(keys.adminAppealList('open'), (data) =>
        removeFromPages(data, new Set([id])),
      )
      return Promise.all([
        queryClient.invalidateQueries({ queryKey: keys.adminAppeals() }),
        queryClient.invalidateQueries({ queryKey: keys.adminAutospam() }),
        invalidateCounts(),
      ])
    },
  })
}

export function useAdminMessages(status: MaybeRefOrGetter<MessageStatus>) {
  return useInfiniteQuery({
    queryKey: computed(() => keys.adminMessageList(toValue(status))),
    queryFn: ({ pageParam }) => fetchMessages(toValue(status), pageParam),
    initialPageParam: 1,
    getNextPageParam: nextPage,
    staleTime: 15_000,
    refetchInterval: 120_000,
    refetchIntervalInBackground: false,
    placeholderData: (previous) => previous,
  })
}

export function useAdminMessage(id: MaybeRefOrGetter<string | null>, enabled: MaybeRefOrGetter<boolean>) {
  return useQuery({
    queryKey: computed(() => keys.adminMessage(toValue(id) ?? '')),
    queryFn: () => fetchMessage(toValue(id) ?? ''),
    enabled: computed(() => !!toValue(id) && toValue(enabled)),
    staleTime: 15_000,
    retry: false,
  })
}

function useMessageUpdate() {
  const queryClient = useQueryClient()
  const invalidateCounts = useCountsInvalidation()

  return (message: ContactMessage) => {
    for (const [key, data] of queryClient.getQueriesData<InfiniteData<MessagesPage>>({
      queryKey: keys.adminMessages(),
    })) {
      if (data && 'pages' in data) {
        queryClient.setQueryData<InfiniteData<MessagesPage>>(key, {
          ...data,
          pages: data.pages.map((page) => ({
            ...page,
            data: page.data.map((item) => (item.id === message.id ? message : item)),
          })),
        })
      }
    }
    queryClient.setQueryData(keys.adminMessage(message.id), message)
    return Promise.all([
      queryClient.invalidateQueries({ queryKey: keys.adminMessages(), refetchType: 'none' }),
      invalidateCounts(),
    ])
  }
}

export function useReplyToMessage() {
  const update = useMessageUpdate()

  return useMutation({
    mutationFn: ({ id, message }: { id: string; message: string }) => replyToMessage(id, message),
    onSuccess: update,
  })
}

export function useResolveMessage() {
  const update = useMessageUpdate()

  return useMutation({
    mutationFn: ({ id, resolved }: { id: string; resolved: boolean }) => resolveMessage(id, resolved),
    onSuccess: update,
  })
}
