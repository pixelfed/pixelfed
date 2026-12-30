import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/vue-query'
import { computed, toValue, type MaybeRefOrGetter } from 'vue'
import {
  actOnRemoteAccount,
  blockMediaHash,
  blockPostMedia,
  cancelIpImport,
  clearRemoteSensitiveProfile,
  createAutospamWord,
  createDiscoverCategory,
  createFeedFilter,
  createInvite,
  createOnboardingTemplate,
  deleteAutospamWord,
  deleteDiscoverCategory,
  deleteFeedFilter,
  deleteOnboardingTemplate,
  expireInvite,
  fetchAllOnboardingTemplates,
  fetchAutospamWords,
  fetchBlockedMedia,
  fetchDiscoverCategories,
  fetchEmailChecks,
  fetchFeedFilters,
  fetchInvites,
  fetchIpData,
  fetchRemoteAccount,
  fetchRemoteAccounts,
  ignoreEmailCheck,
  orderDiscoverCategories,
  orderOnboardingTemplates,
  restoreIgnoredEmailChecks,
  setRemoteSensitiveProfile,
  unblockMedia,
  updateAutospamWord,
  updateDiscoverCategory,
  updateOnboardingTemplate,
  updateUserDetails,
  verifyEmailCheck,
} from '@/api/admin'
import { keys } from '@/api/keys'
import type {
  AdminPostDetail,
  AdminUserDetail,
  AutospamWordInput,
  BlockedMediaInput,
  DiscoverCategoryInput,
  InviteInput,
  OnboardingTemplateInput,
  RemoteAccountAction,
  RemoteAccountDetail,
  RemoteAccountFilter,
  UserDetailsInput,
  UserSort,
} from '@/types/admin'
import type { SensitiveLabel } from '@/types/pixelfed'

function useInvalidate(...roots: (readonly unknown[])[]) {
  const queryClient = useQueryClient()
  return () => Promise.all(roots.map((queryKey) => queryClient.invalidateQueries({ queryKey: [...queryKey] })))
}

export function useUpdateUserDetails() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: ({ id, input }: { id: string; input: UserDetailsInput }) => updateUserDetails(id, input),
    onSuccess: (user: AdminUserDetail) => {
      queryClient.setQueryData(keys.adminUser(user.id), user)
      void queryClient.invalidateQueries({ queryKey: keys.adminUsers() })
    },
  })
}

export function useEmailChecks(enabled: MaybeRefOrGetter<boolean>) {
  return useQuery({
    queryKey: keys.adminEmailChecks(),
    queryFn: fetchEmailChecks,
    enabled: computed(() => toValue(enabled)),
    staleTime: 15_000,
  })
}

function useEmailCheckMutation<TVars>(fn: (vars: TVars) => Promise<unknown>) {
  const invalidate = useInvalidate(keys.adminEmailChecks(), keys.adminCounts(), keys.adminUsers())
  return useMutation({ mutationFn: fn, onSuccess: () => void invalidate() })
}

export function useVerifyEmailCheck() {
  return useEmailCheckMutation((profileId: string) => verifyEmailCheck(profileId))
}

export function useIgnoreEmailCheck() {
  return useEmailCheckMutation((profileId: string) => ignoreEmailCheck(profileId))
}

export function useRestoreIgnoredEmailChecks() {
  return useEmailCheckMutation(() => restoreIgnoredEmailChecks())
}

export function useFeedFilters(enabled: MaybeRefOrGetter<boolean>) {
  return useQuery({
    queryKey: keys.adminFeedFilters(),
    queryFn: fetchFeedFilters,
    enabled: computed(() => toValue(enabled)),
    staleTime: 15_000,
  })
}

export function useCreateFeedFilter() {
  const invalidate = useInvalidate(keys.adminFeedFilters(), keys.adminUsers())
  return useMutation({
    mutationFn: ({ account, note }: { account: string; note: string | null }) => createFeedFilter(account, note),
    onSuccess: () => void invalidate(),
  })
}

