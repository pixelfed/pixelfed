import { mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { ref } from 'vue'
import GroupCommentItem from '@/components/groups/GroupCommentItem.vue'
import GroupDiscussion from '@/components/groups/GroupDiscussion.vue'
import GroupDraftPreviewSheet from '@/components/groups/GroupDraftPreviewSheet.vue'
import GroupInvitesList from '@/components/groups/GroupInvitesList.vue'
import { i18n } from '@/i18n'
import enUS from '@/i18n/locales/en-US.json'
import type { GroupDraftIssue } from '@/types/groups'
import { fixLabel, issueMessage } from '@/utils/groupDraft'
import { applyFormat, markdownHelp } from '@/utils/markdown'

const state = vi.hoisted(() => ({
  user: null as Record<string, unknown> | null,
  fresh: [] as Record<string, unknown>[],
  earlier: 0,
  toasts: [] as Record<string, unknown>[],
  preview: null as Record<string, unknown> | null,
  previewError: false,
  invites: [] as Record<string, unknown>[],
}))

vi.mock('vue-router', () => ({
  useRouter: () => ({ push: () => {} }),
  RouterLink: { template: '<a><slot /></a>' },
}))
vi.mock('@/composables/useSession', async () => {
  const { computed } = await import('vue')
  return { useSession: () => ({ user: computed(() => state.user) }) }
})
vi.mock('@/composables/useToast', () => ({
  useToast: () => ({ show: (toast: Record<string, unknown>) => state.toasts.push(toast) }),
}))
vi.mock('@/composables/useTranslation', () => ({
  useTranslatable: () => ({ html: ref(null), text: ref(null) }),
}))
vi.mock('@/composables/useCommentFocus', () => ({
  useCommentFocus: () => ({
    dimmed: ref(false),
    focused: ref(false),
    earlier: () => state.earlier,
    showEarlier: () => {},
  }),
}))
vi.mock('@/composables/useGroups', async () => {
  const { computed } = await import('vue')
  const idle = { isPending: ref(false), isError: ref(false), hasNextPage: ref(false) }
  return {
    useDeleteGroupComment: () => ({ mutate: () => {}, isPending: ref(false), isError: ref(false), error: ref(null) }),
    useGroupCommentLike: () => ({ mutate: () => {} }),
    useGroupComments: () => ({
      ...idle,
      data: ref(undefined),
      isFetchingNextPage: ref(false),
      fetchNextPage: () => {},
    }),
    useFreshGroupReplies: () => ({
      data: computed(() => ({
        pages: [{ data: state.fresh }],
      })),
    }),
    useGroup: () => ({ data: ref({ name: 'Darkroom' }) }),
    useGroupDraftPreview: () => ({
      data: computed(() => state.preview ?? undefined),
      isPending: ref(false),
      isPlaceholderData: ref(false),
      isError: computed(() => state.previewError),
      refetch: () => {},
    }),
    useGroupPosts: () => ({
      ...idle,
      data: ref({ pages: [] }),
      isFetchingNextPage: ref(false),
      fetchNextPage: () => {},
    }),
    useGroupPinned: () => ({ data: ref([]) }),
    useGroupTopics: () => ({ data: ref([]) }),
  }
})
vi.mock('@/composables/useGroupAdmin', () => ({
  useGroupInvites: () => ({
    data: ref({ pages: [{ data: state.invites }] }),
    isPending: ref(false),
    isError: ref(false),
    hasNextPage: ref(false),
    isFetchingNextPage: ref(false),
    fetchNextPage: () => {},
  }),
  useGroupInviteAction: () => ({ mutate: () => {} }),
}))
vi.mock('@/composables/useInfiniteScroll', () => ({ useInfiniteScroll: () => {} }))
vi.mock('@/components/Avatar.vue', () => ({ default: { template: '<span />' } }))
vi.mock('@/components/groups/GroupCommentComposer.vue', () => ({ default: { template: '<div />' } }))
vi.mock('@/components/groups/GroupCommentEditor.vue', () => ({ default: { template: '<div />' } }))

const t = i18n.global.t
const flat = (html: string) =>
  html
    .replace(/<[^>]*>/g, ' ')
    .replace(/\s+/g, ' ')
    .trim()
const stubs = {
  AppIcon: { props: ['name'], template: '<i :data-icon="name" />' },
  Avatar: true,
  GroupAvatar: true,
  GroupCommentComposer: true,
  GroupCommentEditor: true,
  GroupCommentPhoto: true,
  GroupEditedLabel: true,
  GroupLikesModal: true,
  GroupReportModal: true,
  GroupAside: true,
  GroupComposer: true,
  GroupJoinButton: true,
  GroupPinnedPosts: true,
  TranslateLine: true,
  RouterLink: { template: '<a><slot /></a>' },
  EmojiText: { props: ['text'], template: '<span>{{ text }}</span>' },
  RichText: { props: ['text', 'moreLabel'], template: '<div :data-more="moreLabel">{{ text }}</div>' },
  DropdownMenu: {
    props: ['label', 'title'],
    template:
      '<div data-menu :data-label="label" :data-title="title"><slot name="trigger" :toggle="() => {}" :expanded="false" /><slot /></div>',
  },
  DropdownItem: { emits: ['select'], template: '<button @click="$emit(\'select\')"><slot /></button>' },
  ConfirmModal: {
    props: ['title', 'body', 'confirmLabel', 'pendingLabel'],
    template: '<div data-confirm>{{ title }}|{{ body }}|{{ confirmLabel }}|{{ pendingLabel }}</div>',
  },
  ModalShell: { props: ['label'], template: '<div :data-label="label"><slot /></div>' },
  IconButton: { props: ['label'], template: '<button :aria-label="label" />' },
  GroupPostList: { template: '<div data-list><slot name="empty" /></div>' },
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
const comment = (patch: Record<string, unknown> = {}) => ({
  id: 'c1',
  post_id: 'p1',
  in_reply_to_id: null,
  content_text: 'hello',
  content_html: '<p>hello</p>',
  created_at: '2024-01-01T00:00:00Z',
  favourites_count: 0,
  favourited: false,
  reply_count: 0,
  account: account(),
  ...patch,
})

beforeEach(() => {
  state.user = null
  state.fresh = []
  state.earlier = 0
  state.toasts = []
  state.preview = null
  state.previewError = false
  state.invites = []
})

const shown = (n: number) => (n === 1234 ? '1,234' : String(n))
const pluralCases = [0, 1, 2, 1234]

describe('comment item', () => {
  it.each(pluralCases)('shows the reply toggle for %i hidden replies like the old wording', (n) => {
    const wrapper = render(GroupCommentItem, { comment: comment({ reply_count: n }), groupId: 'g1' })
    const expected = n === 0 ? null : `View ${shown(n)} ${n === 1 ? 'reply' : 'replies'}`
    const toggle = wrapper.find('button[aria-expanded="false"]')
    expect(toggle.exists() ? toggle.text() : null).toBe(expected)
  })

  it.each([1, 2, 1234])('words the toggle as "more" once fresh replies exist (%i left)', (n) => {
    state.fresh = [comment({ id: 'c2', in_reply_to_id: 'c1' })]
    const wrapper = render(GroupCommentItem, { comment: comment({ reply_count: n + 1 }), groupId: 'g1' })
    expect(wrapper.find('button[aria-expanded="false"]').text()).toBe(
      `View ${shown(n)} ${n === 1 ? 'more reply' : 'more replies'}`,
    )
  })

  it.each([1, 2, 1234])('words the earlier replies row for %i like the old text', (n) => {
    state.earlier = n
    const wrapper = render(GroupCommentItem, { comment: comment({ reply_count: 5 }), groupId: 'g1', expand: true })
    expect(flat(wrapper.html())).toContain(`Show ${shown(n)} ${n === 1 ? 'earlier reply' : 'earlier replies'}`)
  })

  it.each(pluralCases.slice(1))('words the like labels for %i like the old text', (n) => {
    const noun = n === 1 ? 'like' : 'likes'
    const guest = render(GroupCommentItem, { comment: comment({ favourites_count: n }), groupId: 'g1' })
    expect(guest.find('.sr-only').text()).toBe(`${shown(n)} ${noun}`)
    state.user = { id: 'me' }
    const member = render(GroupCommentItem, { comment: comment({ favourites_count: n }), groupId: 'g1' })
    expect(member.find('[data-comment-likes]').attributes('aria-label')).toBe(`See who liked this, ${shown(n)} ${noun}`)
  })

  it('matches the pre-conversion menu and action text', () => {
    state.user = { id: 'me' }
    const wrapper = render(GroupCommentItem, {
      comment: comment({ account: account({ id: 'me' }) }),
      groupId: 'g1',
      canInteract: true,
    })
    const menu = wrapper.find('[data-menu]')
    expect(menu.attributes('data-label')).toBe('Comment options')
    expect(menu.attributes('data-title')).toBe('Comment by ada@example.social')
    expect(wrapper.find('button[aria-haspopup="menu"]').attributes('aria-label')).toBe('Comment options')
    expect(menu.findAll('button:not([aria-haspopup])').map((b) => b.text())).toEqual([
      'Copy link',
      'Edit comment',
      'Delete comment',
    ])
    expect(flat(wrapper.html())).toContain('Like Reply')
    expect(wrapper.find('[data-more]').attributes('data-more')).toBe('See more')
  })

  it('titles the report option for someone else and the origin link', () => {
    state.user = { id: 'me' }
    const wrapper = render(GroupCommentItem, {
      comment: comment({ origin: { domain: 'far.example', url: 'https://far.example/c' }, remote: true }),
      groupId: 'g1',
      canInteract: true,
    })
    expect(wrapper.findAll('[data-menu] button:not([aria-haspopup])').map((b) => b.text())).toEqual([
      'Copy link',
      'Report comment',
    ])
    expect(wrapper.find('[data-group-comment-origin]').attributes('title')).toBe('View on far.example')
  })

  it('keeps the sensitive warning with its Show and Hide buttons', async () => {
    const wrapper = render(GroupCommentItem, { comment: comment({ sensitive: true }), groupId: 'g1' })
    expect(flat(wrapper.html())).toContain('Sensitive content Show')
    await wrapper.find('button[aria-expanded="false"]').trigger('click')
    expect(flat(wrapper.html())).toContain('Sensitive content Hide')
  })

  it('shows the delete confirmation wording', async () => {
    state.user = { id: 'me' }
    const base = { groupId: 'g1', canInteract: true }
    const own = (patch: Record<string, unknown>) => comment({ account: account({ id: 'me' }), ...patch })
    const find = (wrapper: ReturnType<typeof render>) =>
      wrapper.findAll('[data-menu] button:not([aria-haspopup])').find((b) => b.text() === 'Delete comment')
    const plain = render(GroupCommentItem, { ...base, comment: own({}) })
    await find(plain)?.trigger('click')
    expect(plain.find('[data-confirm]').text()).toBe('Delete comment|This comment will be removed.|Delete|Deleting')
    const threaded = render(GroupCommentItem, { ...base, comment: own({ reply_count: 2 }) })
    await find(threaded)?.trigger('click')
    expect(threaded.find('[data-confirm]').text()).toBe(
      'Delete comment|This comment and its replies will be removed.|Delete|Deleting',
    )
  })

  it('toasts the old copy-link messages', async () => {
    state.user = { id: 'me' }
    const wrapper = render(GroupCommentItem, { comment: comment(), groupId: 'g1', canInteract: true })
    const copy = wrapper.findAll('[data-menu] button:not([aria-haspopup])')[0]
    Object.defineProperty(navigator, 'clipboard', { value: { writeText: () => Promise.resolve() }, configurable: true })
    await copy.trigger('click')
    await vi.waitFor(() => expect(state.toasts[0]).toMatchObject({ message: 'Link copied' }))
    Object.defineProperty(navigator, 'clipboard', {
      value: { writeText: () => Promise.reject(new Error('no')) },
      configurable: true,
    })
    await copy.trigger('click')
    await vi.waitFor(() => expect(state.toasts[1]).toMatchObject({ message: 'Link not copied. Try again.' }))
  })

  describe('badges', () => {
    const badges = (patch: Record<string, unknown>, props: Record<string, unknown> = {}) =>
      render(GroupCommentItem, { comment: comment(patch), groupId: 'g1', ...props })
        .findAll('span.inline-flex')
        .map((b) => [b.text(), b.find('i').attributes('data-icon')])

    it('marks the post author', () => {
      expect(badges({}, { postAuthorId: 'u1' })).toEqual([['Author', 'person-outline']])
    })
    it('marks staff roles with the shield icon', () => {
      expect(badges({ role: 'moderator' })).toEqual([['Moderator', 'shield-checkmark-outline']])
      expect(badges({ role: 'founder' }, { postAuthorId: 'u1' })).toEqual([
        ['Author', 'person-outline'],
        ['Founder', 'shield-checkmark-outline'],
      ])
    })
    it('skips plain members', () => {
      expect(badges({ role: 'member' })).toEqual([])
    })
  })
})

describe('draft preview sheet', () => {
  const issue = (patch: Partial<GroupDraftIssue>): GroupDraftIssue => ({
    kind: 'fence',
    level: 'warning',
    marker: null,
    text: '```',
    start: 0,
    end: 3,
    fix: null,
    ...patch,
  })
  const sheet = (props: Record<string, unknown> = {}) =>
    mount(GroupDraftPreviewSheet, {
      props: { groupId: 'g1', text: 'some **text', ...props },
      global: { plugins: [i18n], stubs },
    })
  const previewOf = (issues: GroupDraftIssue[], notified: string[] = []) => ({
    content_html: '<p>some text</p>',
    issues,
    tags: [],
    notified: notified.map((acct, i) => ({ id: String(i), username: acct, acct })),
  })

  it('matches the pre-conversion chrome and default buttons', () => {
    state.user = { username: 'ada' }
    state.preview = previewOf([])
    const wrapper = sheet()
    const text = flat(wrapper.html())
    expect(wrapper.attributes('data-label')).toBe('Preview')
    expect(wrapper.find('button[aria-label]').attributes('aria-label')).toBe('Close preview')
    expect(text).toContain('Preview How the group will look')
    expect(text).toContain('Formatting looks right')
    expect(text).toContain('Keep editing')
    expect(wrapper.find('[data-group-draft-submit]').text()).toBe('Post')
    expect(sheet({ kind: 'comment' }).text()).toContain('How the comment will look')
    expect(sheet({ busy: true }).find('[data-group-draft-submit]').text()).toBe('Posting')
  })

  it('shows the warning heading, issue rows and the "anyway" submit text', () => {
    state.preview = previewOf([
      issue({ kind: 'fence', fix: { start: 0, end: 0, text: '```' } }),
      issue({ kind: 'link', text: '[a](b', start: 5, end: 10, fix: { start: 10, end: 10, text: ')' } }),
    ])
    const wrapper = sheet({ submitLabel: 'Comment', busyLabel: 'Commenting' })
    const text = flat(wrapper.html())
    expect(text).toContain('2 things to check')
    expect(text).toContain('``` starts a code block that is never closed, so everything after it shows as code.')
    expect(text).toContain('[a] is missing its closing ), so it won’t become a link.')
    expect(wrapper.findAll('[data-issue-kind] button').map((b) => b.text())).toEqual([
      'Close it',
      'Show',
      'Add )',
      'Show',
    ])
    expect(wrapper.findAll('[data-issue-show]').map((b) => b.attributes('aria-label'))).toEqual([
      'Show ``` in the text',
      'Show [a] in the text',
    ])
    expect(wrapper.find('[data-group-draft-submit]').text()).toBe('Comment anyway')
    expect(
      sheet({ submitLabel: 'Comment', busy: true, busyLabel: 'Commenting' }).find('[data-group-draft-submit]').text(),
    ).toBe('Commenting')
  })

  it('shows the failed check wording with a lowercase action', () => {
    state.previewError = true
    const wrapper = sheet({ submitLabel: 'Reply' })
    expect(flat(wrapper.find('[data-group-draft-failed]').html())).toBe(
      'Couldn’t check this draft. You can still reply it. Try again',
    )
  })

  it('keeps the singular check heading', () => {
    state.preview = previewOf([issue({})])
    expect(flat(sheet().html())).toContain('1 thing to check')
  })

  it.each([
    [['ada'], '@ada will be notified.'],
    [['ada', 'bob'], '@ada and @bob will be notified.'],
    [['ada', 'bob', 'cy'], '@ada, @bob and 1 other will be notified.'],
    [['ada', 'bob', 'cy', 'di'], '@ada, @bob and 2 others will be notified.'],
    [
      ['ada', 'bob', ...Array.from({ length: 1234 }, (_, i) => `u${i}`)],
      '@ada, @bob and 1,234 others will be notified.',
    ],
  ])('words the notified line for %#', (names, expected) => {
    state.preview = previewOf([], names)
    expect(flat(sheet().html())).toContain(expected)
  })
})

describe('discussion', () => {
  const group = (patch: Record<string, unknown> = {}) => ({
    id: 'g1',
    acct: 'crew@far.example',
    open_interactions: false,
    media_layout: 'grid',
    remote: null,
    self: { is_member: false, requested: false, can_post: false, can_comment: false, can_moderate: false },
    ...patch,
  })
  const remote = (style: string, extra: Record<string, unknown> = {}) => ({
    host: 'far.example',
    style,
    software: 'Pixelfed',
    posting_restricted: false,
    ...extra,
  })
  const member = { is_member: true, requested: false, can_post: true, can_comment: true, can_moderate: false }

  it('matches the pre-conversion text for a local group', () => {
    const wrapper = render(GroupDiscussion, { group: group() })
    expect(wrapper.find('section').attributes('aria-label')).toBe('Discussion')
    const text = flat(wrapper.html())
    expect(text).toContain('Join to post, comment and like.')
    expect(text).toContain('No posts yet Check back soon.')
    expect(flat(render(GroupDiscussion, { group: group({ open_interactions: true }) }).html())).toContain(
      'Join to post. Anyone signed in can comment and like.',
    )
    expect(
      flat(render(GroupDiscussion, { group: group({ self: { ...group().self, requested: true } }) }).html()),
    ).toContain('Waiting for an admin to approve your request.')
  })

  it('shows the member empty state and the pause notices', () => {
    expect(flat(render(GroupDiscussion, { group: group({ self: member }) }).html())).toContain(
      'No posts yet Start the conversation with the first post.',
    )
    const paused = group({ self: { ...member, can_post: false } })
    expect(flat(render(GroupDiscussion, { group: paused }).html())).toContain(
      'Posting is paused for your account in this group.',
    )
    const restricted = group({
      self: { ...member, can_post: false },
      remote: remote('thread', { posting_restricted: true }),
    })
    expect(flat(render(GroupDiscussion, { group: restricted }).html())).toContain(
      'Only moderators can post in this group.',
    )
  })

  it('matches the pre-conversion remote notices', () => {
    const wrapper = render(GroupDiscussion, { group: group({ remote: remote('thread') }) })
    expect(wrapper.find('[data-group-remote-notice]').text()).toBe(
      'This group lives on far.example. Its admins and rules are there. Showing recent posts; join to see new ones as they arrive.',
    )
    const joined = render(GroupDiscussion, { group: group({ remote: remote('thread'), self: member }) })
    expect(joined.find('[data-group-remote-notice]').text()).toBe(
      'This group lives on far.example. Its admins and rules are there.',
    )
    const waiting = group({ remote: remote('thread'), self: { ...group().self, requested: true } })
    expect(flat(render(GroupDiscussion, { group: waiting }).html())).toContain('Waiting for far.example to confirm.')
  })

  it.each([
    ['wall', "Posts go on the group's wall on far.example. Comments load when you open a post."],
    ['thread', 'Posts go to far.example and follow its rules.'],
  ])('shows the %s hint', (style, expected) => {
    const wrapper = render(GroupDiscussion, { group: group({ remote: remote(style), self: member }) })
    expect(wrapper.find('[data-group-remote-hint]').text()).toBe(expected)
  })

  it('renders the boost hint with the handle slot as strong text', () => {
    const wrapper = render(GroupDiscussion, { group: group({ remote: remote('boost'), self: member }) })
    const hint = wrapper.find('[data-group-remote-hint]')
    expect(hint.text()).toBe('Posts mention @crew@far.example so the group shares them with its members.')
    expect(hint.find('strong').text()).toBe('@crew@far.example')
    expect(hint.find('strong').classes()).toEqual(['font-semibold', 'text-ink'])
  })
})

describe('invites list', () => {
  it('renders the invited-you message with account and time slots', () => {
    state.invites = [
      {
        id: 'i1',
        created_at: new Date().toISOString(),
        group: { id: 'g1', name: 'Darkroom', avatar: null, membership: 'public', member_count: 1234 },
        account: account({ acct: 'bob@example.social' }),
      },
    ]
    const wrapper = render(GroupInvitesList)
    expect(flat(wrapper.html())).toContain('Public · 1,234 members')
    const invited = wrapper.findAll('span.truncate').find((s) => s.find('strong').exists())
    expect(invited?.text()).toBe('bob@example.social invited you now')
    expect(invited?.find('strong').text()).toBe('bob@example.social')
  })
})

describe('plural messages', () => {
  const group = 'webui.groups.'
  const countText = (one: string, many: string, raw = false) => ({
    one,
    many,
    raw,
  })
  const members = countText('member', 'members')
  const cases: Record<string, ReturnType<typeof countText> & { wrap?: (s: string) => string }> = {
    'group_about.member_count': members,
    'group_aside.member_count': members,
    'group_card.member_count': members,
    'group_discover.member_count': members,
    'group_discover_row.member_count': members,
    'group_feed_sidebar.member_count': members,
    'group_header.member_count': members,
    'group_invites_list.member_count': members,
    'group_comment_item.like_count': countText('like', 'likes'),
    'group_composer.drop_photos': countText('photo', 'photos', true),
    'group_edit_history_modal.photo_count': countText('photo', 'photos'),
    'group_discover_row.posts_this_week': countText('post this week', 'posts this week'),
    'group_draft_preview_sheet.checks_title': countText('thing to check', 'things to check'),
    'group_comment_item.likes_label': {
      ...countText('like', 'likes'),
      wrap: (s) => `See who liked this, ${s}`,
    },
    'group_comment_item.show_earlier': { ...countText('earlier reply', 'earlier replies'), wrap: (s) => `Show ${s}` },
    'group_comment_item.view_more_replies': { ...countText('more reply', 'more replies'), wrap: (s) => `View ${s}` },
    'group_comment_item.view_replies': { ...countText('reply', 'replies'), wrap: (s) => `View ${s}` },
    'group_feed_comments.view_more_count': { ...countText('more comment', 'more comments'), wrap: (s) => `View ${s}` },
    'group_invite_modal.sent': {
      ...countText('invite', 'invites'),
      wrap: (s) => `Sent ${s}. They will see it in their group invites.`,
    },
  }
  const rows = Object.entries(cases).flatMap(([key, spec]) => pluralCases.map((n) => [key, n, spec] as const))

  it.each(rows)('%s renders %i like the old pluralize call', (key, n, spec) => {
    const shownCount = spec.raw ? String(n) : shown(n)
    const phrase = `${shownCount} ${n === 1 ? spec.one : spec.many}`
    const expected = spec.wrap ? spec.wrap(phrase) : phrase
    expect(t(group + key, { count: spec.raw ? n : shown(n) }, n)).toBe(expected)
  })

  const others = [
    [
      'group_aside.members_others',
      (c: string, n: number) => `ada, bob and ${c} ${n === 1 ? 'other' : 'others'} you follow are members`,
    ],
    [
      'group_draft_preview_sheet.notified_many',
      (c: string, n: number) => `@ada, @bob and ${c} ${n === 1 ? 'other' : 'others'} will be notified.`,
    ],
  ] as const

  it.each(others.flatMap(([key, make]) => pluralCases.map((n) => [key, n, make] as const)))(
    '%s renders %i like the old wording',
    (key, n, make) => {
      const first = key.includes('notified') ? '@ada' : 'ada'
      const second = key.includes('notified') ? '@bob' : 'bob'
      expect(t(group + key, { first, second, count: shown(n) }, n)).toBe(make(shown(n), n))
    },
  )

  it('lets the plural argument pick the form even when count is a formatted string', () => {
    expect(t(group + 'group_card.member_count', { count: '1' }, 1)).toBe('1 member')
    expect(t(group + 'group_card.member_count', { count: '1,234' }, 1234)).toBe('1,234 members')
    expect(t(group + 'group_card.member_count', { count: '0' }, 0)).toBe('0 members')
  })

  it('covers every plural message in this area', () => {
    const sections = Object.entries(enUS.webui.groups as Record<string, Record<string, unknown>>)
    const areaSections = new Set([
      'group_about',
      'group_aside',
      'group_card',
      'group_comment_item',
      'group_composer',
      'group_discover',
      'group_discover_row',
      'group_draft_preview_sheet',
      'group_edit_history_modal',
      'group_feed_comments',
      'group_feed_sidebar',
      'group_header',
      'group_invite_modal',
      'group_invites_list',
    ])
    const found = sections
      .filter(([name]) => areaSections.has(name))
      .flatMap(([name, entries]) =>
        Object.entries(entries)
          .filter(([, value]) => typeof value === 'string' && value.includes(' | '))
          .map(([key]) => `${name}.${key}`),
      )
    const covered = [...Object.keys(cases), ...others.map(([key]) => key)]
    const batch = found.filter((key) => !key.startsWith('group_draft.'))
    expect(new Set(covered)).toEqual(new Set(batch))
    expect(new Set(covered).size).toBe(21)
  })
})

describe('draft helpers', () => {
  const make = (kind: GroupDraftIssue['kind'], marker: string | null = null): GroupDraftIssue => ({
    kind,
    level: 'warning',
    marker,
    text: '',
    start: 0,
    end: 0,
    fix: null,
  })

  it.each([
    [make('unpaired', '**'), 'post', 'has no closing **, so it shows as typed.'],
    [make('unpaired', '`'), 'post', 'has no closing backtick, so it shows as typed.'],
    [make('fence'), 'post', 'starts a code block that is never closed, so everything after it shows as code.'],
    [make('link'), 'post', 'is missing its closing ), so it won’t become a link.'],
    [make('link_space'), 'post', 'has a space between ] and (, so it won’t become a link.'],
    [make('list', '*'), 'post', 'needs a space after * to be a list item.'],
    [make('list'), 'post', 'needs a space after - to be a list item.'],
    [make('heading', '##'), 'post', 'needs a space after ## to be a heading.'],
    [make('heading'), 'post', 'needs a space after # to be a heading.'],
    [make('image'), 'post', 'won’t show. Images in text are left out, so add photos instead.'],
    [make('image'), 'comment', 'won’t show. Images in text are left out, so add a photo instead.'],
    [make('mention'), 'post', 'wasn’t found. It won’t link or notify anyone.'],
    [make('remote_mention'), 'post', 'isn’t known on this server yet, so it won’t link.'],
    [make('group'), 'post', 'isn’t a group here, so it won’t link.'],
    [make('remote_group'), 'post', 'will be looked up after you post.'],
  ] as const)('issueMessage %#', (issue, kind, expected) => {
    expect(issueMessage(issue, kind, t)).toBe(expected)
    expect(issueMessage(issue, kind)).toBe(expected)
  })

  it.each([
    ['link', 'Add )'],
    ['link_space', 'Remove space'],
    ['fence', 'Close it'],
    ['list', 'Add space'],
    ['heading', 'Add space'],
    ['unpaired', 'Add space'],
  ] as const)('fixLabel for %s', (kind, expected) => {
    expect(fixLabel(make(kind), t)).toBe(expected)
    expect(fixLabel(make(kind))).toBe(expected)
  })
})

describe('markdown helpers', () => {
  it('keeps the help rows from the old table', () => {
    const expected = [
      { source: '**bold**', result: 'bold', mark: 'strong' },
      { source: '_italics_', result: 'italics', mark: 'em' },
      { source: '~~strike~~', result: 'Strikethrough' },
      { source: '- item', result: 'List' },
      { source: '1. item', result: 'Numbered list' },
      { source: '> quote', result: 'Quote' },
      { source: '`code`', result: 'code', mark: 'code' },
      { source: '```', result: 'Code block, on its own lines' },
      { source: '[text](https://…)', result: 'Link' },
      { source: '## Heading', result: 'Heading' },
    ]
    expect(markdownHelp(t)).toEqual(expected)
    expect(markdownHelp()).toEqual(expected)
  })

  it.each([
    ['bold', '', 0, 0, { value: '**bold text**', start: 2, end: 11 }],
    ['italic', '', 0, 0, { value: '_italic text_', start: 1, end: 12 }],
    ['bold', 'ab cd', 3, 3, { value: 'ab **bold text**cd', start: 5, end: 14 }],
    ['bold', 'word', 0, 4, { value: '**word**', start: 2, end: 6 }],
    ['code', 'x', 1, 1, { value: 'x`code`', start: 2, end: 6 }],
    ['link', '', 0, 0, { value: '[link text](https://)', start: 12, end: 20 }],
    ['link', 'see', 0, 3, { value: '[see](https://)', start: 6, end: 14 }],
    ['link', 'https://a.example', 0, 17, { value: '[link text](https://a.example)', start: 1, end: 10 }],
  ] as const)('applyFormat %s keeps the old placeholder: %j', (kind, value, start, end, expected) => {
    expect(applyFormat(kind, value, start, end, t)).toEqual(expected)
    expect(applyFormat(kind, value, start, end)).toEqual(expected)
  })
})
