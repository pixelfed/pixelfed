import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/vue-query'
import { computed, toValue, type MaybeRefOrGetter } from 'vue'
import {
  actOnUser,
  addUserNote,
  bulkUsers,
  clearUserSensitiveProfile,
  fetchNetwork,
  fetchNetworkCountries,
  fetchNetworks,
  fetchUser,
  fetchUsers,
  messageUser,
  removeUserNote,
  setUserSensitiveProfile,
  updateMemberRole,
  updateUserRoles,
} from '@/api/admin'
import { keys } from '@/api/keys'
import type {
  AdminUserDetail,
  MemberCapability,
  MemberRoleSlug,
  NetworkRange,
  StaffRoles,
  SuspendInput,
  UserAction,
  UserBulkAction,
  UserListParams,
} from '@/types/admin'
import type { SensitiveLabel } from '@/types/pixelfed'

function useInvalidatePeople() {
  const queryClient = useQueryClient()

  return () =>
    Promise.all([
      queryClient.invalidateQueries({ queryKey: keys.adminUsers() }),
      queryClient.invalidateQueries({ queryKey: keys.adminCounts() }),
      queryClient.invalidateQueries({ queryKey: keys.adminOverview() }),
      queryClient.invalidateQueries({ queryKey: keys.adminRoles() }),
    ])
}

export function useAdminUsers(params: MaybeRefOrGetter<UserListParams>, enabled: MaybeRefOrGetter<boolean> = true) {
  const current = computed(() => toValue(params))

  return useQuery({
    queryKey: computed(() =>
      keys.adminUserList(
        current.value.filter,
        current.value.q,
        current.value.page,
        current.value.network ?? '',
        current.value.country ?? '',
        current.value.sort ?? 'newest',
        current.value.perPage ?? 25,
      ),
    ),
    queryFn: () => fetchUsers(current.value),
    enabled: computed(() => toValue(enabled)),
    staleTime: 15_000,
    placeholderData: keepPreviousData,
  })
}

export function useAdminNetworks(
  params: MaybeRefOrGetter<{ range: NetworkRange; q: string; page: number; limit?: number }>,
  enabled: MaybeRefOrGetter<boolean> = true,
) {
  const current = computed(() => toValue(params))

  return useQuery({
    queryKey: computed(() =>
      keys.adminNetworkList(current.value.range, current.value.q, current.value.page, current.value.limit ?? 25),
    ),
    queryFn: () => fetchNetworks(current.value),
    enabled: computed(() => toValue(enabled)),
    staleTime: 30_000,
    placeholderData: keepPreviousData,
  })
}

export function useAdminNetwork(asn: MaybeRefOrGetter<string>) {
  return useQuery({
    queryKey: computed(() => keys.adminNetwork(toValue(asn))),
    queryFn: () => fetchNetwork(toValue(asn)),
    enabled: computed(() => !!toValue(asn)),
    staleTime: 15_000,
    retry: false,
  })
}

export function useNetworkCountries(q: MaybeRefOrGetter<string>, enabled: MaybeRefOrGetter<boolean> = true) {
  return useQuery({
    queryKey: computed(() => keys.adminNetworkCountries(toValue(q))),
    queryFn: () => fetchNetworkCountries(toValue(q)),
    enabled: computed(() => toValue(enabled)),
    staleTime: 60_000,
    placeholderData: keepPreviousData,
  })
}

export function useAdminUser(id: MaybeRefOrGetter<string>) {
  return useQuery({
    queryKey: computed(() => keys.adminUser(toValue(id))),
    queryFn: () => fetchUser(toValue(id)),
    enabled: computed(() => !!toValue(id)),
    staleTime: 15_000,
    retry: false,
  })
}

function useSetUser() {
  const queryClient = useQueryClient()
  const invalidate = useInvalidatePeople()

  return (user: AdminUserDetail) => {
    queryClient.setQueryData(keys.adminUser(user.id), user)
    void invalidate()
  }
}

export function useUserAction() {
  const setUser = useSetUser()

  return useMutation({
    mutationFn: ({
      id,
      action,
      reason,
      suspend,
    }: {
      id: string
      action: UserAction
      reason?: string
      suspend?: SuspendInput
    }) => actOnUser(id, action, reason, suspend),
    onSuccess: setUser,
  })
}

export function useUserSensitiveProfile() {
  const setUser = useSetUser()

  return useMutation({
    mutationFn: ({ id, input }: { id: string; input: { labels: SensitiveLabel[]; note: string | null } | null }) =>
      input ? setUserSensitiveProfile(id, input) : clearUserSensitiveProfile(id),
    onSuccess: setUser,
  })
}

export function useBulkUsers() {
  const invalidate = useInvalidatePeople()

  return useMutation({
    mutationFn: ({ ids, action }: { ids: string[]; action: UserBulkAction }) => bulkUsers(ids, action),
    onSuccess: () => {
      void invalidate()
    },
  })
}

export function useMessageUser() {
  return useMutation({
    mutationFn: ({ id, message }: { id: string; message: string }) => messageUser(id, message),
  })
}

export function useUserNotes() {
  const queryClient = useQueryClient()

  function setNotes(id: string, notes: AdminUserDetail['notes']) {
    queryClient.setQueryData<AdminUserDetail>(keys.adminUser(id), (user) => (user ? { ...user, notes } : user))
  }

  const add = useMutation({
    mutationFn: ({ id, note }: { id: string; note: string }) => addUserNote(id, note),
    onSuccess: (notes, { id }) => setNotes(id, notes),
  })

  const remove = useMutation({
    mutationFn: ({ id, noteId }: { id: string; noteId: string }) => removeUserNote(id, noteId),
    onSuccess: (notes, { id }) => setNotes(id, notes),
  })

  return { add, remove }
}

export function useUserRoles() {
  const setUser = useSetUser()

  return useMutation({
    mutationFn: ({ id, input }: { id: string; input: { staff_roles?: string[]; is_admin?: boolean } }) =>
      updateUserRoles(id, input),
    onSuccess: setUser,
  })
}

export function useUpdateMemberRole() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: ({ slug, permissions }: { slug: MemberRoleSlug; permissions: MemberCapability[] }) =>
      updateMemberRole(slug, permissions),
    onSuccess: (role) => {
      queryClient.setQueryData<StaffRoles>(keys.adminRoles(), (data) =>
        data
          ? { ...data, member_roles: data.member_roles.map((entry) => (entry.slug === role.slug ? role : entry)) }
          : data,
      )
    },
  })
}
