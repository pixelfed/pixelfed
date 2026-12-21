import { mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import SettingsActivity from '@/components/groups/settings/SettingsActivity.vue'
import SettingsDelete from '@/components/groups/settings/SettingsDelete.vue'
import GroupSearch from '@/components/groups/GroupSearch.vue'
import { i18n } from '@/i18n'
import enUS from '@/i18n/locales/en-US.json'
import GroupsIndex from '@/pages/groups/index.vue'
import GroupPostPage from '@/pages/groups/post.vue'
import { handleProblem } from '@/utils/groupHandle'
import { POLL_LENGTHS, POLL_VOTERS, pollProblem, pollTimeLeft } from '@/utils/groupPolls'
import { GROUP_SEARCH_RANGES, GROUP_SEARCH_SORTS } from '@/utils/groupSearch'
import {
  GROUP_TABS,
  REPORT_REASONS,
  activityParts,
  groupPhotoTypesText,
  groupPostPreview,
  membershipHint,
  membershipLabel,
  notificationText,
  photoLabel,
  privateSoftwareText,
  reportReasonLabel,
  roleHint,
  roleLabel,
  slotMark,
} from '@/utils/groups'

const state = vi.hoisted(() => ({
  guest: false,
  query: {} as Record<string, unknown>,
  activity: [] as Record<string, unknown>[],
  activityPending: false,
  activityError: false,
  activityFetching: false,
  search: { remote: null, groups: [] } as { remote: Record<string, unknown> | null; groups: Record<string, unknown>[] },
  searchFetching: false,
  deleteError: null as unknown,
  post: undefined as Record<string, unknown> | undefined,
  postPending: false,
  postError: null as unknown,
  group: undefined as Record<string, unknown> | undefined,
  comments: [] as Record<string, unknown>[],
  commentsPending: false,
  commentsError: false,
  commentsNext: false,
  commentsFetchingNext: false,
  thread: { root: null as Record<string, unknown> | null, pending: false, error: false },
  mine: [] as Record<string, unknown>[],
  yours: [] as Record<string, unknown>[],
  canCreate: true,
  configError: false,
  bell: 0,
}))

vi.mock('vue-router', () => ({
  useRouter: () => ({ push: () => {}, replace: () => {} }),
  useRoute: () => ({ query: state.query, fullPath: '/groups/g1/p/p1' }),
  RouterLink: { template: '<a><slot /></a>' },
}))
vi.mock('@/lib/config', () => ({
  appConfig: {
    base: '/',
    name: 'Pixelfed',
    domain: 'pixel.test',
    get guest() {
      return state.guest
    },
  },
  pageTitle: (title?: string | null) => title ?? 'Pixelfed',
}))
vi.mock('@/components/Avatar.vue', () => ({ default: { template: '<span />' } }))
vi.mock('@/lib/auth', () => ({ loginUrl: (path?: string) => `/login?next=${path ?? ''}` }))
vi.mock('@/composables/useDebounced', () => ({ useDebounced: <T>(source: T) => source }))
vi.mock('@/composables/useInfiniteScroll', () => ({ useInfiniteScroll: () => {} }))
vi.mock('@/composables/useLayout', async () => {
  const { ref } = await import('vue')
  return { useLayout: () => ({ active: ref('rail'), isCompact: ref(false) }) }
})
vi.mock('@/composables/useGroupsPrefs', async () => {
  const { ref } = await import('vue')
  return { useGroupsPrefs: () => ({ start: ref('feed') }) }
})
vi.mock('@/composables/useGroupAdmin', async () => {
  const { computed, ref } = await import('vue')
  return {
    useGroupActivity: () => ({
      data: computed(() => ({ pages: [{ data: state.activity }] })),
      isPending: computed(() => state.activityPending),
      isError: computed(() => state.activityError),
      isFetchingNextPage: computed(() => state.activityFetching),
      hasNextPage: ref(false),
      fetchNextPage: () => {},
    }),
    useDeleteGroup: () => ({
      mutate: () => {},
      isPending: ref(false),
      isError: computed(() => !!state.deleteError),
      error: computed(() => state.deleteError),
    }),
    useGroupCounts: () => ({ data: computed(() => ({ notifications: state.bell, invites: 0 })) }),
  }
})
vi.mock('@/composables/useGroups', async () => {
  const { computed, ref } = await import('vue')
  const pages = (data: Record<string, unknown>[]) => ({ pages: [{ data }] })
  return {
    FEED_LAYOUTS: ['column', 'compact', 'cards', 'sidebar'],
    useGroupSearch: () => ({
      data: computed(() => state.search),
      isFetching: computed(() => state.searchFetching),
    }),
    useGroupsConfig: () => ({
      data: computed(() => ({ can_create: state.canCreate, federation: false })),
      isError: computed(() => state.configError),
      error: ref(null),
    }),
    useYourGroups: () => ({
      data: computed(() => pages(state.yours)),
      isSuccess: ref(true),
      isPending: ref(false),
    }),
    useMyGroups: () => ({
      data: computed(() => pages(state.mine)),
      isSuccess: ref(true),
      isPending: ref(false),
    }),
    useDiscoverGroups: () => ({ data: computed(() => pages([])) }),
    useGroupsFeed: () => ({
      data: computed(() => pages([])),
      isPending: ref(false),
      isError: ref(false),
      hasNextPage: ref(false),
      isFetchingNextPage: ref(false),
      fetchNextPage: () => {},
    }),
    useGroupsFeedLayout: () => ({ data: computed(() => ({ layout: 'column' })) }),
    useUpdateGroupsFeedLayout: () => ({ mutate: () => {} }),
    useGroup: () => ({ data: computed(() => state.group) }),
    useGroupPost: () => ({
      data: computed(() => state.post),
      isPending: computed(() => state.postPending),
      isError: computed(() => !!state.postError),
      isSuccess: computed(() => !!state.post),
      error: computed(() => state.postError),
    }),
    useGroupComments: () => ({
      data: computed(() => pages(state.comments)),
      isPending: computed(() => state.commentsPending),
      isError: computed(() => state.commentsError),
      hasNextPage: computed(() => state.commentsNext),
      isFetchingNextPage: computed(() => state.commentsFetchingNext),
      fetchNextPage: () => {},
      refetch: () => Promise.resolve(),
    }),
    useFreshGroupComments: () => ({ data: ref({ pages: [] }) }),
    useLinkedGroupThread: () => ({
      data: computed(() => pages(state.thread.root ? [state.thread.root] : [])),
      isPending: computed(() => state.thread.pending),
      isError: computed(() => state.thread.error),
      isSuccess: computed(() => !state.thread.pending && !state.thread.error),
    }),
  }
})

const t = i18n.global.t
const flat = (html: string) =>
  html
    .replace(/<[^>]*>/g, ' ')
    .replace(/\s+/g, ' ')
    .trim()
const shown = (n: number) => (n === 1234 ? '1,234' : String(n))
const pluralCases = [0, 1, 2, 1234]

const stubs = {
  AppIcon: { props: ['name'], template: '<i :data-icon="name" />' },
  Avatar: { template: '<span />' },
  GroupAvatar: { template: '<span />' },
  CountBadge: { template: '<span />' },
  RouterLink: { template: '<a><slot /></a>' },
  GroupResultRow: { template: '<div data-row />' },
  GroupUnavailable: { props: ['title'], template: '<div data-unavailable>{{ title }}</div>' },
  GroupPostCard: { template: '<div data-post-card />' },
  GroupCommentItem: { template: '<div data-comment-item />' },
  GroupCommentComposer: { template: '<div data-composer />' },
  GroupDiscover: true,
  GroupFeedLayoutPicker: true,
  GroupFeedSidebar: true,
  GroupInvitesList: true,
  GroupNotificationsList: true,
  GroupRemoteJoinModal: true,
  GroupYoursList: true,
  GroupPostList: { props: ['empty'], template: '<p data-empty>{{ empty }}</p>' },
  DropdownMenu: {
    props: ['label'],
    template:
      '<div data-menu :data-label="label"><slot name="trigger" :toggle="() => {}" :expanded="false" /><slot /></div>',
  },
  DropdownItem: { props: ['sub'], template: '<div data-item :data-sub="sub"><slot /></div>' },
}
const render = (component: object, props: Record<string, unknown> = {}) =>
  mount(component, { props, global: { plugins: [i18n], stubs } })

beforeEach(() => {
  state.guest = false
  state.query = {}
  state.activity = []
  state.activityPending = false
  state.activityError = false
  state.activityFetching = false
  state.search = { remote: null, groups: [] }
  state.searchFetching = false
  state.deleteError = null
  state.post = undefined
  state.postPending = false
  state.postError = null
  state.group = undefined
  state.comments = []
  state.commentsPending = false
  state.commentsError = false
  state.commentsNext = false
  state.commentsFetchingNext = false
  state.thread = { root: null, pending: false, error: false }
  state.mine = []
  state.yours = []
  state.canCreate = true
  state.configError = false
  state.bell = 0
})

const A = 'ada@example.social'
const B = 'bob@example.social'
const entry = (type: string, patch: Record<string, unknown> = {}, target = true) => ({
  id: type,
  type,
  account: { acct: A, username: 'ada', avatar: '' },
  target: target ? { acct: B } : null,
  created_at: '2024-01-01T00:00:00Z',
  ...patch,
})

describe('settings activity', () => {
  const lines = () => {
    const wrapper = render(SettingsActivity, { group: { id: 'g1' } })
    return wrapper.findAll('li').map((li) => flat(li.find('span.wrap-anywhere').html()))
  }
  it('keeps the intro, empty, failure and loading texts', () => {
    expect(flat(render(SettingsActivity, { group: { id: 'g1' } }).html())).toBe(
      'Joins, moderation and settings changes. Only admins can see this. No activity yet.',
    )
    state.activityError = true
    expect(flat(render(SettingsActivity, { group: { id: 'g1' } }).text())).toContain('Activity did not load.')
    state.activityError = false
    state.activityFetching = true
    state.activity = [entry('group:left', {}, false)]
    expect(render(SettingsActivity, { group: { id: 'g1' } }).text()).toContain('Loading more')
  })
  const cases: [string, Record<string, unknown>, boolean, string][] = [
    ['group:created', {}, false, `${A} created the group`],
    ['group:joined', {}, false, `${A} joined`],
    ['group:invite:accepted', {}, true, `${A} joined from an invite by ${B}`],
    ['group:left', {}, false, `${A} left`],
    ['group:join:approved', {}, true, `${A} approved a request from ${B}`],
    ['group:join:rejected', {}, true, `${A} declined a request from ${B}`],
    ['group:join:declined', {}, false, `${A} was declined automatically because their server can't keep posts private`],
    ['group:member:removed', {}, true, `${A} removed ${B}`],
    ['group:block:user', {}, true, `${A} blocked ${B}`],
    ['group:unblock:user', {}, true, `${A} unblocked ${B}`],
    ['group:member-limits:updated', {}, true, `${A} changed what ${B} can do`],
    ['group:report:create', {}, true, `${A} reported content by ${B}`],
    ['group:status:deleted', {}, true, `${A} deleted a post by ${B}`],
    ['group:comment:deleted', {}, true, `${A} deleted a comment by ${B}`],
    ['group:status:pinned', {}, true, `${A} pinned a post by ${B}`],
    ['group:status:unpinned', {}, true, `${A} unpinned a post by ${B}`],
    ['group:status:locked', {}, true, `${A} turned off comments on a post by ${B}`],
    ['group:status:unlocked', {}, true, `${A} turned comments back on for a post by ${B}`],
    ['group:member:role', { role: 'admin' }, true, `${A} made ${B} an admin`],
    ['group:member:role', { role: 'moderator' }, true, `${A} made ${B} a moderator`],
    ['group:member:role', {}, true, `${A} made ${B} a regular member`],
    ['group:report:resolved', { action: 'dismiss' }, true, `${A} dismissed a report about ${B}`],
    ['group:report:resolved', { action: 'delete' }, true, `${A} removed reported content by ${B}`],
    ['group:report:resolved', { action: 'sensitive' }, true, `${A} marked as sensitive a post by ${B}`],
    ['group:report:resolved', { action: 'other' }, true, `${A} resolved a report about ${B}`],
    [
      'group:settings:updated',
      { changed: ['name', 'discoverable', 'header', 'interactions'] },
      false,
      `${A} updated the name, discovery setting, cover, non-member replies setting`,
    ],
    ['group:settings:updated', { changed: ['custom'] }, false, `${A} updated the custom`],
    ['group:settings:updated', { changed: [] }, false, `${A} updated the group settings`],
    ['group:something:new-thing', {}, true, `${A} something new thing ${B}`],
  ]
  it.each(cases)('words %s like the old verb and suffix', (type, patch, withTarget, expected) => {
    state.activity = [entry(type, patch, withTarget)]
    expect(lines()).toEqual([expected])
  })
  it('names every setting like the old table', () => {
    const old: Record<string, string> = {
      name: 'name',
      description: 'description',
      category: 'category',
      discoverable: 'discovery setting',
      sensitive: 'content warning',
      membership: 'membership',
      visibility: 'visibility',
      members: 'member list setting',
      media: 'photo layout',
      avatar: 'photo',
      header: 'cover',
      posting: 'posting setting',
      pinned: 'pinned post layout',
      interactions: 'non-member replies setting',
      federation: 'sharing setting',
      handle: 'handle',
    }
    for (const [key, name] of Object.entries(old)) {
      expect(activityParts({ type: 'group:settings:updated', changed: [key] } as never).settings).toBe(name)
    }
  })
})

describe('group search', () => {
  const input = (wrapper: ReturnType<typeof render>) => wrapper.find('input[data-group-search]')
  it('matches the old field text', () => {
    const plain = render(GroupSearch, { modelValue: '' })
    expect(plain.find('.sr-only').text()).toBe('Search groups')
    expect(input(plain).attributes('placeholder')).toBe('Search groups')
    const federated = render(GroupSearch, { modelValue: '', federation: true })
    expect(input(federated).attributes('placeholder')).toBe('Search groups, or paste a handle or link')
    const join = federated.find('[data-group-remote-join-open]')
    expect(join.attributes('aria-label')).toBe('Join a group on another server')
    expect(join.text()).toBe('Join from another server')
    const typed = render(GroupSearch, { modelValue: 'x' })
    expect(typed.find('button[aria-label]').attributes('aria-label')).toBe('Clear search')
  })
  it('matches the old status texts', () => {
    state.searchFetching = true
    expect(render(GroupSearch, { modelValue: 'dark' }).find('[data-group-search-results]').text()).toBe('Searching')
    state.searchFetching = false
    expect(flat(render(GroupSearch, { modelValue: 'dark' }).find('[data-group-search-results]').text())).toBe(
      'No groups match that search.',
    )
    const missing = render(GroupSearch, { modelValue: 'lemmy@lemmy.world' })
    expect(missing.find('[data-group-search-missing]').text()).toBe(
      'We could not find a group at lemmy@lemmy.world. Check the handle, or try a link to the group.',
    )
  })
  it('matches the old section headings', () => {
    state.search = { remote: { id: 'r', remote: true }, groups: [{ id: 'g1' }] }
    const both = render(GroupSearch, { modelValue: 'dark' })
    expect(both.findAll('h2').map((h) => h.text())).toEqual(['On another server', 'More on pixel.test'])
    state.search = { remote: { id: 'r', remote: false }, groups: [] }
    expect(render(GroupSearch, { modelValue: 'dark' }).find('h2').text()).toBe('On pixel.test')
    state.search = { remote: null, groups: [{ id: 'g1' }] }
    expect(render(GroupSearch, { modelValue: 'dark' }).find('h2').text()).toBe('On pixel.test')
  })
  it('wraps the example handle in the hint without the old stray space', () => {
    const hint = render(GroupSearch, { modelValue: 'dark', federation: true }).find('[data-group-search-hint]')
    expect(hint.text()).toBe(
      'Looking for a group on Lemmy, PieFed, Smithereen, Friendica or another Pixelfed server? Search for its handle, like !fediverse@lemmy.world, or paste a link to it.',
    )
    expect(hint.find('strong').text()).toBe('!fediverse@lemmy.world')
    expect(render(GroupSearch, { modelValue: 'dark' }).find('[data-group-search-hint]').exists()).toBe(false)
  })
})

describe('delete settings', () => {
  const group = (member_count: number) => ({ id: 'g1', name: 'Darkroom', member_count })
  it.each([
    [1, '1 member'],
    [2, '2 members'],
    [1234, '1,234 members'],
  ])('warns about %i members like the old sentence', (count, phrase) => {
    const wrapper = render(SettingsDelete, { group: group(count) })
    expect(flat(wrapper.find('form').html())).toBe(
      `This cannot be undone Darkroom and everything in it will be removed for all ${phrase}. Pending invites and requests are cancelled. Type Darkroom to confirm Delete group`,
    )
    expect(wrapper.find('label strong').text()).toBe('Darkroom')
  })
  it('shows the old failure fallback', () => {
    state.deleteError = 'x'
    expect(
      render(SettingsDelete, { group: group(2) })
        .find('[role="alert"]')
        .text(),
    ).toBe('The group was not deleted.')
  })
})

describe('group post page', () => {
  const post = (patch: Record<string, unknown> = {}) => ({
    id: 'p1',
    account: { id: 'u1' },
    comments_disabled: false,
    reply_count: 0,
    group: { name: 'Darkroom', avatar: null },
    ...patch,
  })
  const grp = (patch: Record<string, unknown> = {}) => ({
    name: 'Darkroom',
    avatar: null,
    open_interactions: false,
    signed_in_only: false,
    self: { is_member: true, can_comment: true },
    ...patch,
  })
  const page = () => render(GroupPostPage, { id: 'g1', postId: 'p1' })
  const forbidden = { isAxiosError: true, response: { status: 403 } }
  it('shows the old loading label and fallback group name', () => {
    state.postPending = true
    expect(page().find('[aria-busy="true"]').attributes('aria-label')).toBe('Loading post')
    state.postPending = false
    state.post = post({ group: undefined })
    expect(page().find('a span.truncate').text()).toBe('Group')
  })
  it('shows the old forbidden and unavailable text', () => {
    state.postError = forbidden
    state.group = grp({ signed_in_only: true })
    state.guest = true
    let wrapper = page()
    expect(flat(wrapper.html())).toContain(
      'Log in to see this post The admins only share this group with people who are logged in. Log in',
    )
    state.guest = false
    wrapper = page()
    expect(flat(wrapper.html())).toContain(
      'This post is in a private group Join the group to see what members share. Go to the group',
    )
    state.postError = new Error('x')
    expect(page().find('[data-unavailable]').text()).toBe('This post is not available')
  })
  it('words the linked thread view', () => {
    state.query = { comment: '5' }
    state.group = grp()
    state.post = post({ reply_count: 1234 })
    state.thread = { root: { id: '5' }, pending: false, error: false }
    const open = (reply_count: number) => {
      state.post = post({ reply_count })
      return page()
    }
    expect(open(1234).find('h2').text()).toBe('Comment thread')
    expect(open(1234).find('[data-group-comment-view-all]').text()).toBe('View all 1,234 comments')
    expect(open(1).find('[data-group-comment-view-all]').text()).toBe('View all 1 comment')
    expect(open(0).find('[data-group-comment-view-all]').text()).toBe('View all comments')
    state.thread = { root: null, pending: false, error: false }
    expect(page().find('[data-group-comment-gone]').text()).toBe(
      "That comment was deleted, or you can't see it anymore. Here are the rest.",
    )
  })
  it('words the sort menu and list states', () => {
    state.post = post()
    state.group = grp()
    let wrapper = page()
    expect(wrapper.find('h2').text()).toBe('Comments')
    expect(wrapper.find('[data-menu]').attributes('data-label')).toBe('Sort comments')
    expect(wrapper.find('button[aria-haspopup]').attributes('aria-label')).toBe('Sort comments: Top comments')
    expect(wrapper.findAll('[data-item]').map((item) => [item.text(), item.attributes('data-sub')])).toEqual([
      ['Top comments', 'The most liked comments first'],
      ['Newest', 'The latest comments first'],
      ['Oldest', 'In the order they were posted'],
    ])
    expect(wrapper.text()).toContain('No comments yet. Be the first to say something.')
    state.group = grp({ self: { is_member: true, can_comment: false } })
    expect(page().text()).toContain('No comments yet.')
    expect(page().text()).not.toContain('Be the first')
    state.commentsError = true
    expect(page().text()).toContain('Comments did not load.')
    state.commentsError = false
    state.comments = [{ id: 'c1' }]
    state.commentsNext = true
    expect(page().text()).toContain('Show more comments')
    state.commentsFetchingNext = true
    wrapper = page()
    expect(wrapper.find('button.self-start').text()).toBe('Loading')
  })
  it('words the footer notices', () => {
    state.post = post({ comments_disabled: true })
    state.group = grp()
    expect(page().find('[data-group-comments-off-notice]').text()).toBe(
      'Comments are turned off. Existing comments stay.',
    )
    state.post = post()
    state.group = grp({ self: null, open_interactions: true })
    expect(flat(page().find('p.text-small').html())).toBe('Log in to comment.')
    state.group = grp({ self: null })
    expect(flat(page().find('p.text-small').html())).toBe('Log in and join the group to comment.')
    expect(page().find('p.text-small a').text()).toBe('Log in')
    state.group = grp({ self: { is_member: false, can_comment: false } })
    const join = page().find('p.text-small')
    expect(flat(join.html())).toBe('Join the group to comment.')
    expect(join.find('a').text()).toBe('Join the group')
  })
})

describe('groups index page', () => {
  const page = (props: Record<string, unknown> = { tab: 'feed' }) => render(GroupsIndex, props)
  const darkroom = { id: '5', name: 'Darkroom', avatar: null }
  const other = { id: '6', name: 'Lightroom', avatar: null }
  it('words the feed filter bar and empty states', () => {
    state.query = { group: '5' }
    state.mine = [darkroom, other]
    const filter = page().find('[data-group-feed-filter]')
    expect(flat(filter.html())).toBe('Only posts from Darkroom Open group Show all')
    expect(filter.find('strong').text()).toBe('Darkroom')
    expect(page().find('[data-empty]').text()).toBe('Nothing new in this group yet.')
    state.query = { group: '9' }
    expect(flat(page().find('[data-group-feed-filter]').html())).toContain('Only posts from one group')
    state.query = {}
    expect(page().find('[data-empty]').text()).toBe('Nothing new in your groups yet.')
    state.mine = []
    expect(flat(page().html())).toContain(
      'Posts from your groups show up here Join a group or two and catch up on everything in one place. Discover groups',
    )
  })
  it('words the header, tabs and links', () => {
    state.mine = [darkroom]
    state.yours = [darkroom]
    const wrapper = page()
    expect(wrapper.find('h1').text()).toBe('Groups')
    expect(wrapper.find('[data-groups-tabs]').attributes('aria-label')).toBe('Groups sections')
    expect(wrapper.findAll('[data-groups-tab]').map((tab) => tab.text())).toEqual([
      'Discover',
      'Your feed',
      'Your groups',
    ])
    expect(wrapper.find('[data-groups-settings-link]').attributes('aria-label')).toBe('Groups settings')
    expect(wrapper.find('[data-groups-bell]').attributes('aria-label')).toBe('Group notifications')
    expect(wrapper.find('section[aria-label]').attributes('aria-label')).toBe('Your groups')
    expect(wrapper.text()).toContain('Create group')
    state.bell = 3
    expect(page().find('[data-groups-bell]').attributes('aria-label')).toBe('Group notifications, 3 unread')
  })
  it('words the notifications header and the unavailable title', () => {
    const wrapper = page({ tab: 'notifications' })
    expect(wrapper.find('h1').text()).toBe('Notifications')
    expect(wrapper.find('[data-page-back]').attributes('aria-label')).toBe('Back to Groups')
    state.configError = true
    expect(page().find('[data-unavailable]').text()).toBe('Groups are not available on this server')
  })
})

describe('helper wording', () => {
  it('keeps the tab, membership and role labels', () => {
    expect(GROUP_TABS.map((tab) => t(tab.label))).toEqual(['Discussion', 'Media', 'Topics', 'Members', 'About'])
    expect(groupPhotoTypesText()).toBe('JPEG, PNG, GIF or WebP')
    expect(groupPhotoTypesText(t)).toBe('JPEG, PNG, GIF or WebP')
    expect((['public', 'local', 'private'] as const).map((m) => membershipLabel(m))).toEqual([
      'Public',
      'Server-only',
      'Private',
    ])
    expect((['public', 'local', 'private'] as const).map((m) => membershipHint(m, t))).toEqual([
      'Anyone can join',
      'Only people on this server can join',
      'Admins approve requests and only members see posts',
    ])
    expect((['founder', 'admin', 'moderator', 'member'] as const).map((r) => roleLabel(r))).toEqual([
      'Founder',
      'Admin',
      'Moderator',
      'Member',
    ])
    expect(roleLabel(null)).toBe('')
    expect((['founder', 'admin', 'moderator', 'member'] as const).map((r) => roleHint(r))).toEqual([
      'Started this group',
      'Manages members and settings',
      'Removes posts and helps keep things on topic',
      '',
    ])
  })
  it('keeps the report reasons', () => {
    expect(REPORT_REASONS.map((r) => [r.value, t(r.label), t(r.hint)])).toEqual([
      ['spam', 'Spam', 'Ads, scams or repetitive posts'],
      ['abusive', 'Harassment or abuse', 'Targets or insults someone'],
      ['sensitive', 'Sensitive content', 'Should have a content warning'],
      ['violence', 'Violence', 'Threats or graphic violence'],
      ['impersonation', 'Impersonation', 'Pretends to be someone else'],
      ['scam', 'Scam or fraud', 'Tries to trick people out of money or data'],
      ['copyright', 'Copyright', 'Uses someone else’s work without permission'],
      ['underage', 'Underage user', 'Posted by someone too young for this server'],
      ['terrorism', 'Terrorism or extremism', 'Promotes violent extremism'],
    ])
    expect(reportReasonLabel('other')).toBe('Other')
    expect(reportReasonLabel('scam')).toBe('Scam or fraud')
    expect(reportReasonLabel('mystery')).toBe('mystery')
  })
  it('keeps the notification sentences', () => {
    const actor = slotMark('actor')
    const group = slotMark('group')
    const text = (notification: Record<string, unknown>) =>
      notificationText(notification as never)
        .replaceAll(actor, 'Ada')
        .replaceAll(group, 'Darkroom')
    expect(text({ type: 'group:invite' })).toBe('Ada invited you to join Darkroom')
    expect(text({ type: 'group:join:request' })).toBe('Ada asked to join Darkroom')
    expect(text({ type: 'group:join:approved' })).toBe('Ada approved your request to join Darkroom')
    expect(text({ type: 'group:comment' })).toBe('Ada commented on your post in Darkroom')
    expect(text({ type: 'group:reply' })).toBe('Ada replied to your comment in Darkroom')
    expect(text({ type: 'group:role', role: 'admin' })).toBe('Ada made you an admin of Darkroom')
    expect(text({ type: 'group:role', role: 'moderator' })).toBe('Ada made you a moderator of Darkroom')
    expect(text({ type: 'group:mention' })).toBe('Ada mentioned Darkroom')
  })
  it('keeps the software list and photo labels', () => {
    const one = { name: 'Lemmy', version: '0.19' }
    const two = { name: 'PieFed', version: null }
    const three = { name: 'Mbin', version: '1.0' }
    expect(privateSoftwareText([])).toBe('')
    expect(privateSoftwareText([one] as never)).toBe('Lemmy 0.19 or newer')
    expect(privateSoftwareText([one, two] as never)).toBe('Lemmy 0.19 or newer and PieFed')
    expect(privateSoftwareText([one, two, three] as never)).toBe('Lemmy 0.19 or newer, PieFed and Mbin 1.0 or newer')
    expect(photoLabel(0, 1)).toBe('View photo')
    expect(photoLabel(1, 3)).toBe('View photo 2 of 3')
  })
  it('keeps the post preview fallbacks', () => {
    const media = (count: number) => Array.from({ length: count }, () => ({ url: 'u', preview_url: 'p' }))
    const preview = (patch: Record<string, unknown>) =>
      groupPostPreview({ content_text: '', media_attachments: [], title: null, link: null, ...patch } as never)
    expect(preview({}).headline).toBe('Post')
    expect(preview({ link: { domain: 'example.org' } }).headline).toBe('example.org')
    expect(preview({ media_attachments: media(1) }).headline).toBe('Photo')
    expect(preview({ media_attachments: media(3) }).headline).toBe('3 photos')
    expect(preview({ content_text: 'Hello\nworld', media_attachments: media(3) }).headline).toBe('Hello')
  })
  it('keeps the poll lengths, voters and messages', () => {
    expect(POLL_LENGTHS.map((item) => t(item.label, { count: item.count }, item.count))).toEqual([
      '1 hour',
      '6 hours',
      '12 hours',
      '1 day',
      '3 days',
      '7 days',
    ])
    expect(POLL_VOTERS.map((item) => [item.value, t(item.label), t(item.hint)])).toEqual([
      ['private', 'Private', 'Nobody sees who voted, just the counts.'],
      ['author', 'Only me', 'Only you see who voted for what.'],
      ['public', 'Public', 'Everyone in the group sees who voted for what.'],
    ])
    const draft = (options: string[]) => ({ options, multiple: false, expiresIn: 86400, voters: 'private' as const })
    expect(pollProblem(' ', draft(['a', 'b']))).toBe('Ask a question.')
    expect(pollProblem('Q', draft(['a', '']))).toBe('Fill in every answer or remove the empty one.')
    expect(pollProblem('Q', draft(['a']))).toBe('A poll needs 2 to 6 answers.')
    expect(pollProblem('Q', draft(['a', 'A']))).toBe('Each answer needs to be different.')
    expect(pollProblem('Q', draft(['a', 'b']))).toBe('')
  })
  it('words the time left like the old template literals', () => {
    const now = Date.parse('2024-01-01T00:00:00Z')
    const left = (seconds: number) =>
      pollTimeLeft({ expires_at: new Date(now + seconds * 1000).toISOString() } as never, now)
    expect(left(0)).toBe('')
    expect(left(10)).toBe('1 minute left')
    expect(left(45 * 60)).toBe('45 minutes left')
    expect(left(3600)).toBe('1 hour left')
    expect(left(5 * 3600)).toBe('5 hours left')
    expect(left(86400)).toBe('1 day left')
    expect(left(1234 * 86400)).toBe('1234 days left')
    expect(pollTimeLeft({ expires_at: null } as never, now)).toBe('')
  })
  it('keeps the search sorts, ranges and handle message', () => {
    expect(GROUP_SEARCH_SORTS.map((item) => t(item.label))).toEqual(['Best match', 'Newest'])
    expect(GROUP_SEARCH_RANGES.map((item) => t(item.label))).toEqual([
      'Any time',
      'Past week',
      'Past month',
      'Past year',
    ])
    expect(handleProblem('')).toBe('')
    expect(handleProblem('ok_name')).toBe('')
    expect(handleProblem('No')).toBe('Use 3 to 30 lowercase letters, numbers or underscores.')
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
  const cases: Record<string, Spec> = {
    'browse_page.topic_subtitle': noun('group', 'groups', {
      wrap: (s) => `${s} on pixel.test`,
      extra: { domain: 'pixel.test' },
    }),
    'group_polls.day_count': noun('day', 'days', { raw: true }),
    'group_polls.days_left': noun('day', 'days', { raw: true, wrap: (s) => `${s} left` }),
    'group_polls.hour_count': noun('hour', 'hours', { raw: true }),
    'group_polls.hours_left': noun('hour', 'hours', { raw: true, wrap: (s) => `${s} left` }),
    'group_polls.minutes_left': noun('minute', 'minutes', { raw: true, wrap: (s) => `${s} left` }),
    'group_search_result.comment_count': noun('comment', 'comments'),
    'group_search_result.like_count': noun('like', 'likes'),
    'group_similar_posts.heading': noun('similar post', 'similar posts', { wrap: (s) => `Already asked? ${s}` }),
    'group_topic_tiles.group_count': noun('group', 'groups'),
    'group_topics.post_count': noun('post', 'posts'),
    'group_yours_list.member_count': noun('member', 'members'),
    'post_page.view_all_count': noun('comment', 'comments', { wrap: (s) => `View all ${s}` }),
    'search_page.found_count': noun('post', 'posts', { wrap: (s) => `${s} found` }),
    'search_page.post_count': noun('post', 'posts'),
    'settings_delete.warning_text': noun('member', 'members', {
      wrap: (s) =>
        `Darkroom and everything in it will be removed for all ${s}. Pending invites and requests are cancelled.`,
      extra: { name: 'Darkroom' },
    }),
    'settings_members.request_count': noun('request', 'requests'),
    'settings_membership.pending_requests': noun('pending request', 'pending requests', {
      wrap: (s) => `${s} will be approved when you save.`,
    }),
    'settings_membership.remote_members': noun('member', 'members', {
      wrap: (s) => `${s} on other servers stay in the group but stop getting new posts.`,
    }),
    'settings_reports.report_count': noun('report', 'reports'),
  }
  const rows = Object.entries(cases).flatMap(([key, spec]) => pluralCases.map((n) => [key, n, spec] as const))
  it.each(rows)('%s renders %i like the old pluralize call', (key, n, spec) => {
    const shownCount = spec.raw ? String(n) : shown(n)
    const phrase = `${shownCount} ${n === 1 ? spec.one : spec.many}`
    const expected = spec.wrap ? spec.wrap(phrase) : phrase
    expect(t(group + key, { ...spec.extra, count: spec.raw ? n : shown(n) }, n)).toBe(expected)
  })
  it('lets the plural argument pick the form even when count is a formatted string', () => {
    expect(t(group + 'group_topics.post_count', { count: '1' }, 1)).toBe('1 post')
    expect(t(group + 'group_topics.post_count', { count: '1,234' }, 1234)).toBe('1,234 posts')
    expect(t(group + 'group_topics.post_count', { count: '0' }, 0)).toBe('0 posts')
  })
  it('covers every plural message of this batch', () => {
    const sections = new Set([
      'browse_page',
      'create_page',
      'group_handle',
      'group_limits_modal',
      'group_polls',
      'group_search',
      'group_search_helpers',
      'group_search_result',
      'group_similar_posts',
      'group_tabs',
      'group_topic_tiles',
      'group_topics',
      'group_unavailable',
      'group_yours_list',
      'helpers',
      'index_page',
      'lookup_page',
      'media_carousel',
      'media_layout_picker',
      'media_stack',
      'pinned_layout_picker',
      'post_page',
      'preferences_page',
      'search_page',
      'settings_activity',
      'settings_blocks',
      'settings_delete',
      'settings_general',
      'settings_limits',
      'settings_members',
      'settings_membership',
      'settings_page',
      'settings_reports',
      'show_page',
      'use_group_post_editor',
      'use_groups',
    ])
    const found = Object.entries(enUS.webui.groups as Record<string, Record<string, unknown>>)
      .filter(([name]) => sections.has(name))
      .flatMap(([name, entries]) =>
        Object.entries(entries)
          .filter(([, value]) => typeof value === 'string' && value.includes(' | '))
          .map(([key]) => `${name}.${key}`),
      )
    expect(new Set(Object.keys(cases))).toEqual(new Set(found))
    expect(Object.keys(cases)).toHaveLength(20)
  })
})
