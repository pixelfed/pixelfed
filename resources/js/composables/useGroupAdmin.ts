import {
  useInfiniteQuery,
  useMutation,
  useQuery,
  useQueryClient,
  type InfiniteData,
  type QueryClient,
} from '@tanstack/vue-query'
import { computed, toValue, type MaybeRefOrGetter } from 'vue'
import {
  acceptGroupInvite,
  actOnGroupReport,
  blockGroupAccount,
  createGroupReport,
  declineGroupInvite,
  deleteGroup,
  fetchGroupActivity,
  fetchGroupAdminSummary,
  fetchGroupBlocks,
  fetchGroupInvites,
  fetchGroupLimits,
  fetchGroupMembers,
  fetchGroupNotifications,
  fetchGroupReports,
  fetchInviteCandidates,
  markGroupNotificationsRead,
  removeGroupMember,
  sendGroupInvites,
  unblockGroupAccount,
  updateGroupLimits,
  updateGroupSettings,
  updateMemberRole,
  type MemberFilter,
} from '@/api/groups'
import { keys } from '@/api/keys'
import { patchCounts, useUnreadCounts } from '@/composables/useUnreadCounts'
import type {
  Group,
  GroupBlock,
  GroupInvite,
  GroupLimitEntry,
  GroupLimits,
  GroupMember,
  GroupReport,
  GroupReportReason,
  GroupRole,
  GroupSettingsInput,
} from '@/types/groups'
import type { CursorPage } from '@/types/pixelfed'

type Pages<T> = InfiniteData<CursorPage<T>, string | null>

function nextCursor<T>(page: CursorPage<T>): string | null {
  return page.meta.next_cursor
}

function filterPages<T>(data: Pages<T> | undefined, keep: (item: T) => boolean): Pages<T> | undefined {
  if (!data) {
    return data
  }
  return { ...data, pages: data.pages.map((page) => ({ ...page, data: page.data.filter(keep) })) }
}

function mapPages<T>(data: Pages<T> | undefined, update: (item: T) => T): Pages<T> | undefined {
  if (!data) {
    return data
  }
  return { ...data, pages: data.pages.map((page) => ({ ...page, data: page.data.map(update) })) }
}

function refreshGroup(queryClient: QueryClient, id: string) {
  queryClient.invalidateQueries({ queryKey: keys.group(id), exact: true })
  queryClient.invalidateQueries({ queryKey: keys.groupAdmin(id) })
}

export function useGroupCounts(enabled: MaybeRefOrGetter<boolean> = true) {
  const counts = useUnreadCounts(enabled)
  return { data: computed(() => counts.data.value?.groups) }
}

export function useGroupNotifications(enabled: MaybeRefOrGetter<boolean> = true) {
  return useInfiniteQuery({
    queryKey: keys.groupNotifications(),
    queryFn: ({ pageParam }) => fetchGroupNotifications(pageParam),
    initialPageParam: null as string | null,
    getNextPageParam: nextCursor,
    enabled: computed(() => toValue(enabled)),
    retry: false,
  })
}

export function useMarkGroupNotificationsRead() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: markGroupNotificationsRead,
    onSuccess: () => {
      patchCounts(queryClient, (counts) => ({ ...counts, groups: { ...counts.groups, notifications: 0 } }))
    },
  })
}

export function useGroupInvites(enabled: MaybeRefOrGetter<boolean> = true) {
  return useInfiniteQuery({
    queryKey: keys.groupInvites(),
    queryFn: ({ pageParam }) => fetchGroupInvites(pageParam),
    initialPageParam: null as string | null,
    getNextPageParam: nextCursor,
    enabled: computed(() => toValue(enabled)),
    retry: false,
  })
}

export function useGroupInviteAction() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: async ({ invite, accept }: { invite: GroupInvite; accept: boolean }): Promise<Group | null> => {
      if (accept) {
        return acceptGroupInvite(invite.id)
      }
      await declineGroupInvite(invite.id)
      return null
    },
    onSuccess: (result, { invite }) => {
      queryClient.setQueryData<Pages<GroupInvite>>(keys.groupInvites(), (data) =>
        filterPages(data, (item) => item.id !== invite.id),
      )
      patchCounts(queryClient, (counts) => ({
        ...counts,
        groups: { ...counts.groups, invites: Math.max(0, counts.groups.invites - 1) },
      }))
      if (result) {
        queryClient.setQueryData<Group>(keys.group(result.id), result)
        queryClient.invalidateQueries({ queryKey: keys.myGroups() })
        queryClient.invalidateQueries({ queryKey: keys.groupsFeed() })
      }
    },
  })
}

