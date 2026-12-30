import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/vue-query'
import { computed, toValue, type MaybeRefOrGetter } from 'vue'
import {
  allowServers,
  createModeratedProfile,
  createTestimonial,
  deleteTestimonial,
  fetchDelivery,
  fetchDirectory,
  fetchDirectoryPosts,
  removeFromDirectory,
  retryAllDelivery,
  retryDelivery,
  submitDirectory,
  updateDeliverySettings,
  updateDirectory,
  updateTestimonial,
  deleteModeratedProfile,
  fetchModeratedProfiles,
  fetchIsland,
  fetchServer,
  fetchServers,
  importBlocklist,
  previewBlocklist,
  refreshServer,
  restrictServer,
  retryPausedServers,
  retryServer,
  setIsland,
  updateModeratedProfile,
  updateServer,
} from '@/api/admin'
import { keys } from '@/api/keys'
import type {
  AdminServer,
  DeliveryPage,
  DirectoryPage,
  ModeratedFilter,
  ModeratedProfile,
  ModeratedProfileRules,
  ServerDetail,
  ServerFilter,
  ServersPage,
  ServerUpdate,
} from '@/types/admin'

export function useServers(
  filter: MaybeRefOrGetter<ServerFilter>,
  q: MaybeRefOrGetter<string>,
  page: MaybeRefOrGetter<number>,
) {
  return useQuery({
    queryKey: computed(() => keys.adminServerList(toValue(filter), toValue(q), toValue(page))),
    queryFn: () => fetchServers(toValue(filter), toValue(q), toValue(page)),
    staleTime: 30_000,
    placeholderData: keepPreviousData,
  })
}

export function useServer(domain: MaybeRefOrGetter<string>) {
  return useQuery({
    queryKey: computed(() => keys.adminServer(toValue(domain))),
    queryFn: () => fetchServer(toValue(domain)),
    enabled: computed(() => toValue(domain) !== ''),
    staleTime: 15_000,
    retry: (count, error) => {
      const status = (error as { response?: { status?: number } })?.response?.status
      return status !== 404 && count < 2
    },
  })
}

function patchServer(server: ServerDetail, queryClient: ReturnType<typeof useQueryClient>) {
  queryClient.setQueryData(keys.adminServer(server.domain), server)
  queryClient.setQueriesData<ServersPage>({ queryKey: [...keys.adminServers(), 'list'] }, (data) =>
    data
      ? {
          ...data,
          data: data.data.map((item: AdminServer) =>
            item.id === server.id
              ? {
                  ...item,
                  blocked: server.blocked,
                  unlisted: server.unlisted,
                  sensitive: server.sensitive,
                  allowed: server.allowed,
                  allow_subdomains: server.allow_subdomains,
                  state: server.state,
                  delivery: server.delivery,
                }
              : item,
          ),
        }
      : data,
  )
  void queryClient.invalidateQueries({ queryKey: [...keys.adminServers(), 'list'], refetchType: 'none' })
}

export function useUpdateServer() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: ({ domain, input }: { domain: string; input: ServerUpdate }) => updateServer(domain, input),
    onSuccess: (server) => {
      patchServer(server, queryClient)
      void queryClient.invalidateQueries({ queryKey: keys.suggestions() })
    },
  })
}

export function useRestrictServer() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: restrictServer,
    onSuccess: (server) => {
      queryClient.setQueryData(keys.adminServer(server.domain), server)
      void queryClient.invalidateQueries({ queryKey: [...keys.adminServers(), 'list'] })
      void queryClient.invalidateQueries({ queryKey: keys.suggestions() })
    },
  })
}

export function useRetryServer() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: (domain: string) => retryServer(domain),
    onSuccess: (server) => patchServer(server, queryClient),
  })
}

export function useRefreshServer() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: (domain: string) => refreshServer(domain),
    onSuccess: (server) => patchServer(server, queryClient),
  })
}

export function useRetryPaused() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: retryPausedServers,
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: keys.adminServers() })
    },
  })
}

export function useIsland() {
  return useQuery({
    queryKey: keys.adminIsland(),
    queryFn: fetchIsland,
    staleTime: 30_000,
  })
}

export function useSetIsland() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: ({ enabled, seed }: { enabled: boolean; seed: boolean }) => setIsland(enabled, seed),
    onSuccess: (state) => {
      queryClient.setQueryData(keys.adminIsland(), state)
      void queryClient.invalidateQueries({ queryKey: keys.adminServers() })
      void queryClient.invalidateQueries({ queryKey: keys.suggestions() })
    },
  })
}

