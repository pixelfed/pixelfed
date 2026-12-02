import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/vue-query'
import { computed, toValue, type MaybeRefOrGetter } from 'vue'
import {
  actOnUser,
  addUserNote,
  bulkUsers,
  fetchUser,
  fetchUsers,
  messageUser,
  removeUserNote,
  updateMemberRole,
  updateUserRoles,
} from '@/api/admin'
import { keys } from '@/api/keys'
import type {
  AdminUserDetail,
  MemberCapability,
  MemberRoleSlug,
  StaffRoles,
  UserAction,
  UserBulkAction,
  UserFilter,
} from '@/types/admin'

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

export function useAdminUsers(
  filter: MaybeRefOrGetter<UserFilter>,
  q: MaybeRefOrGetter<string>,
  page: MaybeRefOrGetter<number>,
  enabled: MaybeRefOrGetter<boolean> = true,
) {
  return useQuery({
    queryKey: computed(() => keys.adminUserList(toValue(filter), toValue(q), toValue(page))),
    queryFn: () => fetchUsers(toValue(filter), toValue(q), toValue(page)),
    enabled: computed(() => toValue(enabled)),
    staleTime: 15_000,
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
    mutationFn: ({ id, action, reason }: { id: string; action: UserAction; reason?: string }) =>
      actOnUser(id, action, reason),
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
