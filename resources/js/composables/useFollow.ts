import { useMutation, useQuery, useQueryClient, type QueryClient } from '@tanstack/vue-query'
import { computed, reactive, toValue, watch, type MaybeRefOrGetter } from 'vue'
import { fetchRelationship, followAccount, unfollowAccount } from '@/api/accounts'
import { keys } from '@/api/keys'
import { refreshHomeFeed } from '@/composables/useTimeline'
import { requireSignIn } from '@/lib/auth'
import { expectCountChange, shiftCount } from '@/lib/followCounts'
import type { Account, ProfilePage, Relationship } from '@/types/pixelfed'
import type { StoryCarouselResponse } from '@/types/stories'

type FollowState = 'following' | 'requested' | 'none'

interface FollowContext {
  predicted: FollowState
  selfId: string | null
}

const states = reactive(new Map<string, FollowState>())

function stateFrom(relationship: Relationship | null | undefined): FollowState {
  if (relationship?.following) {
    return 'following'
  }
  return relationship?.requested ? 'requested' : 'none'
}

export function seedFollowState(id: string, relationship: Relationship | null | undefined) {
  if (relationship && !states.has(id)) {
    states.set(id, stateFrom(relationship))
  }
}

export function rememberRelationships(queryClient: QueryClient, relationships: Relationship[]) {
  relationships.forEach((relationship) => {
    const id = String(relationship.id)
    seedFollowState(id, relationship)
    queryClient.setQueryData(keys.relationship(id), relationship)
  })
}

export function setFollowState(id: string, relationship: Pick<Relationship, 'following' | 'requested'>) {
  states.set(id, stateFrom(relationship as Relationship))
}

function followingCount(state: FollowState): number {
  return state === 'following' ? 1 : 0
}

function profileOf(queryClient: QueryClient, id: string): ProfilePage | undefined {
  return queryClient
    .getQueriesData<ProfilePage>({ queryKey: keys.profiles() })
    .map(([, page]) => page)
    .find((page) => page?.account.id === id)
}

function applyFollow(
  queryClient: QueryClient,
  account: Account,
  from: FollowState,
  to: FollowState,
  selfId: string | null,
) {
  const change = followingCount(to) - followingCount(from)
  expectCountChange(
    account.id,
    'followers_count',
    profileOf(queryClient, account.id)?.account.followers_count ?? account.followers_count,
    change,
  )
  if (selfId) {
    const shown =
      profileOf(queryClient, selfId)?.account.following_count ??
      queryClient.getQueryData<Account | null>(keys.session())?.following_count
    if (shown !== undefined) {
      expectCountChange(selfId, 'following_count', shown, change)
    }
  }

  queryClient.setQueriesData<ProfilePage>({ queryKey: keys.profiles() }, (page) => {
    if (!page) {
      return page
    }
    if (page.account.id === account.id) {
      return {
        ...page,
        account: shiftCount(page.account, 'followers_count', change),
        relationship: page.relationship
          ? { ...page.relationship, following: to === 'following', requested: to === 'requested' }
          : page.relationship,
        story: to === 'following' ? page.story : null,
      }
    }
    if (selfId && page.account.id === selfId) {
      return { ...page, account: shiftCount(page.account, 'following_count', change) }
    }
    return page
  })

  if (to !== 'following') {
    queryClient.setQueryData<StoryCarouselResponse>(keys.stories(), (data) =>
      data ? { ...data, nodes: data.nodes.filter((node) => node.profile_id !== account.id) } : data,
    )
  }
}

function profilesOf(id: string) {
  return {
    queryKey: keys.profiles(),
    predicate: (query: { state: { data: unknown } }) =>
      (query.state.data as ProfilePage | undefined)?.account.id === id,
  }
}

function refreshFollowed(queryClient: QueryClient, id: string) {
  void queryClient.invalidateQueries(profilesOf(id))
  void queryClient.invalidateQueries({ queryKey: keys.stories() })
}

export function useFollow() {
  const queryClient = useQueryClient()

  const mutation = useMutation({
    mutationFn: ({ account, previous }: { account: Account; previous: FollowState }) =>
      previous === 'none' ? followAccount(account.id) : unfollowAccount(account.id),
    onMutate: async ({ account, previous }): Promise<FollowContext> => {
      const predicted: FollowState = previous === 'none' ? (account.locked ? 'requested' : 'following') : 'none'
      const selfId = queryClient.getQueryData<Account | null>(keys.session())?.id ?? null
      states.set(account.id, predicted)
      await queryClient.cancelQueries(profilesOf(account.id))
      applyFollow(queryClient, account, previous, predicted, selfId)
      return { predicted, selfId }
    },
    onSuccess: (relationship, { account, previous }, context) => {
      const actual = stateFrom(relationship)
      states.set(account.id, actual)
      queryClient.setQueryData(keys.relationship(account.id), relationship)
      if (context && actual !== context.predicted) {
        applyFollow(queryClient, account, context.predicted, actual, context.selfId)
      }
      if (!!relationship.following !== (previous === 'following')) {
        refreshHomeFeed(queryClient)
      }
    },
    onError: (_error, { account, previous }, context) => {
      states.set(account.id, previous)
      if (context) {
        applyFollow(queryClient, account, context.predicted, previous, context.selfId)
      }
    },
    onSettled: (_data, _error, { account }) => refreshFollowed(queryClient, account.id),
  })

  function stateOf(id: string): FollowState {
    return states.get(id) ?? 'none'
  }

  function toggle(account: Account, onFollowed?: () => void) {
    if (requireSignIn({ kind: 'follow', account })) {
      const previous = stateOf(account.id)
      mutation.mutate(
        { account, previous },
        {
          onSuccess: (relationship) => {
            if (previous === 'none' && stateFrom(relationship) !== 'none') {
              onFollowed?.()
            }
          },
        },
      )
    }
  }

  function labelOf(id: string): string {
    const state = stateOf(id)
    return state === 'following' ? 'Following' : state === 'requested' ? 'Requested' : 'Follow'
  }

  return {
    stateOf,
    labelOf,
    toggle,
  }
}

export function useRelationship(id: MaybeRefOrGetter<string | undefined>, enabled: MaybeRefOrGetter<boolean> = true) {
  const query = useQuery({
    queryKey: computed(() => keys.relationship(toValue(id) ?? '')),
    queryFn: () => fetchRelationship(toValue(id) ?? ''),
    enabled: computed(() => !!toValue(id) && toValue(enabled)),
    staleTime: 5 * 60_000,
    gcTime: 30 * 60_000,
  })

  watch(
    () => query.data.value,
    (relationship) => {
      const key = toValue(id)
      if (key && relationship) {
        states.set(key, stateFrom(relationship))
      }
    },
    { immediate: true },
  )

  return query
}