export function useAllowServers() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: ({ domains, subdomains }: { domains: string; subdomains: boolean }) =>
      allowServers(domains, subdomains),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: keys.adminServers() })
      void queryClient.invalidateQueries({ queryKey: keys.suggestions() })
    },
  })
}

export function useBlocklistPreview() {
  return useMutation({ mutationFn: previewBlocklist })
}

export function useBlocklistImport() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: importBlocklist,
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: keys.adminServers() })
      void queryClient.invalidateQueries({ queryKey: keys.suggestions() })
    },
  })
}

export function useModeratedProfiles(
  filter: MaybeRefOrGetter<ModeratedFilter>,
  q: MaybeRefOrGetter<string>,
  domain: MaybeRefOrGetter<string>,
  page: MaybeRefOrGetter<number>,
) {
  return useQuery({
    queryKey: computed(() => keys.adminModeratedList(toValue(filter), toValue(q), toValue(domain), toValue(page))),
    queryFn: () => fetchModeratedProfiles(toValue(filter), toValue(q), toValue(domain), toValue(page)),
    staleTime: 30_000,
    placeholderData: keepPreviousData,
  })
}

function refreshModerated(queryClient: ReturnType<typeof useQueryClient>, domain: string | null) {
  void queryClient.invalidateQueries({ queryKey: keys.adminModerated() })
  if (domain) {
    void queryClient.invalidateQueries({ queryKey: keys.adminServer(domain) })
  }
}

export function useCreateModeratedProfile() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: createModeratedProfile,
    onSuccess: (profile) => refreshModerated(queryClient, profile.domain),
  })
}

export function useUpdateModeratedProfile() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: ({ id, input }: { id: string; input: Partial<ModeratedProfileRules> }) =>
      updateModeratedProfile(id, input),
    onSuccess: (profile) => refreshModerated(queryClient, profile.domain),
  })
}

export function useDeleteModeratedProfile() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: (profile: ModeratedProfile) => deleteModeratedProfile(profile.id),
    onSuccess: (_result, profile) => refreshModerated(queryClient, profile.domain),
  })
}

export function useDelivery(page: MaybeRefOrGetter<number>) {
  return useQuery({
    queryKey: computed(() => keys.adminDeliveryPage(toValue(page))),
    queryFn: () => fetchDelivery(toValue(page)),
    staleTime: 15_000,
    refetchInterval: 60_000,
    refetchIntervalInBackground: false,
    placeholderData: keepPreviousData,
  })
}

export function useDeliverySettings() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: updateDeliverySettings,
    onSuccess: (settings) => {
      queryClient.setQueriesData<DeliveryPage>({ queryKey: keys.adminDelivery() }, (data) =>
        data ? { ...data, settings } : data,
      )
      void queryClient.invalidateQueries({ queryKey: keys.adminServers(), refetchType: 'none' })
    },
  })
}

export function useRetryDelivery() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: (domain: string) => retryDelivery(domain),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: keys.adminDelivery(), refetchType: 'none' })
      void queryClient.invalidateQueries({ queryKey: keys.adminServers(), refetchType: 'none' })
    },
  })
}

export function useRetryAllDelivery() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: retryAllDelivery,
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: keys.adminDelivery() })
      void queryClient.invalidateQueries({ queryKey: keys.adminServers(), refetchType: 'none' })
    },
  })
}

export function useDirectory() {
  return useQuery({
    queryKey: keys.adminDirectory(),
    queryFn: fetchDirectory,
    staleTime: 60_000,
  })
}

export function useDirectoryPosts(q: MaybeRefOrGetter<string>) {
  return useQuery({
    queryKey: computed(() => keys.adminDirectoryPosts(toValue(q))),
    queryFn: () => fetchDirectoryPosts(toValue(q)),
    staleTime: 60_000,
    placeholderData: keepPreviousData,
  })
}

function directoryMutation<T>(fn: (input: T) => Promise<DirectoryPage>) {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: fn,
    onSuccess: (page) => {
      queryClient.setQueryData(keys.adminDirectory(), page)
    },
  })
}

export function useSaveDirectory() {
  return directoryMutation(updateDirectory)
}

export function useCreateTestimonial() {
  return directoryMutation(createTestimonial)
}

export function useUpdateTestimonial() {
  return directoryMutation(({ profileId, body }: { profileId: string; body: string }) =>
    updateTestimonial(profileId, body),
  )
}

export function useDeleteTestimonial() {
  return directoryMutation((profileId: string) => deleteTestimonial(profileId))
}

export function useSubmitDirectory() {
  return directoryMutation((_input: void) => submitDirectory())
}

export function useRemoveFromDirectory() {
  return directoryMutation((_input: void) => removeFromDirectory())
}