export function useInviteCandidates(id: MaybeRefOrGetter<string>, q: MaybeRefOrGetter<string>) {
  return useQuery({
    queryKey: computed(() => keys.groupInviteCandidates(toValue(id), toValue(q))),
    queryFn: () => fetchInviteCandidates(toValue(id), toValue(q)),
    staleTime: 30_000,
    retry: false,
  })
}

export function useSendGroupInvites(id: MaybeRefOrGetter<string>) {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: (profileIds: string[]) => sendGroupInvites(toValue(id), profileIds),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: [...keys.group(toValue(id)), 'invite-candidates'] })
    },
  })
}

export function useGroupAdminSummary(id: MaybeRefOrGetter<string>, enabled: MaybeRefOrGetter<boolean> = true) {
  return useQuery({
    queryKey: computed(() => keys.groupAdmin(toValue(id))),
    queryFn: () => fetchGroupAdminSummary(toValue(id)),
    enabled: computed(() => toValue(enabled)),
    staleTime: 30_000,
    retry: false,
  })
}

export function useUpdateGroupSettings(id: MaybeRefOrGetter<string>) {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: (input: GroupSettingsInput) => updateGroupSettings(toValue(id), input),
    onSuccess: (group) => {
      queryClient.setQueryData<Group>(keys.group(group.id), (old) => ({
        ...group,
        members_preview: old?.members_preview,
      }))
      queryClient.invalidateQueries({ queryKey: keys.groupAdmin(group.id) })
      queryClient.invalidateQueries({ queryKey: keys.groupRequests(group.id) })
      queryClient.invalidateQueries({ queryKey: keys.myGroups() })
      queryClient.invalidateQueries({ queryKey: [...keys.groups(), 'discover'] })
    },
  })
}

export function useDeleteGroup() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: ({ id, name }: { id: string; name: string }) => deleteGroup(id, name),
    onSuccess: (_result, { id }) => {
      queryClient.removeQueries({ queryKey: keys.group(id) })
      queryClient.invalidateQueries({ queryKey: keys.myGroups() })
      queryClient.invalidateQueries({ queryKey: keys.groupsFeed() })
      queryClient.invalidateQueries({ queryKey: keys.groupsConfig() })
      queryClient.invalidateQueries({ queryKey: [...keys.groups(), 'discover'] })
    },
  })
}

export function useMemberSearch(
  id: MaybeRefOrGetter<string>,
  role: MaybeRefOrGetter<MemberFilter>,
  q: MaybeRefOrGetter<string>,
) {
  return useInfiniteQuery({
    queryKey: computed(() => keys.groupMemberSearch(toValue(id), toValue(role), toValue(q))),
    queryFn: ({ pageParam }) => fetchGroupMembers(toValue(id), toValue(role), pageParam, toValue(q) || null),
    initialPageParam: null as string | null,
    getNextPageParam: nextCursor,
    retry: false,
  })
}

export function useMemberRole(id: MaybeRefOrGetter<string>) {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: ({ member, role }: { member: GroupMember; role: Exclude<GroupRole, 'founder'> }) =>
      updateMemberRole(toValue(id), member.account.id, role),
    onSuccess: (updated) => {
      const gid = toValue(id)
      queryClient.setQueriesData<Pages<GroupMember>>({ queryKey: [...keys.group(gid), 'members'] }, (data) =>
        mapPages(data, (item) => (item.account.id === updated.account.id ? { ...item, role: updated.role } : item)),
      )
      queryClient.invalidateQueries({ queryKey: keys.groupMembers(gid, 'staff') })
      queryClient.invalidateQueries({ queryKey: keys.groupStaff(gid) })
    },
  })
}

export function useRemoveMember(id: MaybeRefOrGetter<string>) {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: (member: GroupMember) => removeGroupMember(toValue(id), member.account.id),
    onSuccess: (result) => {
      const gid = toValue(id)
      queryClient.setQueriesData<Pages<GroupMember>>({ queryKey: [...keys.group(gid), 'members'] }, (data) =>
        filterPages(data, (item) => item.account.id !== result.profile_id),
      )
      queryClient.invalidateQueries({ queryKey: keys.groupLimits(gid) })
      queryClient.invalidateQueries({ queryKey: keys.groupStaff(gid) })
      refreshGroup(queryClient, gid)
    },
  })
}

export function useGroupBlocks(id: MaybeRefOrGetter<string>) {
  return useInfiniteQuery({
    queryKey: computed(() => keys.groupBlocks(toValue(id))),
    queryFn: ({ pageParam }) => fetchGroupBlocks(toValue(id), pageParam),
    initialPageParam: null as string | null,
    getNextPageParam: nextCursor,
    retry: false,
  })
}

