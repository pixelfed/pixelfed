import { mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import GroupNotifyTypesModal from '@/components/groups/GroupNotifyTypesModal.vue'
import GroupPollCard from '@/components/groups/GroupPollCard.vue'
import GroupPostMenu from '@/components/groups/GroupPostMenu.vue'
import { i18n } from '@/i18n'
import enUS from '@/i18n/locales/en-US.json'
import type { GroupNotification } from '@/types/groups'
import {
  notificationLabel,
  notificationExcerpt,
  notificationParts,
  notifyGroupTypes,
  notifyKinds,
  notifyLevelLabel,
  notifyLevels,
  notifyRowType,
  type TextPart,
} from '@/utils/groupNotifications'

const state = vi.hoisted(() => ({
  user: null as Record<string, unknown> | null,
  stories: false,
  toasts: [] as Record<string, unknown>[],
  notify: { types: {} as Record<string, boolean> } as { types: Record<string, boolean> } | undefined,
  notifyPending: false,
  updates: [] as Record<string, unknown>[],
  updateFails: false,
  voteFails: false,
  votes: [] as Record<string, unknown>[],
}))

vi.mock('vue-router', () => ({
  useRouter: () => ({ push: () => {}, replace: () => {} }),
  RouterLink: { template: '<a><slot /></a>' },
}))
vi.mock('@/composables/useSession', async () => {
  const { computed } = await import('vue')
  return { useSession: () => ({ user: computed(() => state.user) }) }
})
vi.mock('@/composables/useSiteConfig', async () => {
  const { computed } = await import('vue')
  return { useSiteConfig: () => ({ config: computed(() => ({ features: { stories: state.stories } })) }) }
})
vi.mock('@/composables/useStoryComposer', () => ({
  useStoryComposerState: () => ({ openWithGroupPost: () => {} }),
}))
vi.mock('@/composables/useToast', () => ({
  useToast: () => ({ show: (toast: Record<string, unknown>) => state.toasts.push(toast) }),
}))
vi.mock('@/composables/useGroupAdmin', async () => {
  const { ref } = await import('vue')
  return {
    useBlockAccount: () => ({
      reset: () => {},
      mutate: (_input: unknown, options: { onSuccess?: () => void }) => options.onSuccess?.(),
      isPending: ref(false),
      isError: ref(false),
      error: ref(null),
    }),
  }
})
vi.mock('@/composables/useGroups', async () => {
  const { ref } = await import('vue')
  const idle = () => ({ isPending: ref(false), isError: ref(false), error: ref(null) })
  return {
    useDeleteGroupPost: () => ({ ...idle(), mutate: () => {} }),
    useEndGroupPoll: () => ({ ...idle(), mutate: () => {} }),
    useLockGroupPost: () => ({
      ...idle(),
      mutate: (_input: unknown, options: { onSuccess?: () => void; onError?: (e: unknown) => void }) =>
        state.updateFails ? options.onError?.('x') : options.onSuccess?.(),
    }),
    usePinGroupPost: () => ({
      ...idle(),
      mutate: (_input: unknown, options: { onSuccess?: () => void; onError?: (e: unknown) => void }) =>
        state.updateFails ? options.onError?.('x') : options.onSuccess?.(),
    }),
    useVoteGroupPoll: () => ({
      isPending: ref(false),
      mutate: (input: Record<string, unknown>, options: { onError?: (e: unknown) => void }) => {
        state.votes.push(input)
        if (state.voteFails) {
          options.onError?.('x')
        }
      },
    }),
  }
})
vi.mock('@/composables/useGroupNotifications', async () => {
  const { computed, ref } = await import('vue')
  return {
    useGroupNotify: () => ({
      data: computed(() => state.notify),
      isPending: ref(false),
    }),
    useUpdateGroupNotify: () => ({
      isPending: ref(false),
      mutate: (input: Record<string, unknown>, options: { onError?: () => void }) => {
        state.updates.push(input)
        if (state.updateFails) {
          options.onError?.()
        }
      },
    }),
  }
})

vi.mock('@/components/Avatar.vue', () => ({ default: { template: '<span />' } }))

const t = i18n.global.t
const flat = (html: string) =>
  html
    .replace(/<[^>]*>/g, ' ')
    .replace(/\s+/g, ' ')
    .trim()
const stubs = {
  AppIcon: { props: ['name'], template: '<i :data-icon="name" />' },
  GroupPostEditModal: true,
  GroupReportModal: true,
  GroupPollVotersModal: true,
  RouterLink: { template: '<a><slot /></a>' },
  DropdownMenu: {
    props: ['label', 'title'],
    template:
      '<div data-menu :data-label="label" :data-title="title"><slot name="trigger" :toggle="() => {}" :expanded="false" /><slot /></div>',
  },
  DropdownItem: { emits: ['select'], template: '<button data-item @click="$emit(\'select\')"><slot /></button>' },
  ConfirmModal: {
    props: ['title', 'body', 'confirmLabel', 'pendingLabel'],
    template: '<div data-confirm>{{ title }}|{{ body }}|{{ confirmLabel }}|{{ pendingLabel }}<slot /></div>',
  },
  ModalShell: { props: ['label'], template: '<div :data-label="label"><slot /></div>' },
  IconButton: { props: ['label'], template: '<button :aria-label="label" />' },
  SwitchRow: { props: ['label', 'hint'], template: '<div data-switch>{{ label }}|{{ hint }}</div>' },
}
const render = (component: object, props: Record<string, unknown> = {}) =>
  mount(component, { props, global: { plugins: [i18n], stubs } })

const account = (patch: Record<string, unknown> = {}) => ({
  id: 'u1',
  username: 'ada',
  acct: 'ada@example.social',
  avatar: '',
  ...patch,
})
const post = (patch: Record<string, unknown> = {}) => ({
  id: 'p1',
  group_id: 'g1',
  account: account(),
  pinned: false,
  comments_disabled: false,
  poll: null,
  story_shareable: false,
  ...patch,
})
const poll = (patch: Record<string, unknown> = {}) => ({
  id: 'poll1',
  options: [
    { title: 'Yes', votes_count: 3 },
    { title: 'No', votes_count: 1 },
  ],
  multiple: false,
  voters: 'public',
  votes_count: 4,
  voters_count: 4,
  expires_at: null,
  expired: false,
  closed: false,
  voted: false,
  own_votes: [],
  can_see_voters: false,
  remote: false,
  ...patch,
})

beforeEach(() => {
  state.user = null
  state.stories = false
  state.toasts = []
  state.notify = { types: {} }
  state.updates = []
  state.updateFails = false
  state.voteFails = false
  state.votes = []
})

const shown = (n: number) => (n === 1234 ? '1,234' : String(n))
const pluralCases = [0, 1, 2, 1234]

describe('post menu', () => {
  const items = (wrapper: ReturnType<typeof render>) =>
    wrapper.findAll('[data-menu] button[data-item]').map((b) => b.text())

  it('matches the pre-conversion text for the author', () => {
    state.user = { id: 'u1' }
    const wrapper = render(GroupPostMenu, { post: post({ poll: poll() }), canModerate: true, canReport: true })
    const menu = wrapper.find('[data-menu]')
    expect(menu.attributes('data-label')).toBe('Post options')
    expect(menu.attributes('data-title')).toBe('Post by ada@example.social')
    expect(wrapper.find('button[aria-label]').attributes('aria-label')).toBe('Post options')
    expect(items(wrapper)).toEqual([
      'Go to post',
      'View profile',
      'Copy link',
      'Edit',
      'End poll',
      'Pin to top',
      'Turn off comments',
      'Delete',
    ])
  })

  it('matches the pre-conversion text for a moderator viewing someone else', () => {
    state.user = { id: 'me' }
    state.stories = true
    const wrapper = render(GroupPostMenu, {
      post: post({ pinned: true, comments_disabled: true, story_shareable: true }),
      canModerate: true,
      canReport: true,
    })
    expect(items(wrapper)).toEqual([
      'Go to post',
      'View profile',
      'Copy link',
      'Add to your story',
      'Unpin',
      'Turn on comments',
      'Report post',
      'Block ada from group',
      'Delete',
    ])
  })

  it('toasts the old pin and comment messages', async () => {
    state.user = { id: 'me' }
    const find = (wrapper: ReturnType<typeof render>, text: string) =>
      wrapper.findAll('[data-menu] button[data-item]').find((b) => b.text() === text)
    await find(render(GroupPostMenu, { post: post(), canModerate: true }), 'Pin to top')?.trigger('click')
    await find(render(GroupPostMenu, { post: post({ pinned: true }), canModerate: true }), 'Unpin')?.trigger('click')
    await find(render(GroupPostMenu, { post: post(), canModerate: true }), 'Turn off comments')?.trigger('click')
    await find(
      render(GroupPostMenu, { post: post({ comments_disabled: true }), canModerate: true }),
      'Turn on comments',
    )?.trigger('click')
    expect(state.toasts.map((toast) => toast.message)).toEqual([
      'Pinned to the top',
      'Unpinned',
      'Comments turned off',
      'Comments turned on',
    ])
    state.toasts = []
    state.updateFails = true
    await find(render(GroupPostMenu, { post: post(), canModerate: true }), 'Pin to top')?.trigger('click')
    await find(render(GroupPostMenu, { post: post(), canModerate: true }), 'Turn off comments')?.trigger('click')
    expect(state.toasts.map((toast) => toast.message)).toEqual([
      'That post could not be pinned.',
      'That did not work. Try again.',
    ])
  })

  it('shows the old confirmation dialogs and block toast', async () => {
    state.user = { id: 'me' }
    const wrapper = render(GroupPostMenu, { post: post({ poll: poll() }), canModerate: true, canReport: true })
    const click = (text: string) =>
      wrapper
        .findAll('[data-menu] button[data-item]')
        .find((b) => b.text() === text)
        ?.trigger('click')
    await click('Delete')
    expect(wrapper.find('[data-confirm]').text()).toBe(
      'Delete post|This post and its comments will be removed from the group.|Delete|Deleting',
    )
    const ending = render(GroupPostMenu, { post: post({ poll: poll() }), canModerate: true })
    await ending
      .findAll('[data-menu] button[data-item]')
      .find((b) => b.text() === 'End poll')
      ?.trigger('click')
    expect(ending.find('[data-confirm]').text()).toBe(
      'End poll|Voting stops now and everyone sees the final results.|End poll|Ending',
    )
    await click('Block ada from group')
    const block = wrapper.findAll('[data-confirm]').find((c) => c.text().startsWith('Block from group'))
    expect(block?.text()).toBe(
      'Block from group|ada@example.social will be removed and will not be able to see, join or post in this group.|Block|Blocking' +
        'Also remove their posts and comments' +
        'Everything they shared in this group',
    )
  })
})

describe('poll card', () => {
  const text = (wrapper: ReturnType<typeof render>) => flat(wrapper.html())

  it('matches the pre-conversion voting text', () => {
    state.user = { id: 'me' }
    const wrapper = render(GroupPollCard, { post: post(), poll: poll(), canInteract: true })
    expect(wrapper.find('legend').text()).toBe('Pick one answer')
    expect(wrapper.find('[data-poll-public-notice]').text()).toBe(
      'Votes are public. Everyone in the group can see what you pick.',
    )
    expect(wrapper.find('[data-poll-public-notice] strong').text()).toBe('Votes are public.')
    expect(wrapper.find('[data-poll-peek]').text()).toBe('See results')
    expect(wrapper.find('[data-poll-vote]').text()).toBe('Vote')
    expect(flat(wrapper.find('[data-poll-meta]').html())).toBe('4 people voted · Public votes')
    const multiple = render(GroupPollCard, { post: post(), poll: poll({ multiple: true }), canInteract: true })
    expect(multiple.find('legend').text()).toBe('Pick one or more answers')
  })

  it('counts picked answers on the vote button', async () => {
    state.user = { id: 'me' }
    const wrapper = render(GroupPollCard, { post: post(), poll: poll({ multiple: true }), canInteract: true })
    await wrapper.findAll('input')[0].setValue(true)
    await wrapper.findAll('input')[1].setValue(true)
    expect(wrapper.find('[data-poll-vote]').text()).toBe('Vote (2)')
    await wrapper.find('[data-poll-peek]').trigger('click')
    expect(wrapper.find('[data-poll-peek]').text()).toBe('Back to voting')
  })

  it('shows the failure message when voting fails', async () => {
    state.user = { id: 'me' }
    state.voteFails = true
    const wrapper = render(GroupPollCard, { post: post(), poll: poll(), canInteract: true })
    await wrapper.findAll('input')[0].setValue(true)
    await wrapper.find('[data-poll-vote]').trigger('click')
    expect(wrapper.find('[role="alert"]').text()).toBe('Your vote did not go through.')
  })

  it('matches the result view wording', () => {
    state.user = { id: 'me' }
    const ended = poll({
      voted: true,
      expired: true,
      expires_at: new Date(Date.now() - 3 * 3600_000).toISOString(),
      own_votes: [0],
      can_see_voters: true,
      voters_count: 1,
      votes_count: 1,
      options: [
        { title: 'Yes', votes_count: 1 },
        { title: 'No', votes_count: 0 },
      ],
    })
    const wrapper = render(GroupPollCard, { post: post(), poll: ended })
    const results = wrapper.findAll('[data-poll-result]').map((row) => flat(row.html()))
    expect(results[0]).toContain('Yes , your vote 100% , 1 vote')
    expect(results[1]).toContain('No 0% , 0 votes')
    expect(flat(wrapper.find('[data-poll-meta]').html())).toMatch(
      /^Final results · 1 person voted · Ended .+ · Public votes$/,
    )
    expect(wrapper.find('[data-poll-see-voters]').text()).toBe('See who voted')
    const bare = render(GroupPollCard, { post: post(), poll: { ...ended, expires_at: null } })
    expect(flat(bare.find('[data-poll-meta]').html())).toBe('Final results · 1 person voted · Ended · Public votes')
  })

  it('words the visibility labels and remote hint', () => {
    state.user = { id: 'me' }
    const voted = { voted: true }
    expect(text(render(GroupPollCard, { post: post(), poll: poll({ ...voted, voters: 'private' }) }))).toContain(
      'Private votes',
    )
    expect(text(render(GroupPollCard, { post: post(), poll: poll({ ...voted, voters: 'author' }) }))).toContain(
      'Only ada sees votes',
    )
    state.user = { id: 'u1' }
    expect(text(render(GroupPollCard, { post: post(), poll: poll({ voters: 'author' }) }))).toContain(
      'Only you see who voted',
    )
    state.user = { id: 'me' }
    const remote = (origin: unknown) =>
      render(GroupPollCard, { post: post({ origin }), poll: poll({ remote: true }), canInteract: true })
        .find('[data-poll-remote]')
        .text()
    expect(remote({ domain: 'far.example' })).toBe(
      'A poll from far.example. Your vote goes there and the counts update from there.',
    )
    expect(remote(null)).toBe('A poll from its server. Your vote goes there and the counts update from there.')
  })
})

describe('notify types modal', () => {
  it('matches the pre-conversion text including the stray space before the period', () => {
    const wrapper = render(GroupNotifyTypesModal, { group: { id: 'g1', name: 'Darkroom' } })
    expect(wrapper.attributes('data-label')).toBe('Choose types')
    expect(wrapper.find('h2').text()).toBe('Choose types')
    expect(wrapper.find('button[aria-label]').attributes('aria-label')).toBe('Close')
    const intro = wrapper.find('p')
    expect(flat(intro.html())).toBe(
      'What you hear about from Darkroom . Requests, reports and approvals always come through.',
    )
    expect(intro.find('span').text()).toBe('Darkroom')
    expect(intro.find('span').classes()).toEqual(['font-semibold', 'text-ink'])
    expect(wrapper.findAll('[data-switch]').map((row) => row.text())).toEqual([
      'Likes|On your posts and comments',
      'Comments|On your posts',
      'Replies|To your comments',
      'Mentions|When someone mentions you',
      'New comments in your threads|On posts you commented on',
      'Busy posts|Yours, or ones you commented on',
      'Pinned posts|When admins pin a post',
      'New posts|Every post in this group',
    ])
    expect(wrapper.findAll('footer button').map((b) => b.text())).toEqual(['Reset to Default', 'Save'])
  })

  it('shows the old failure message', async () => {
    state.updateFails = true
    const wrapper = render(GroupNotifyTypesModal, { group: { id: 'g1', name: 'Darkroom' } })
    await wrapper.findAll('footer button')[1].trigger('click')
    expect(wrapper.find('[role="alert"]').text()).toBe("That didn't save. Try again.")
  })
})

describe('notification helpers', () => {
  const group = { id: 'g1', name: 'Darkroom' }
  const actor = { id: 'u1', username: 'ada', acct: 'ada@example.social' }
  const other = (n: number) => ({ id: `u${n}`, username: `u${n}`, acct: `user${n}@example.social` })
  const make = (patch: Record<string, unknown>) =>
    ({ id: 'n1', group, account: actor, count: 1, ...patch }) as unknown as GroupNotification
  const strong = (text: string): TextPart => ({ text, strong: true })
  const plain = (text: string): TextPart => ({ text })

  const joined = (parts: { text: string; strong?: boolean }[]) =>
    parts.reduce<{ text: string; strong?: boolean }[]>((out, part) => {
      const last = out[out.length - 1]
      if (last && !last.strong && !part.strong) {
        last.text += part.text
      } else {
        out.push({ ...part })
      }
      return out
    }, [])

  const cases: [string, GroupNotification, TextPart[], string][] = [
    [
      'summary for one group',
      make({ type: 'group:like:summary', summary: { likes: 1234, groups: 1 } }),
      [plain('Your posts in '), strong('Darkroom'), plain(' got '), strong('1,234 likes')],
      'Your posts in Darkroom got 1,234 likes',
    ],
    [
      'summary across groups',
      make({ type: 'group:like:summary', summary: { likes: 1, groups: 3 } }),
      [plain('Your posts got '), strong('1 like'), plain(' across 3 groups')],
      'Your posts got 1 like across 3 groups',
    ],
    [
      'post like by one',
      make({ type: 'group:like' }),
      [strong('ada@example.social'), plain(' liked your post in '), strong('Darkroom')],
      'ada@example.social liked your post in Darkroom',
    ],
    [
      'comment like by two',
      make({ type: 'group:comment:like', count: 2, accounts: [actor, other(2)] }),
      [
        strong('ada@example.social'),
        plain(' and '),
        strong('user2@example.social'),
        plain(' liked your comment in '),
        strong('Darkroom'),
      ],
      'ada@example.social and user2@example.social liked your comment in Darkroom',
    ],
    [
      'like by three',
      make({ type: 'group:like', count: 3, accounts: [actor, other(2), other(3)] }),
      [
        strong('ada@example.social'),
        plain(', '),
        strong('user2@example.social'),
        plain(' and 1 other'),
        plain(' liked your post in '),
        strong('Darkroom'),
      ],
      'ada@example.social, user2@example.social and 1 other liked your post in Darkroom',
    ],
    [
      'like by many',
      make({ type: 'group:like', count: 1236, accounts: [actor, other(2)] }),
      [
        strong('ada@example.social'),
        plain(', '),
        strong('user2@example.social'),
        plain(' and 1,234 others'),
        plain(' liked your post in '),
        strong('Darkroom'),
      ],
      'ada@example.social, user2@example.social and 1,234 others liked your post in Darkroom',
    ],
    [
      'like by nobody known',
      make({ type: 'group:like', account: null }),
      [strong('Someone'), plain(' liked your post in '), strong('Darkroom')],
      'Someone liked your post in Darkroom',
    ],
    [
      'story by one',
      make({ type: 'group:story' }),
      [strong('ada@example.social'), plain(' added your post in '), strong('Darkroom'), plain(' to their story')],
      'ada@example.social added your post in Darkroom to their story',
    ],
    [
      'story by several',
      make({ type: 'group:story', count: 2, accounts: [actor, other(2)] }),
      [
        strong('ada@example.social'),
        plain(' and '),
        strong('user2@example.social'),
        plain(' added your post in '),
        strong('Darkroom'),
        plain(' to their stories'),
      ],
      'ada@example.social and user2@example.social added your post in Darkroom to their stories',
    ],
    [
      'thread with one comment',
      make({ type: 'group:thread', count: 1 }),
      [plain('1 new comment'), plain(' since yours in '), strong('Darkroom')],
      '1 new comment since yours in Darkroom',
    ],
    [
      'thread with many comments',
      make({ type: 'group:thread', count: 1234 }),
      [plain('1,234 new comments'), plain(' since yours in '), strong('Darkroom')],
      '1,234 new comments since yours in Darkroom',
    ],
    [
      'mention',
      make({ type: 'group:mention' }),
      [strong('ada@example.social'), plain(' mentioned you in '), strong('Darkroom')],
      'ada@example.social mentioned you in Darkroom',
    ],
    [
      'pin',
      make({ type: 'group:pin' }),
      [strong('ada@example.social'), plain(' pinned a post in '), strong('Darkroom')],
      'ada@example.social pinned a post in Darkroom',
    ],
    [
      'post without an account',
      make({ type: 'group:post', account: null }),
      [strong('Someone'), plain(' posted in '), strong('Darkroom')],
      'Someone posted in Darkroom',
    ],
    [
      'accepted invite',
      make({ type: 'group:invite:accepted' }),
      [strong('ada@example.social'), plain(' accepted your invite and joined '), strong('Darkroom')],
      'ada@example.social accepted your invite and joined Darkroom',
    ],
    [
      'own busy post',
      make({ type: 'group:busy', busy: { own: true, minutes: 30, comments: 2, likes: 0 } }),
      [plain('Your post in '), strong('Darkroom'), plain(' is taking off')],
      'Your post in Darkroom is taking off',
    ],
    [
      'other busy post',
      make({ type: 'group:busy', busy: { own: false, minutes: 30, comments: 2, likes: 0 } }),
      [plain('A post you commented on is busy in '), strong('Darkroom')],
      'A post you commented on is busy in Darkroom',
    ],
    [
      'single report',
      make({ type: 'group:report', count: 1 }),
      [plain('1 new report'), plain(' in '), strong('Darkroom')],
      '1 new report in Darkroom',
    ],
    [
      'many reports',
      make({ type: 'group:report', count: 1234 }),
      [plain('1,234 new reports'), plain(' in '), strong('Darkroom')],
      '1,234 new reports in Darkroom',
    ],
    [
      'milestone',
      make({ type: 'group:milestone', milestone: 1000 }),
      [strong('Darkroom'), plain(' reached '), strong('1,000 members')],
      'Darkroom reached 1,000 members',
    ],
    [
      'removed post',
      make({ type: 'group:removed', removed: { kind: 'post' } }),
      [plain('Moderators removed your post in '), strong('Darkroom')],
      'Moderators removed your post in Darkroom',
    ],
    [
      'removed comment',
      make({ type: 'group:removed', removed: { kind: 'comment' } }),
      [plain('Moderators removed your comment in '), strong('Darkroom')],
      'Moderators removed your comment in Darkroom',
    ],
  ]

  it.each(cases)('notificationParts and notificationLabel: %s', (_name, notification, parts, label) => {
    expect(joined(notificationParts(notification, t))).toEqual(joined(parts))
    expect(joined(notificationParts(notification))).toEqual(joined(parts))
    expect(notificationLabel(notification, t)).toBe(label)
    expect(notificationLabel(notification)).toBe(label)
  })

  const busy = (patch: Record<string, unknown>) =>
    make({ type: 'group:busy', busy: { own: false, minutes: 30, comments: 1, likes: 0, ...patch } })

  it.each([
    [make({ type: 'group:like:summary', excerpt: 'Sunset' }), 'Most liked: Sunset'],
    [make({ type: 'group:like:summary', excerpt: '' }), null],
    [busy({ minutes: 30, comments: 1 }), '1 comment in the last 30 minutes'],
    [busy({ minutes: 45, comments: 2 }), '2 comments in the last 45 minutes'],
    [busy({ minutes: 60, comments: 0 }), '0 comments in the last hour'],
    [busy({ minutes: 180, comments: 1234 }), '1,234 comments in the last 3 hours'],
    [busy({ minutes: 90, comments: 1 }), '1 comment in the last 90 minutes'],
    [busy({ own: true, likes: 1, minutes: 120, comments: 2 }), '2 comments and 1 like in the last 2 hours'],
    [busy({ own: true, likes: 1234, minutes: 60, comments: 1 }), '1 comment and 1,234 likes in the last hour'],
    [busy({ own: true, likes: 0, minutes: 60, comments: 1 }), '1 comment in the last hour'],
    [make({ type: 'group:removed', removed: { reason: 'spam', excerpt: 'buy now' } }), 'Reason: Spam · buy now'],
    [make({ type: 'group:removed', removed: { excerpt: 'buy now' } }), 'buy now'],
    [make({ type: 'group:removed', removed: {} }), null],
    [make({ type: 'group:post', excerpt: 'hi' }), 'hi'],
  ])('notificationExcerpt %#', (notification, expected) => {
    expect(notificationExcerpt(notification, t)).toBe(expected)
    expect(notificationExcerpt(notification)).toBe(expected)
  })

  it.each([
    ['custom', 'Custom'],
    ['everything', 'Every post'],
    ['default', 'Default'],
    ['replies', 'Replies and mentions'],
    ['off', 'Off'],
  ] as const)('notifyLevelLabel %s', (level, expected) => {
    expect(notifyLevelLabel(level, t)).toBe(expected)
    expect(notifyLevelLabel(level)).toBe(expected)
  })

  it('keeps the old level, kind, type and row labels', () => {
    expect(notifyLevels(t)).toEqual([
      { key: 'everything', label: 'Every post', hint: 'New posts too, plus everything below' },
      { key: 'default', label: 'Default', hint: 'Follows your settings for all groups' },
      { key: 'replies', label: 'Replies and mentions', hint: 'Only when someone talks to you' },
      { key: 'off', label: 'Off', hint: 'Nothing from this group' },
    ])
    expect(notifyKinds(t).map(({ key, label, short }) => [key, label, short])).toEqual([
      [null, 'Everything', 'Everything'],
      ['replies', 'Replies and mentions', 'Replies'],
      ['likes', 'Likes', 'Likes'],
      ['busy', 'Busy posts', 'Busy'],
      ['requests', 'Requests and reports', 'Requests'],
    ])
    expect(notifyGroupTypes(t).map(({ label, hint }) => [label, hint])).toEqual([
      ['Likes', 'On your posts and comments'],
      ['Comments', 'On your posts'],
      ['Replies', 'To your comments'],
      ['Mentions', 'When someone mentions you'],
      ['New comments in your threads', 'On posts you commented on'],
      ['Busy posts', 'Yours, or ones you commented on'],
      ['Pinned posts', 'When admins pin a post'],
      ['New posts', 'Every post in this group'],
    ])
    expect(
      (
        [
          'group:like',
          'group:like:summary',
          'group:comment:like',
          'group:mention',
          'group:thread',
          'group:busy',
          'group:pin',
          'group:invite:accepted',
          'group:report',
          'group:milestone',
          'group:story',
        ] as const
      ).map((type) => notifyRowType(type, t)?.label),
    ).toEqual([
      'likes',
      'likes',
      'comment likes',
      'mentions',
      'thread updates',
      'busy posts',
      'pinned posts',
      'accepted invites',
      'reports',
      'milestones',
      'story shares',
    ])
  })
})

describe('plural messages', () => {
  const group = 'webui.groups.'
  interface Spec {
    one: string
    many: string
    raw?: boolean
    wrap?: (s: string) => string
    extra?: Record<string, string>
  }
  const noun = (one: string, many: string, rest: Partial<Spec> = {}): Spec => ({ one, many, ...rest })
  const members = noun('member', 'members')
  const comments = noun('comment', 'comments')
  const likes = noun('like', 'likes')
  const cases: Record<string, Spec> = {
    'group_members.member_count': members,
    'group_members.request_count': noun('request', 'requests'),
    'group_mention_card.member_count': members,
    'group_result_row.member_count': members,
    'group_notifications.comment_total': comments,
    'group_notifications.like_total': likes,
    'group_notifications.member_total': members,
    'group_notifications.report': noun('new report', 'new reports', {
      wrap: (s) => `${s} in Darkroom`,
      extra: { group: 'Darkroom' },
    }),
    'group_notifications.thread': noun('new comment', 'new comments', {
      wrap: (s) => `${s} since yours in Darkroom`,
      extra: { group: 'Darkroom' },
    }),
    'group_poll_card.people_voted': noun('person voted', 'people voted'),
    'group_poll_card.vote_count': noun('vote', 'votes', { wrap: (s) => `, ${s}` }),
    'group_poll_voters_modal.hidden_votes': noun('vote', 'votes', {
      wrap: (s) => `+ ${s} from other servers. Their apps didn't say votes are shown, so they count without names.`,
    }),
    'group_post_card.comment_count': comments,
    'group_post_card.likes_label': noun('like', 'likes', { wrap: (s) => `See who liked this, ${s}` }),
    'group_post_edit_modal.edits_left': noun('edit', 'edits', { raw: true, wrap: (s) => `${s} left on this post.` }),
    'group_post_peek.comment_count': comments,
    'group_post_row.comment_count': comments,
    'group_post_row.like_count': likes,
    'group_post_tile.comment_count': comments,
    'group_post_tile.like_count': likes,
  }
  const rows = Object.entries(cases).flatMap(([key, spec]) => pluralCases.map((n) => [key, n, spec] as const))

  it.each(rows)('%s renders %i like the old pluralize call', (key, n, spec) => {
    const shownCount = spec.raw ? String(n) : shown(n)
    const phrase = `${shownCount} ${n === 1 ? spec.one : spec.many}`
    const expected = spec.wrap ? spec.wrap(phrase) : phrase
    expect(t(group + key, { ...spec.extra, count: spec.raw ? n : shown(n) }, n)).toBe(expected)
  })

  it.each(pluralCases)('group_notifications.many_names renders %i like the old wording', (n) => {
    const text = t(group + 'group_notifications.many_names', { first: 'A', second: 'B', count: shown(n) }, n)
    expect(text).toBe(`A, B and ${shown(n)} ${n === 1 ? 'other' : 'others'}`)
  })

  it('lets the plural argument pick the form even when count is a formatted string', () => {
    expect(t(group + 'group_post_row.like_count', { count: '1' }, 1)).toBe('1 like')
    expect(t(group + 'group_post_row.like_count', { count: '1,234' }, 1234)).toBe('1,234 likes')
    expect(t(group + 'group_post_row.like_count', { count: '0' }, 0)).toBe('0 likes')
  })

  it('covers every plural message in this area', () => {
    const sections = new Set([
      'group_members',
      'group_mention_card',
      'group_notifications',
      'group_poll_card',
      'group_poll_voters_modal',
      'group_post_card',
      'group_post_edit_modal',
      'group_post_peek',
      'group_post_row',
      'group_post_tile',
      'group_result_row',
    ])
    const found = Object.entries(enUS.webui.groups as Record<string, Record<string, unknown>>)
      .filter(([name]) => sections.has(name))
      .flatMap(([name, entries]) =>
        Object.entries(entries)
          .filter(([, value]) => typeof value === 'string' && value.includes(' | '))
          .map(([key]) => `${name}.${key}`),
      )
    const covered = [...Object.keys(cases), 'group_notifications.many_names']
    expect(new Set(covered)).toEqual(new Set(found))
    expect(new Set(covered).size).toBe(21)
  })
})
