import { useInfiniteQuery, useMutation, useQuery, useQueryClient, type QueryClient } from '@tanstack/vue-query'
import { computed, toValue, type MaybeRefOrGetter } from 'vue'
import {
  fetchGroupNotificationMutes,
  fetchGroupNotifications,
  fetchGroupNotificationSettings,
  fetchGroupNotificationSummary,
  fetchGroupNotify,
  muteGroupPost,
  updateGroupNotificationSettings,
  updateGroupNotify,
} from '@/api/groups'
import { keys } from '@/api/keys'
import type {
  Group,
  GroupNotificationKind,
  GroupNotificationSettings,
  GroupNotificationSettingsInput,
  GroupNotificationSummary,
  GroupNotifyGroupType,
  GroupNotifyLevel,
  GroupNotifyState,
} from '@/types/groups'
import type { CursorPage } from '@/types/pixelfed'

function nextCursor<T>(page: CursorPage<T>): string | null {
  return page.meta?.next_cursor ?? null
}

export function useGroupNotificationList(
  kind: MaybeRefOrGetter<GroupNotificationKind | null>,
  group: MaybeRefOrGetter<string | null>,
  enabled: MaybeRefOrGetter<boolean> = true,
) {
  return useInfiniteQuery({
    queryKey: computed(() => keys.groupNotificationList(toValue(kind), toValue(group))),
    queryFn: ({ pageParam }) => fetchGroupNotifications(pageParam, { kind: toValue(kind), group: toValue(group) }),
    initialPageParam: null as string | null,
    getNextPageParam: nextCursor,
    enabled: computed(() => toValue(enabled)),
    retry: false,
  })
}

export function useGroupNotificationSummary(enabled: MaybeRefOrGetter<boolean> = true) {
  return useQuery({
    queryKey: keys.groupNotificationSummary(),
    queryFn: fetchGroupNotificationSummary,
    enabled: computed(() => toValue(enabled)),
    staleTime: 30_000,
    retry: false,
  })
}

export function useGroupNotificationSettings(enabled: MaybeRefOrGetter<boolean> = true) {
  return useQuery({
    queryKey: keys.groupNotificationSettings(),
    queryFn: fetchGroupNotificationSettings,
    enabled: computed(() => toValue(enabled)),
    retry: false,
  })
}

export function useUpdateGroupNotificationSettings() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: (input: GroupNotificationSettingsInput) => updateGroupNotificationSettings(input),
    onMutate: (input) => {
      const previous = queryClient.getQueryData<GroupNotificationSettings>(keys.groupNotificationSettings())
      if (previous) {
        queryClient.setQueryData<GroupNotificationSettings>(keys.groupNotificationSettings(), {
          ...previous,
          types: { ...previous.types, ...input.types },
          like_mode: input.like_mode ?? previous.like_mode,
        })
      }
      return { previous }
    },
    onError: (_error, _input, context) => {
      if (context?.previous) {
        queryClient.setQueryData(keys.groupNotificationSettings(), context.previous)
      }
    },
    onSuccess: (settings) => {
      queryClient.setQueryData(keys.groupNotificationSettings(), settings)
    },
  })
}

export function useGroupNotify(id: MaybeRefOrGetter<string>, enabled: MaybeRefOrGetter<boolean> = true) {
  return useQuery({
    queryKey: computed(() => keys.groupNotify(toValue(id))),
    queryFn: () => fetchGroupNotify(toValue(id)),
    enabled: computed(() => toValue(enabled)),
    retry: false,
  })
}

function storeLevel(queryClient: QueryClient, id: string, level: GroupNotifyLevel) {
  queryClient.setQueryData<Group>(keys.group(id), (old) =>
    old?.self ? { ...old, self: { ...old.self, notify_level: level } } : old,
  )
  queryClient.setQueryData<GroupNotificationSummary>(keys.groupNotificationSummary(), (old) =>
    old ? { ...old, groups: old.groups.map((item) => (item.group.id === id ? { ...item, level } : item)) } : old,
  )
}

export function useUpdateGroupNotify() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: (input: {
      id: string
      level: GroupNotifyLevel
      types?: Partial<Record<GroupNotifyGroupType, boolean>>
    }) => updateGroupNotify(input.id, input.level, input.types),
    onMutate: (input) => {
      const previous = queryClient.getQueryData<Group>(keys.group(input.id))?.self?.notify_level ?? null
      storeLevel(queryClient, input.id, input.level)
      return { previous }
    },
    onError: (_error, input, context) => {
      if (context?.previous) {
        storeLevel(queryClient, input.id, context.previous)
      }
    },
    onSuccess: (state: GroupNotifyState, input) => {
      queryClient.setQueryData(keys.groupNotify(input.id), state)
      storeLevel(queryClient, input.id, state.level)
      queryClient.invalidateQueries({ queryKey: keys.groupNotificationSettings() })
    },
  })
}

export function useMuteGroupPost() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: (input: { id: string; postId: string; muted: boolean }) =>
      muteGroupPost(input.id, input.postId, input.muted),
    onSuccess: (_result, input) => {
      queryClient.invalidateQueries({ queryKey: keys.groupNotify(input.id) })
      queryClient.invalidateQueries({ queryKey: keys.groupNotificationSettings() })
      queryClient.invalidateQueries({ queryKey: keys.groupNotificationMutes() })
    },
  })
}

export function useGroupNotificationMutes(enabled: MaybeRefOrGetter<boolean> = true) {
  return useInfiniteQuery({
    queryKey: keys.groupNotificationMutes(),
    queryFn: ({ pageParam }) => fetchGroupNotificationMutes(pageParam),
    initialPageParam: null as string | null,
    getNextPageParam: nextCursor,
    enabled: computed(() => toValue(enabled)),
    retry: false,
  })
}