export function useBlockAccount(id: MaybeRefOrGetter<string>) {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: (target: { profile_id?: string; username?: string; remove_content?: boolean }) =>
      blockGroupAccount(toValue(id), target),
    onSuccess: (block, target) => {
      const gid = toValue(id)
      if (target.remove_content) {
        queryClient.invalidateQueries({ queryKey: keys.groupPosts(gid) })
        queryClient.invalidateQueries({ queryKey: keys.groupPinned(gid) })
        queryClient.invalidateQueries({ queryKey: keys.groupMedia(gid) })
      }
      queryClient.setQueryData<Pages<GroupBlock>>(keys.groupBlocks(gid), (data) => {
        if (!data || data.pages.length === 0) {
          return data
        }
        const [first, ...rest] = data.pages
        const exists = data.pages.some((page) => page.data.some((item) => item.id === block.id))
        return exists ? data : { ...data, pages: [{ ...first, data: [block, ...first.data] }, ...rest] }
      })
      queryClient.setQueriesData<Pages<GroupMember>>({ queryKey: [...keys.group(gid), 'members'] }, (data) =>
        filterPages(data, (item) => item.account.id !== block.account.id),
      )
      queryClient.setQueryData<Pages<GroupMember>>(keys.groupRequests(gid), (data) =>
        filterPages(data, (item) => item.account.id !== block.account.id),
      )
      refreshGroup(queryClient, gid)
    },
  })
}

export function useUnblockAccount(id: MaybeRefOrGetter<string>) {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: (block: GroupBlock) => unblockGroupAccount(toValue(id), block.id),
    onSuccess: (_result, block) => {
      queryClient.setQueryData<Pages<GroupBlock>>(keys.groupBlocks(toValue(id)), (data) =>
        filterPages(data, (item) => item.id !== block.id),
      )
    },
  })
}

export function useGroupLimits(id: MaybeRefOrGetter<string>) {
  return useQuery({
    queryKey: computed(() => keys.groupLimits(toValue(id))),
    queryFn: () => fetchGroupLimits(toValue(id)),
    retry: false,
  })
}

export function useUpdateLimits(id: MaybeRefOrGetter<string>) {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: ({ profileId, limits }: { profileId: string; limits: GroupLimits }) =>
      updateGroupLimits(toValue(id), profileId, limits),
    onSuccess: (entry) => {
      const restricted = !entry.limits.can_post || !entry.limits.can_comment || !entry.limits.can_like
      queryClient.setQueryData<GroupLimitEntry[]>(keys.groupLimits(toValue(id)), (data) => {
        const rest = (data ?? []).filter((item) => item.account.id !== entry.account.id)
        return restricted ? [entry, ...rest] : rest
      })
    },
  })
}

export function useGroupActivity(id: MaybeRefOrGetter<string>) {
  return useInfiniteQuery({
    queryKey: computed(() => keys.groupActivity(toValue(id))),
    queryFn: ({ pageParam }) => fetchGroupActivity(toValue(id), pageParam),
    initialPageParam: null as string | null,
    getNextPageParam: nextCursor,
    retry: false,
  })
}

export function useGroupReports(id: MaybeRefOrGetter<string>, scope: MaybeRefOrGetter<'open' | 'closed'>) {
  return useInfiniteQuery({
    queryKey: computed(() => keys.groupReports(toValue(id), toValue(scope))),
    queryFn: ({ pageParam }) => fetchGroupReports(toValue(id), toValue(scope), pageParam),
    initialPageParam: null as string | null,
    getNextPageParam: nextCursor,
    retry: false,
  })
}

export function useReportAction(id: MaybeRefOrGetter<string>) {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: ({ report, action }: { report: GroupReport; action: 'dismiss' | 'delete' | 'sensitive' }) =>
      actOnGroupReport(toValue(id), report.id, action),
    onSuccess: (_result, { report, action }) => {
      const gid = toValue(id)
      queryClient.setQueryData<Pages<GroupReport>>(keys.groupReports(gid, 'open'), (data) =>
        filterPages(data, (item) => item.id !== report.id),
      )
      queryClient.invalidateQueries({ queryKey: keys.groupReports(gid, 'closed') })
      queryClient.invalidateQueries({ queryKey: keys.groupAdmin(gid) })
      if (action !== 'dismiss') {
        queryClient.invalidateQueries({ queryKey: keys.groupPosts(gid) })
        queryClient.invalidateQueries({ queryKey: keys.groupMedia(gid) })
      }
    },
  })
}

export function useCreateGroupReport(id: MaybeRefOrGetter<string>) {
  return useMutation({
    mutationFn: ({
      itemType,
      itemId,
      reason,
    }: {
      itemType: 'post' | 'comment'
      itemId: string
      reason: GroupReportReason
    }) => createGroupReport(toValue(id), itemType, itemId, reason),
  })
}