export function useDeleteFeedFilter() {
  const invalidate = useInvalidate(keys.adminFeedFilters(), keys.adminUsers())
  return useMutation({ mutationFn: (id: string) => deleteFeedFilter(id), onSuccess: () => void invalidate() })
}

export function useInvites(page: MaybeRefOrGetter<number>, show: MaybeRefOrGetter<'active' | 'all'>) {
  return useQuery({
    queryKey: computed(() => keys.adminInvitesPage(toValue(page), toValue(show))),
    queryFn: () => fetchInvites(toValue(page), toValue(show)),
    staleTime: 15_000,
    placeholderData: keepPreviousData,
  })
}

export function useCreateInvite() {
  const invalidate = useInvalidate(keys.adminInvites())
  return useMutation({ mutationFn: (input: InviteInput) => createInvite(input), onSuccess: () => void invalidate() })
}

export function useExpireInvite() {
  const invalidate = useInvalidate(keys.adminInvites())
  return useMutation({ mutationFn: (id: string) => expireInvite(id), onSuccess: () => void invalidate() })
}

export function useIpData(poll: MaybeRefOrGetter<boolean>) {
  return useQuery({
    queryKey: keys.adminIpData(),
    queryFn: fetchIpData,
    staleTime: 5_000,
    refetchInterval: computed(() => (toValue(poll) ? 3_000 : false)),
  })
}

export function useCancelIpImport() {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: (id: string) => cancelIpImport(id),
    onSuccess: (data) => queryClient.setQueryData(keys.adminIpData(), data),
  })
}

export function useAllOnboardingTemplates(enabled: MaybeRefOrGetter<boolean>) {
  return useQuery({
    queryKey: keys.adminOnboardingTemplatesAll(),
    queryFn: fetchAllOnboardingTemplates,
    enabled: computed(() => toValue(enabled)),
    staleTime: 30_000,
  })
}

function useTemplateMutation<TVars, TResult>(fn: (vars: TVars) => Promise<TResult>) {
  const invalidate = useInvalidate(keys.adminOnboardingTemplatesAll(), keys.adminOnboardingTemplates())
  return useMutation({ mutationFn: fn, onSuccess: () => void invalidate() })
}

export function useSaveOnboardingTemplate() {
  return useTemplateMutation(({ id, input }: { id: string | null; input: OnboardingTemplateInput }) =>
    id ? updateOnboardingTemplate(id, input) : createOnboardingTemplate(input),
  )
}

export function useDeleteOnboardingTemplate() {
  return useTemplateMutation((id: string) => deleteOnboardingTemplate(id))
}

export function useOrderOnboardingTemplates() {
  return useTemplateMutation((ids: string[]) => orderOnboardingTemplates(ids))
}

export function useAutospamWords() {
  return useQuery({
    queryKey: keys.adminAutospamWords(),
    queryFn: fetchAutospamWords,
    staleTime: 30_000,
  })
}

function useWordMutation<TVars, TResult>(fn: (vars: TVars) => Promise<TResult>) {
  const invalidate = useInvalidate(keys.adminAutospamWords())
  return useMutation({ mutationFn: fn, onSuccess: () => void invalidate() })
}

export function useSaveAutospamWord() {
  return useWordMutation(({ id, input }: { id: string | null; input: AutospamWordInput }) =>
    id ? updateAutospamWord(id, input) : createAutospamWord(input),
  )
}

export function useDeleteAutospamWord() {
  return useWordMutation((id: string) => deleteAutospamWord(id))
}

export function useDiscoverCategories() {
  return useQuery({
    queryKey: keys.adminDiscoverCategories(),
    queryFn: fetchDiscoverCategories,
    staleTime: 30_000,
  })
}

function useCategoryMutation<TVars, TResult>(fn: (vars: TVars) => Promise<TResult>) {
  const invalidate = useInvalidate(keys.adminDiscoverCategories())
  return useMutation({ mutationFn: fn, onSuccess: () => void invalidate() })
}

