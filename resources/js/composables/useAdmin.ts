import { useMutation, useQuery, useQueryClient } from '@tanstack/vue-query'
import { computed, toValue, type MaybeRefOrGetter } from 'vue'
import {
  addStaffRoleMember,
  createStaffRole,
  deleteStaffRole,
  fetchAdminCounts,
  fetchAdminOverview,
  fetchAdminSession,
  fetchStaffRoleMembers,
  fetchStaffRoles,
  removeStaffRoleMember,
  searchAdmin,
  updateRegistrationMode,
  updateStaffRole,
} from '@/api/admin'
import { keys } from '@/api/keys'
import { useAdminRefresh } from '@/composables/useAdminRefresh'
import type {
  AdminArea,
  AdminOverview,
  AdminSession,
  RegistrationMode,
  StaffRoleInput,
  StaffRoles,
} from '@/types/admin'

export const adminSessionQuery = {
  queryKey: keys.adminSession(),
  queryFn: fetchAdminSession,
  staleTime: 60_000,
  retry: false,
}

export function useAdminSession() {
  const query = useQuery(adminSessionQuery)
  const session = computed(() => query.data.value ?? null)

  function can(area: AdminArea): boolean {
    return !!session.value?.areas.includes(area)
  }

  return { ...query, session, can }
}

export function useAdminCounts() {
  const queryClient = useQueryClient()
  const { countsInterval } = useAdminRefresh()

  return useQuery({
    queryKey: keys.adminCounts(),
    queryFn: fetchAdminCounts,
    initialData: () => queryClient.getQueryData<AdminSession>(keys.adminSession())?.counts,
    initialDataUpdatedAt: () => queryClient.getQueryState(keys.adminSession())?.dataUpdatedAt,
    staleTime: 10_000,
    refetchInterval: countsInterval,
    refetchIntervalInBackground: false,
    refetchOnWindowFocus: true,
  })
}

export function useAdminOverview() {
  const { overviewInterval } = useAdminRefresh()

  return useQuery({
    queryKey: keys.adminOverview(),
    queryFn: fetchAdminOverview,
    staleTime: 60_000,
    refetchInterval: (query) => (query.state.data?.refreshing ? 5_000 : overviewInterval.value),
    refetchIntervalInBackground: false,
  })
}

export function useRegistrationMode() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: (status: RegistrationMode) => updateRegistrationMode(status),
    onMutate: async (status) => {
      await queryClient.cancelQueries({ queryKey: keys.adminOverview() })
      const previous = queryClient.getQueryData<AdminOverview>(keys.adminOverview())
      if (previous?.server) {
        queryClient.setQueryData<AdminOverview>(keys.adminOverview(), {
          ...previous,
          server: { ...previous.server, registration: status },
        })
      }
      return { previous }
    },
    onError: (_error, _status, context) => {
      if (context?.previous) {
        queryClient.setQueryData(keys.adminOverview(), context.previous)
      }
    },
  })
}

export function useAdminSearch(term: MaybeRefOrGetter<string>) {
  const q = computed(() => toValue(term).trim())

  return useQuery({
    queryKey: computed(() => keys.adminSearch(q.value)),
    queryFn: () => searchAdmin(q.value),
    enabled: computed(() => q.value.length > 0),
    staleTime: 30_000,
    placeholderData: (previous) => previous,
  })
}

export function useStaffRoles() {
  return useQuery({
    queryKey: keys.adminRoles(),
    queryFn: fetchStaffRoles,
    staleTime: 30_000,
  })
}

export function useStaffRoleMembers(id: MaybeRefOrGetter<string | null>) {
  return useQuery({
    queryKey: computed(() => keys.adminRoleMembers(toValue(id) ?? '')),
    queryFn: () => fetchStaffRoleMembers(toValue(id) ?? ''),
    enabled: computed(() => !!toValue(id)),
    staleTime: 30_000,
  })
}

function useRolesInvalidation() {
  const queryClient = useQueryClient()

  return () =>
    Promise.all([
      queryClient.invalidateQueries({ queryKey: keys.adminRoles() }),
      queryClient.invalidateQueries({ queryKey: keys.adminSession() }),
    ])
}

export function useCreateStaffRole() {
  const queryClient = useQueryClient()
  const invalidate = useRolesInvalidation()

  return useMutation({
    mutationFn: (input: StaffRoleInput) => createStaffRole(input),
    onSuccess: (role) => {
      queryClient.setQueryData<StaffRoles>(keys.adminRoles(), (data) =>
        data ? { ...data, roles: [...data.roles, role] } : data,
      )
      return invalidate()
    },
  })
}

export function useUpdateStaffRole() {
  const queryClient = useQueryClient()
  const invalidate = useRolesInvalidation()

  return useMutation({
    mutationFn: ({ id, input }: { id: string; input: StaffRoleInput }) => updateStaffRole(id, input),
    onSuccess: (role) => {
      queryClient.setQueryData<StaffRoles>(keys.adminRoles(), (data) =>
        data ? { ...data, roles: data.roles.map((entry) => (entry.id === role.id ? role : entry)) } : data,
      )
      return invalidate()
    },
  })
}

export function useDeleteStaffRole() {
  const queryClient = useQueryClient()
  const invalidate = useRolesInvalidation()

  return useMutation({
    mutationFn: (id: string) => deleteStaffRole(id),
    onSuccess: (_result, id) => {
      queryClient.setQueryData<StaffRoles>(keys.adminRoles(), (data) =>
        data ? { ...data, roles: data.roles.filter((entry) => entry.id !== id) } : data,
      )
      return invalidate()
    },
  })
}

export function useAddStaffRoleMember() {
  const queryClient = useQueryClient()
  const invalidate = useRolesInvalidation()

  return useMutation({
    mutationFn: ({ id, username }: { id: string; username: string }) => addStaffRoleMember(id, username),
    onSuccess: (_member, { id }) =>
      Promise.all([invalidate(), queryClient.invalidateQueries({ queryKey: keys.adminRoleMembers(id) })]),
  })
}

export function useRemoveStaffRoleMember() {
  const queryClient = useQueryClient()
  const invalidate = useRolesInvalidation()

  return useMutation({
    mutationFn: ({ id, userId }: { id: string; userId: string }) => removeStaffRoleMember(id, userId),
    onSuccess: (_result, { id }) =>
      Promise.all([invalidate(), queryClient.invalidateQueries({ queryKey: keys.adminRoleMembers(id) })]),
  })
}
