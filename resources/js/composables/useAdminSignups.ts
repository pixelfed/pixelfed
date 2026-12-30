import {
  keepPreviousData,
  useInfiniteQuery,
  useMutation,
  useQuery,
  useQueryClient,
  type InfiniteData,
} from '@tanstack/vue-query'
import { computed, toValue, type MaybeRefOrGetter } from 'vue'
import {
  approveApplication,
  askApplicant,
  closeExpiredApplications,
  createSignupRules,
  deleteSignupRule,
  fetchApplication,
  fetchApplications,
  fetchOnboardingTemplates,
  fetchSignupRules,
  importSignupRules,
  rejectApplication,
  testSignup,
  updateSignupRule,
} from '@/api/admin'
import { keys } from '@/api/keys'
import type {
  AdminPageMeta,
  ApplicationDetail,
  ApplicationsPage,
  ApplicationStatus,
  SignupRule,
  SignupRuleFilters,
  SignupRulesPage,
} from '@/types/admin'
import { applicationInTab } from '@/utils/admin'

function nextPage(last: { meta: AdminPageMeta }): number | undefined {
  return last.meta.has_more ? last.meta.page + 1 : undefined
}

function useInvalidateShared() {
  const queryClient = useQueryClient()

  return () =>
    Promise.all([
      queryClient.invalidateQueries({ queryKey: keys.adminCounts() }),
      queryClient.invalidateQueries({ queryKey: keys.adminOverview() }),
      queryClient.invalidateQueries({ queryKey: keys.adminUsers() }),
    ])
}

export function useApplications(status: MaybeRefOrGetter<ApplicationStatus>) {
  return useInfiniteQuery({
    queryKey: computed(() => keys.adminApplicationList(toValue(status))),
    queryFn: ({ pageParam }) => fetchApplications(toValue(status), pageParam),
    initialPageParam: 1,
    getNextPageParam: nextPage,
    staleTime: 15_000,
    refetchInterval: 120_000,
    refetchIntervalInBackground: false,
    placeholderData: (previous) => previous,
  })
}

export function useApplication(id: MaybeRefOrGetter<string | null>) {
  return useQuery({
    queryKey: computed(() => keys.adminApplication(toValue(id) ?? '')),
    queryFn: () => fetchApplication(toValue(id) ?? ''),
    enabled: computed(() => !!toValue(id)),
    staleTime: 30_000,
    retry: false,
  })
}

export function usePrefetchApplication() {
  const queryClient = useQueryClient()

  return (id: string) =>
    queryClient.prefetchQuery({
      queryKey: keys.adminApplication(id),
      queryFn: () => fetchApplication(id),
      staleTime: 30_000,
    })
}

export function useOnboardingTemplates(enabled: MaybeRefOrGetter<boolean>) {
  return useQuery({
    queryKey: keys.adminOnboardingTemplates(),
    queryFn: fetchOnboardingTemplates,
    enabled: computed(() => toValue(enabled)),
    staleTime: 300_000,
  })
}

function useApplicationDone() {
  const queryClient = useQueryClient()
  const invalidate = useInvalidateShared()

  return (application: ApplicationDetail) => {
    queryClient.setQueryData(keys.adminApplication(application.id), application)
    for (const [key, data] of queryClient.getQueriesData<InfiniteData<ApplicationsPage>>({
      queryKey: [...keys.adminOnboarding(), 'list'],
    })) {
      if (!data) {
        continue
      }
      const keep = applicationInTab(key[key.length - 1] as ApplicationStatus, application)
      queryClient.setQueryData<InfiniteData<ApplicationsPage>>(key, {
        ...data,
        pages: data.pages.map((page) => ({
          ...page,
          data: keep
            ? page.data.map((item) => (item.id === application.id ? application : item))
            : page.data.filter((item) => item.id !== application.id),
        })),
      })
    }
    void Promise.all([
      invalidate(),
      queryClient.invalidateQueries({ queryKey: [...keys.adminOnboarding(), 'list'] }),
      queryClient.invalidateQueries({ queryKey: keys.adminSignups() }),
    ])
  }
}

export function useApproveApplication() {
  const done = useApplicationDone()

  return useMutation({
    mutationFn: (id: string) => approveApplication(id),
    onSuccess: done,
  })
}

export function useRejectApplication() {
  const done = useApplicationDone()

  return useMutation({
    mutationFn: ({ id, notify }: { id: string; notify: boolean }) => rejectApplication(id, notify),
    onSuccess: done,
  })
}

export function useCloseExpiredApplications() {
  const queryClient = useQueryClient()
  const invalidate = useInvalidateShared()

  return useMutation({
    mutationFn: closeExpiredApplications,
    onSuccess: () =>
      Promise.all([
        invalidate(),
        queryClient.invalidateQueries({ queryKey: [...keys.adminOnboarding(), 'list'] }),
        queryClient.invalidateQueries({ queryKey: [...keys.adminOnboarding(), 'detail'] }),
        queryClient.invalidateQueries({ queryKey: keys.adminSignups() }),
      ]),
  })
}

export function useAskApplicant() {
  const done = useApplicationDone()

  return useMutation({
    mutationFn: ({ id, message }: { id: string; message: string }) => askApplicant(id, message),
    onSuccess: done,
  })
}

export function useSignupRules(filters: MaybeRefOrGetter<SignupRuleFilters>) {
  const current = computed(() => toValue(filters))

  return useInfiniteQuery({
    queryKey: computed(() => keys.adminSignupList(current.value.type, current.value.status, current.value.q)),
    queryFn: ({ pageParam }) => fetchSignupRules(current.value, pageParam),
    initialPageParam: 1,
    getNextPageParam: nextPage,
    staleTime: 15_000,
    placeholderData: keepPreviousData,
  })
}

function useRulesChanged() {
  const queryClient = useQueryClient()
  const invalidate = useInvalidateShared()

  return () => Promise.all([invalidate(), queryClient.invalidateQueries({ queryKey: keys.adminSignups() })])
}

function usePatchRules() {
  const queryClient = useQueryClient()

  return (update: (rules: SignupRule[]) => SignupRule[]) =>
    queryClient.setQueriesData<InfiniteData<SignupRulesPage>>({ queryKey: keys.adminSignups() }, (data) =>
      data ? { ...data, pages: data.pages.map((page) => ({ ...page, data: update(page.data) })) } : data,
    )
}

export function useCreateSignupRules() {
  const changed = useRulesChanged()

  return useMutation({
    mutationFn: createSignupRules,
    onSuccess: () => {
      void changed()
    },
  })
}

export function useUpdateSignupRule() {
  const patch = usePatchRules()
  const changed = useRulesChanged()

  return useMutation({
    mutationFn: ({ id, input }: { id: string; input: Parameters<typeof updateSignupRule>[1] }) =>
      updateSignupRule(id, input),
    onSuccess: (rule) => {
      patch((rules) => rules.map((item) => (item.id === rule.id ? rule : item)))
      void changed()
    },
  })
}

export function useDeleteSignupRule() {
  const patch = usePatchRules()
  const changed = useRulesChanged()

  return useMutation({
    mutationFn: (id: string) => deleteSignupRule(id),
    onSuccess: (_result, id) => {
      patch((rules) => rules.filter((item) => item.id !== id))
      void changed()
    },
  })
}

export function useTestSignup() {
  return useMutation({ mutationFn: testSignup })
}

export function useImportSignupRules() {
  const changed = useRulesChanged()

  return useMutation({
    mutationFn: importSignupRules,
    onSuccess: (result) => {
      if (!result.dry_run && result.added > 0) {
        void changed()
      }
    },
  })
}