export function useSaveDiscoverCategory() {
  return useCategoryMutation(({ id, input }: { id: string | null; input: DiscoverCategoryInput }) =>
    id ? updateDiscoverCategory(id, input) : createDiscoverCategory(input),
  )
}

export function useDeleteDiscoverCategory() {
  return useCategoryMutation((id: string) => deleteDiscoverCategory(id))
}

export function useOrderDiscoverCategories() {
  return useCategoryMutation((ids: string[]) => orderDiscoverCategories(ids))
}

export function useBlockedMedia(page: MaybeRefOrGetter<number>) {
  return useQuery({
    queryKey: computed(() => keys.adminBlockedMediaPage(toValue(page))),
    queryFn: () => fetchBlockedMedia(toValue(page)),
    staleTime: 15_000,
    placeholderData: keepPreviousData,
  })
}

export function useBlockMediaHash() {
  const invalidate = useInvalidate(keys.adminBlockedMedia())
  return useMutation({
    mutationFn: (input: BlockedMediaInput) => blockMediaHash(input),
    onSuccess: () => void invalidate(),
  })
}

export function useUnblockMedia() {
  const invalidate = useInvalidate(keys.adminBlockedMedia(), [...keys.adminPosts(), 'detail'])
  return useMutation({ mutationFn: (id: string) => unblockMedia(id), onSuccess: () => void invalidate() })
}

export function useBlockPostMedia() {
  const queryClient = useQueryClient()
  const invalidate = useInvalidate(keys.adminBlockedMedia())

  return useMutation({
    mutationFn: ({ id, note }: { id: string; note: string | null }) => blockPostMedia(id, note),
    onSuccess: (result, { id }) => {
      queryClient.setQueryData<AdminPostDetail>(keys.adminPost(id), (post) =>
        post ? { ...post, media_hashes: result.media_hashes } : post,
      )
      void invalidate()
    },
  })
}

export function useRemoteAccounts(
  filter: MaybeRefOrGetter<RemoteAccountFilter>,
  q: MaybeRefOrGetter<string>,
  page: MaybeRefOrGetter<number>,
  sort: MaybeRefOrGetter<UserSort> = 'newest',
) {
  return useQuery({
    queryKey: computed(() => keys.adminRemoteAccountList(toValue(filter), toValue(q), toValue(page), toValue(sort))),
    queryFn: () => fetchRemoteAccounts(toValue(filter), toValue(q), toValue(page), toValue(sort)),
    staleTime: 15_000,
    placeholderData: keepPreviousData,
  })
}

export function useRemoteAccount(id: MaybeRefOrGetter<string>) {
  return useQuery({
    queryKey: computed(() => keys.adminRemoteAccount(toValue(id))),
    queryFn: () => fetchRemoteAccount(toValue(id)),
    staleTime: 15_000,
    retry: false,
  })
}

export function useRemoteSensitiveProfile() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: ({ id, input }: { id: string; input: { labels: SensitiveLabel[]; note: string | null } | null }) =>
      input ? setRemoteSensitiveProfile(id, input) : clearRemoteSensitiveProfile(id),
    onSuccess: (result, { id }) => {
      queryClient.setQueryData<RemoteAccountDetail>(keys.adminRemoteAccount(id), result)
      void queryClient.invalidateQueries({ queryKey: [...keys.adminRemoteAccounts(), 'list'] })
      void queryClient.invalidateQueries({ queryKey: keys.adminModerated() })
    },
  })
}

export function useRemoteAccountAction() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: ({ id, action, reason }: { id: string; action: RemoteAccountAction; reason?: string | null }) =>
      actOnRemoteAccount(id, action, reason ?? null),
    onSuccess: (result, { id }) => {
      if (!('removed' in result)) {
        queryClient.setQueryData<RemoteAccountDetail>(keys.adminRemoteAccount(id), result)
      }
      void queryClient.invalidateQueries({ queryKey: [...keys.adminRemoteAccounts(), 'list'] })
      void queryClient.invalidateQueries({ queryKey: keys.adminFeedFilters() })
    },
  })
}
