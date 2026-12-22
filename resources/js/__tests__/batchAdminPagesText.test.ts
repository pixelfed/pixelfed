import { flushPromises, mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import { defineComponent, h, ref } from 'vue'
import { I18nT } from 'vue-i18n'
import IpData from '@/pages/admin/ip-data.vue'
import Pages from '@/pages/admin/pages.vue'
import { i18n } from '@/i18n'
import enUS from '@/i18n/locales/en-US.json'
import { appConfig } from '@/lib/config'
import { getErrorMessage } from '@/lib/http'
import { SENSITIVE_LABELS, sensitiveLabelText } from '@/utils/sensitiveProfile'
import { formatBytes, formatCount, formatDate, timeAgo } from '@/utils/format'
import { formatSpan, reportActionCopy } from '@/utils/admin'
import type { AdminSitePage, IpDataPage, IpDataset } from '@/types/admin'

const state = vi.hoisted(() => ({
  query: {} as Record<string, unknown>,
  pages: [] as unknown[],
  ip: null as unknown,
}))

vi.mock('vue-router', () => ({
  useRoute: () => ({ query: state.query }),
  useRouter: () => ({ replace: () => {} }),
  onBeforeRouteLeave: () => {},
  RouterLink: { props: ['to'], template: '<a><slot /></a>' },
}))
vi.mock('@/components/admin/RichTextEditor.vue', () => ({
  default: {
    props: ['label', 'placeholder', 'modelValue', 'minHeight'],
    template: '<div class="editor" :data-label="label" :data-placeholder="placeholder" />',
  },
}))
vi.mock('@/composables/useAdmin', () => ({ useAdminSession: () => ({ can: () => true }) }))
vi.mock('@/composables/useAdminServer', () => ({
  useSitePages: () => ({
    data: ref({ data: state.pages }),
    isError: ref(false),
    error: ref(null),
    refetch: () => {},
  }),
  useSaveSitePage: () => ({ isPending: ref(false), mutate: () => {} }),
  useResetSitePage: () => ({ isPending: ref(false), mutate: () => {} }),
}))
vi.mock('@/composables/useAdminTools', () => ({
  useIpData: () => ({
    data: ref(state.ip),
    isError: ref(false),
    error: ref(null),
    refetch: () => {},
  }),
  useCancelIpImport: () => ({ mutate: () => {} }),
}))
vi.mock('@/api/admin', () => ({ lookupIp: () => Promise.resolve(null), uploadIpChunk: () => Promise.resolve({}) }))

const t = i18n.global.t
const flat = (html: string) =>
  html
    .replace(/<[^>]*>/g, ' ')
    .replace(/&nbsp;/g, ' ')
    .replace(/\s+/g, ' ')
    .trim()
const stubs = {
  AppIcon: true,
  ConfirmModal: { props: ['title', 'body'], template: '<div class="confirm">{{ title }} {{ body }}</div>' },
}
const render = (component: object, props: Record<string, unknown> = {}) =>
  mount(component, { props, global: { plugins: [i18n], stubs } })

const sitePage = (patch: Partial<AdminSitePage> = {}): AdminSitePage => ({
  key: 'terms',
  path: '/site/terms',
  url: 'https://example.social/site/terms',
  default_title: 'Terms of Use',
  title: 'Terms of Use',
  content: '<p>Hello</p>',
  status: 'custom',
  has_default: true,
  updated_at: '2020-01-01T00:00:00Z',
  ...patch,
})

describe('site pages page', () => {
  it('matches the pre-conversion text for headings, statuses and the about note', () => {
    state.query = {}
    state.pages = [
      sitePage(),
      sitePage({ key: 'privacy', path: '/site/privacy', title: 'Privacy', status: 'off' }),
      sitePage({ key: 'community-guidelines', path: '/site/about', title: 'About', status: 'default' }),
      sitePage({ key: 'legal-notice', path: '/site/kb', title: 'Help', status: 'none', has_default: false }),
    ]
    const wrapper = render(Pages)
    expect(wrapper.find('h1').text()).toBe('Pages')
    expect(wrapper.find('h1 + p').text()).toBe(`Legal and help pages on ${appConfig.domain}`)
    expect(wrapper.find('ul').attributes('aria-label')).toBe('Pages')
    expect(wrapper.findAll('ul li button').map((b) => b.findAll('span')[2].text())).toEqual([
      'Live',
      'Off',
      'Pixelfed default',
      'Not set up',
    ])
    expect(wrapper.find('p.text-small').text().replace(/\s+/g, ' ')).toBe(
      'The About page uses the description in Settings .',
    )
    expect(wrapper.find('article').attributes('aria-label')).toBe('Editor')
    expect(wrapper.find('label.sr-only').text()).toBe('Page title')
    expect(wrapper.find('.editor').attributes('data-placeholder')).toBe('Write the page here')
    expect(flat(wrapper.find('article').html())).toContain('View page')
  })

  it.each([
    ['terms', `Live, saved ${timeAgo('2020-01-01T00:00:00Z')}`, ['Use the default', 'Turn off', 'Update']],
    [
      'privacy',
      `Off, saved ${timeAgo('2020-01-01T00:00:00Z')}. People see the Pixelfed default.`,
      ['Use the default', 'Publish'],
    ],
    ['community-guidelines', 'Showing the Pixelfed default. Publish to use your own text.', ['Publish']],
    ['legal-notice', 'Not published. The link only shows once you publish.', ['Publish']],
  ])('matches the pre-conversion saved line and actions for %s', async (key, line, buttons) => {
    state.query = { page: key }
    state.pages = [
      sitePage(),
      sitePage({ key: 'privacy', title: 'Privacy', status: 'off' }),
      sitePage({ key: 'community-guidelines', title: 'About', status: 'default' }),
      sitePage({ key: 'legal-notice', title: 'Help', status: 'none', has_default: false }),
    ]
    const wrapper = render(Pages)
    await flushPromises()
    expect(wrapper.find('article span.min-w-0').text()).toBe(line)
    expect(wrapper.findAll('article button').map((b) => b.text())).toEqual(buttons)
  })

  it('words the off state without a default as nothing', async () => {
    state.query = { page: 'legal-notice' }
    state.pages = [sitePage({ key: 'legal-notice', title: 'Help', status: 'off', has_default: false })]
    const wrapper = render(Pages)
    await flushPromises()
    const line = wrapper.find('article span.min-w-0').text()
    expect(line).toBe(`Off, saved ${timeAgo('2020-01-01T00:00:00Z')}. People see nothing.`)
  })
})

const dataset = (patch: Partial<IpDataset> = {}): IpDataset => ({
  id: '1',
  type: 'country',
  label: 'Country',
  status: 'active',
  source_name: 'countries.csv',
  source_size: 10,
  progress: 100,
  rows_imported: null,
  rows_estimated: null,
  networks_v4: 1000,
  networks_v6: 234,
  entities: null,
  error: null,
  duration: null,
  started_at: null,
  finished_at: null,
  activated_at: '2024-03-05T10:00:00Z',
  created_at: null,
  ...patch,
})

describe('ip data page', () => {
  const page = (patch: Partial<IpDataPage> = {}): IpDataPage => ({
    datasets: [
      { type: 'country', active: dataset(), running: null },
      {
        type: 'asn',
        active: null,
        running: dataset({
          id: '2',
          type: 'asn',
          label: 'Network',
          status: 'importing',
          progress: 40,
          source_name: 'asn.csv',
        }),
      },
    ],
    available: false,
    history: [],
    top_networks: [{ value: 64500, label: 'Example', total: 1234, removed: 1234 }],
    chunk_size: 1000,
    chunk_min: 100,
    max_upload: 5 * 1024 * 1024,
    zip: true,
    columns: 'network,country',
    attribution: 'https://iplocate.io',
    ...patch,
  })

  it('matches the pre-conversion text for cards, upload, lookup and lists', () => {
    state.ip = page()
    const wrapper = render(IpData)
    const text = flat(wrapper.html())
    expect(wrapper.find('h1').text()).toBe('IP data')
    expect(text).toContain('The country and network data behind signup protection')
    expect(wrapper.findAll('section[aria-label]').map((s) => s.attributes('aria-label'))).toEqual([
      'Countries',
      'Networks',
    ])
    expect(text).toContain(`1,234 networks countries.csv · in use since ${formatDate('2024-03-05T10:00:00Z')}`)
    expect(text).toContain('Not loaded Upload a file to start using it. Importing asn.csv 40% Cancel import')
    expect(wrapper.find('button[aria-label]').attributes('aria-label')).toBe('Cancel the networks import')
    expect(text).toContain(
      'Upload new data Use the free country or network CSV from iplocate.io . The new data replaces the old one ' +
        'when the import finishes, and signups keep working during it.',
    )
    expect(text).toContain(
      `Drop a file or choose one .csv or .csv.zip, up to ${formatBytes(5 * 1024 * 1024)} network,country`,
    )
    expect(text).toContain('Look up an address IP address Look up')
    expect(wrapper.find('#ipd-ip').attributes('placeholder')).toBe('203.0.113.7')
    expect(text).toContain('Load the data first to see countries and networks.')
    expect(text).toContain('Signups by network this week All networks AS64500 Example 1,234 1,234 removed')
    expect(text).toContain('Imports Nothing imported yet.')
  })
})

describe('inline markup messages', () => {
  const link = (text: string) => () => h('a', { href: '#' }, text)
  const cases: [string, Record<string, () => unknown>, string][] = [
    [
      'webui.admin.settings.klipy_hint',
      { link: link('partner.klipy.com') },
      'Get a free key at partner.klipy.com . The content rating is set on the key. Ads from KLIPY are never shown.',
    ],
    [
      'webui.admin.ip_data.upload_intro',
      { link: link('iplocate.io') },
      'Use the free country or network CSV from iplocate.io . The new data replaces the old one when the import ' +
        'finishes, and signups keep working during it.',
    ],
    [
      'webui.admin.overview.people_note',
      {
        today: () => h('strong', '+5'),
        week: () => h('strong', '+1,234'),
        active: () => '99',
      },
      '+5 in the last day · +1,234 this week · 99 active this month',
    ],
    [
      'webui.admin.onboarding.keys_hint',
      { approve: () => h('kbd', 'A'), ask: () => h('kbd', 'Q'), reject: () => h('kbd', 'R') },
      'Keys A approve Q ask R reject',
    ],
    ['webui.admin.kits.by_owner', { owner: () => h('span', '@ada') }, 'by @ada'],
    [
      'webui.admin.pages.about_note',
      { settings: () => h('span', 'Settings') },
      'The About page uses the description in Settings .',
    ],
    ['webui.admin.network.data_from', { link: link('IPLocate.io') }, 'Network data from IPLocate.io'],
  ]
  it.each(cases)('renders %s with its slots', (keypath, slots, expected) => {
    const Host = defineComponent({ render: () => h(I18nT, { keypath, tag: 'p', scope: 'global' }, slots) })
    expect(flat(mount(Host, { global: { plugins: [i18n] } }).html())).toBe(expected)
  })
  it('covers every inline markup message used by the admin pages', () => {
    expect(cases).toHaveLength(7)
  })
})

describe('admin helpers', () => {
  const local = { kind: 'post', source: 'local', acct: 'ada', instance: null, posts: 1 } as const
  const remote = { kind: 'post', source: 'remote', acct: 'ada', instance: 'example.social', posts: 3 } as const
  const remoteOne = { ...remote, posts: 1 }

  it.each([
    ['dismiss', local, { label: 'Dismiss', done: 'Dismissed' }],
    ['dismiss-domain', local, { label: 'Dismiss all from this server', done: 'Dismissed' }],
    ['dismiss-domain', remote, { label: 'Dismiss all from example.social', done: 'Dismissed' }],
    ['dismiss-account', local, { label: 'Dismiss all about @ada', done: 'Dismissed' }],
    ['post.cw', local, { label: 'Add content warning', done: 'Content warning added' }],
    ['post.unlist', local, { label: 'Hide from public feeds', done: 'Hidden from public feeds' }],
    ['post.private', local, { label: 'Make followers only', done: 'Made followers only' }],
    [
      'post.delete',
      local,
      {
        label: 'Remove post',
        confirm: 'Remove post',
        body: 'This removes the post from @ada for everyone and closes the reports on it. This cannot be undone.',
        danger: true,
        done: 'Removed',
      },
    ],
    [
      'post.delete',
      remote,
      {
        label: 'Remove posts',
        confirm: 'Remove posts',
        body: 'This removes the posts from @ada for everyone and closes the reports on them. This cannot be undone.',
        danger: true,
        done: 'Removed',
      },
    ],
    [
      'post.delete',
      remoteOne,
      {
        label: 'Remove post',
        confirm: 'Remove post',
        body: 'This removes the post from @ada for everyone and closes the reports on it. This cannot be undone.',
        danger: true,
        done: 'Removed',
      },
    ],
    [
      'post.delete',
      { ...local, kind: 'comment' },
      {
        label: 'Remove comment',
        confirm: 'Remove comment',
        body: 'This removes the comment from @ada for everyone and closes the reports on it. This cannot be undone.',
        danger: true,
        done: 'Removed',
      },
    ],
    [
      'story.delete',
      local,
      {
        label: 'Remove story',
        confirm: 'Remove story',
        body: 'This removes the story from @ada and closes its reports.',
        danger: true,
        done: 'Story removed',
      },
    ],
    [
      'story.delete-all',
      local,
      {
        label: 'Remove all their stories',
        confirm: 'Remove all stories',
        body: 'This removes every active story from @ada.',
        danger: true,
        done: 'Stories removed',
      },
    ],
    [
      'account.cw',
      local,
      {
        label: 'Warn all their posts',
        confirm: 'Warn all posts',
        body: 'Every post from @ada gets a content warning, and new viewers see a warning on their profile.',
        done: 'Content warnings added',
      },
    ],
    [
      'account.unlist',
      local,
      {
        label: 'Limit account',
        confirm: 'Limit account',
        body: 'Posts from @ada stop showing in public feeds and hashtags. Their followers still see them.',
        done: 'Account limited',
      },
    ],
    [
      'account.unlist',
      remote,
      {
        label: 'Hide all their posts',
        confirm: 'Hide all posts',
        body: 'Posts from @ada stop showing in public feeds and hashtags. Their followers still see them.',
        done: 'Account limited',
      },
    ],
    [
      'account.private',
      local,
      {
        label: 'Make all their posts followers only',
        confirm: 'Make followers only',
        body: 'Every post from @ada becomes followers only and leaves public feeds.',
        done: 'Posts made followers only',
      },
    ],
    [
      'account.delete',
      local,
      {
        label: 'Delete account',
        confirm: 'Delete account',
        body: '@ada and everything they posted will be deleted. This cannot be undone.',
        danger: true,
        done: 'Account deleted',
      },
    ],
    [
      'account.block-delete',
      local,
      {
        label: 'Delete and block signup IP',
        confirm: 'Delete and block',
        body: '@ada will be deleted, and new signups from the IP address they joined from are blocked. This cannot be undone.',
        danger: true,
        done: 'Account deleted and IP blocked',
      },
    ],
    [
      'account.block-username-delete',
      local,
      {
        label: 'Delete and block username and IP',
        confirm: 'Delete and block',
        body: '@ada will be deleted, and both the username and the IP address they joined from are blocked from signing up again. This cannot be undone.',
        danger: true,
        done: 'Account deleted, username and IP blocked',
      },
    ],
  ])('reportActionCopy(%s) keeps the pre-conversion wording', (action, context, expected) => {
    expect(
      reportActionCopy(
        action as Parameters<typeof reportActionCopy>[0],
        context as Parameters<typeof reportActionCopy>[1],
      ),
    ).toEqual(expected)
  })

  it('keeps the sensitive label wording', () => {
    expect(SENSITIVE_LABELS.map((item) => [item.key, item.label])).toEqual([
      ['nudity', 'Nudity'],
      ['sexual', 'Sexual content'],
      ['violence', 'Graphic violence'],
      ['other', 'Other'],
    ])
    expect(sensitiveLabelText(null)).toEqual([])
    expect(sensitiveLabelText({ labels: ['nudity', 'other'], note: null } as never)).toEqual(['Nudity', 'Other'])
    expect(sensitiveLabelText({ labels: ['sexual', 'violence', 'other'], note: 'blood' } as never)).toEqual([
      'Sexual content',
      'Graphic violence',
      'Other: blood',
    ])
  })

  it('falls back to the pre-conversion default error message', () => {
    expect(getErrorMessage(null)).toBe('Something went wrong.')
    expect(getErrorMessage(new Error(''))).toBe('Something went wrong.')
    expect(getErrorMessage('nope', 'Custom')).toBe('Custom')
    expect(getErrorMessage(new Error('Boom'))).toBe('Boom')
  })

  it.each([
    [0, '0 hours'],
    [3600, '1 hour'],
    [7200, '2 hours'],
    [1234 * 3600, '1234 hours'],
    [172800, '2 days'],
  ])('formats a span of %i seconds like before', (seconds, expected) => {
    expect(formatSpan(seconds)).toBe(expected)
  })
})

const n = (template: string, count: number) => template.replace('{n}', formatCount(count))

const params: Record<string, string | number> = {
  name: 'Lens',
  who: '@ada',
  asn: 'AS64500',
  percent: 12,
  domain: 'example.social',
  queue: 'default',
  paused: 3,
  following: 7,
  held: 2,
}
const expand = (template: string, count: number) =>
  n(template, count).replace(/\{(\w+)\}/g, (_, key: string) => String(params[key]))

const pluralCases: [string, string, string][] = [
  ['account_content.done_cw_added', 'Added a CW to {n} item.', 'Added a CW to {n} items.'],
  ['account_content.done_cw_removed', 'Removed the CW from {n} item.', 'Removed the CW from {n} items.'],
  ['account_content.done_removed', 'Removed {n} item.', 'Removed {n} items.'],
  ['account_content.open_reports', '{n} open report', '{n} open reports'],
  ['account_content.report_count', '{n} report', '{n} reports'],
  ['account_content.skipped', '{n} item was skipped.', '{n} items were skipped.'],
  ['appeals.history_appeals', '{n} past appeal', '{n} past appeals'],
  ['appeals.history_decisions', '{n} other decision', '{n} other decisions'],
  [
    'apps.revoke_body_people',
    '{n} person is signed out of {name}. New installs are refused until you restore it.',
    '{n} people are signed out of {name}. New installs are refused until you restore it.',
  ],
  ['apps.sessions_across', 'across {n} app this week', 'across {n} apps this week'],
  ['autospam.notice_released_account', 'Released {n} held item from {who}.', 'Released {n} held items from {who}.'],
  [
    'autospam.notice_spam_account',
    'Marked {n} held item from {who} as spam.',
    'Marked {n} held items from {who} as spam.',
  ],
  ['delivery.day_count', '{n} day', '{n} days'],
  ['delivery.notice_retried_all', '{n} server will get deliveries again.', '{n} servers will get deliveries again.'],
  ['diagnostics.deploy_days', '{n} day', '{n} days'],
  ['diagnostics.deploy_years', '{n} year', '{n} years'],
  ['diagnostics.notice_attention', 'Checked. {n} thing needs a look.', 'Checked. {n} things need a look.'],
  ['directory.left_count', 'One thing left before you can submit.', '{n} things left before you can submit.'],
  ['discover.account_count', '{n} account', '{n} accounts'],
  ['discover.list_count', '{n} list', '{n} lists'],
  ['discover.post_count', '{n} post', '{n} posts'],
  ['emoji.seen_from', 'From {n} server. Shown in their posts.', 'From {n} servers. Shown in their posts.'],
  ['groups.open_reports', '{n} open report', '{n} open reports'],
  ['groups.tile_interactions', '{n} post and comment', '{n} posts and comments'],
  ['groups.tile_people', '{n} person here in them', '{n} people here in them'],
  ['hashtags.post_count', '{n} post', '{n} posts'],
  ['helpers.span_hours', '{n} hour', '{n} hours'],
  ['kits.open_reports', '{n} open report', '{n} open reports'],
  [
    'kits.remove_body',
    'The kit is deleted for everyone, including other servers that have it. Its owner is told, and the {n} person in it stay where they are.',
    'The kit is deleted for everyone, including other servers that have it. Its owner is told, and the {n} people in it stay where they are.',
  ],
  ['kits.report_count', '{n} report', '{n} reports'],
  ['kits.see_reports', 'See {n} report', 'See {n} reports'],
  ['messages.characters_left', '{n} character left', '{n} characters left'],
  ['network.tile_stopped_logins', 'signups, and {n} sign in', 'signups, and {n} sign ins'],
  [
    'network.trend_summary',
    '{n} signup from {asn} in the last 30 days.',
    '{n} signups from {asn} in the last 30 days.',
  ],
  ['networks.see_accounts_label', 'See {n} account from {asn}', 'See {n} accounts from {asn}'],
  ['newsroom.seen_by', 'Seen by {n} person', 'Seen by {n} people'],
  [
    'newsroom.seen_by_share',
    'Seen by {n} person, {percent}% of active accounts',
    'Seen by {n} people, {percent}% of active accounts',
  ],
  ['onboarding.characters_left', '{n} character left', '{n} characters left'],
  ['onboarding.summary_waiting', '{n} person is waiting to join {domain}', '{n} people are waiting to join {domain}'],
  ['posts.media_photos', '{n} photo', '{n} photos'],
  ['posts.notice_blocked', 'Blocked {n} image from new uploads.', 'Blocked {n} images from new uploads.'],
  [
    'queues.clear_body',
    "{n} failed job is deleted. They can't be retried after this.",
    "{n} failed jobs are deleted. They can't be retried after this.",
  ],
  [
    'queues.clear_body_queue',
    "{n} failed job is deleted from the {queue} queue. They can't be retried after this.",
    "{n} failed jobs are deleted from the {queue} queue. They can't be retried after this.",
  ],
  ['queues.notice_cleared', '{n} failed job cleared.', '{n} failed jobs cleared.'],
  ['queues.notice_retried_all', '{n} job is back in their queues.', '{n} jobs are back in their queues.'],
  [
    'queues.retry_body',
    '{n} failed job goes back in their queues. If the problem is not fixed they fail again.',
    '{n} failed jobs go back in their queues. If the problem is not fixed they fail again.',
  ],
  [
    'queues.retry_body_queue',
    '{n} failed job goes back in the {queue} queue. If the problem is not fixed they fail again.',
    '{n} failed jobs go back in the {queue} queue. If the problem is not fixed they fail again.',
  ],
  ['queues.try_count', '{n} try', '{n} tries'],
  ['queues.workers_supervisors', '{n} supervisor · all running', '{n} supervisors · all running'],
  ['queues.workers_supervisors_paused', '{n} supervisor · {paused} paused', '{n} supervisors · {paused} paused'],
  [
    'remote_account.follow_summary',
    '{n} follower and {following} following on their server, as of the last refresh.',
    '{n} followers and {following} following on their server, as of the last refresh.',
  ],
  [
    'reports.cleanup_notice',
    '{n} open report is about posts or accounts that are gone.',
    '{n} open reports are about posts or accounts that are gone.',
  ],
  ['reports.item_count', '{n} item', '{n} items'],
  ['reports.notice_closed', 'Closed {n} report on deleted items.', 'Closed {n} reports on deleted items.'],
  ['reports.report_count', '{n} report', '{n} reports'],
  [
    'roles.delete_body',
    '{n} person loses access to the parts of the admin this role opens.',
    '{n} people lose access to the parts of the admin this role opens.',
  ],
  ['roles.person_count', '{n} person', '{n} people'],
  ['servers.backlog_waiting', 'job waiting', 'jobs waiting'],
  ['servers.notice_allowed', '{n} server allowed.', '{n} servers allowed.'],
  ['servers.notice_imported', 'Blocklist imported. {n} server changed.', 'Blocklist imported. {n} servers changed.'],
  ['servers.notice_retried', '{n} server will get deliveries again.', '{n} servers will get deliveries again.'],
  ['signups.ip_days', '{n} day', '{n} days'],
  ['signups.notice_added', 'Added {n} rule.', 'Added {n} rules.'],
  ['signups.notice_imported', 'Imported {n} rule.', 'Imported {n} rules.'],
  ['signups.rule_count', '{n} rule', '{n} rules'],
  ['signups.stopped_rules', 'from {n} active rule', 'from {n} active rules'],
  ['stories.tile_accounts', 'from {n} account', 'from {n} accounts'],
  ['stories.view_count', '{n} view', '{n} views'],
  ['user.characters_left', '{n} character left', '{n} characters left'],
  ['user.chip_held', 'Autospam is holding {n} post', 'Autospam is holding {n} posts'],
  ['user.chip_reports', '{n} open report', '{n} open reports'],
  [
    'user.delete_body',
    'Removes the account, its {n} post and all media. Other servers are told to delete their copies. This cannot be undone.',
    'Removes the account, its {n} posts and all media. Other servers are told to delete their copies. This cannot be undone.',
  ],
  ['user.posts_count', '{n} post', '{n} posts'],
  ['user.posts_count_held', '{n} post · {held} held', '{n} posts · {held} held'],
  [
    'user.similar_title',
    '{n} other account signed up from {asn} this week',
    '{n} other accounts signed up from {asn} this week',
  ],
  ['users.block_delete_title', 'Delete and block {n} account', 'Delete and block {n} accounts'],
  ['users.delete_title', 'Delete {n} account', 'Delete {n} accounts'],
  ['users.limit_title', 'Limit {n} account', 'Limit {n} accounts'],
  ['users.subtitle_local', '{n} person has an account on {domain}', '{n} people have an account on {domain}'],
  ['users.summary_deleting', 'Deleting {n} account.', 'Deleting {n} accounts.'],
  ['users.summary_skipped', '{n} account was skipped.', '{n} accounts were skipped.'],
  [
    'users.summary_unblocked',
    '{n} account had no signup IP and was deleted without a block.',
    '{n} accounts had no signup IP and were deleted without a block.',
  ],
  ['users.summary_updated', 'Updated {n} account.', 'Updated {n} accounts.'],
  ['users.suspend_title', 'Suspend {n} account', 'Suspend {n} accounts'],
]

const pageNames = [
  'account-content',
  'appeals',
  'apps',
  'autospam',
  'delivery',
  'diagnostics',
  'directory',
  'discover-removed',
  'discover',
  'emoji',
  'groups',
  'hashtags',
  'invites',
  'ip-data',
  'kits',
  'landing-preview',
  'messages',
  'network',
  'networks',
  'newsroom',
  'onboarding',
  'overview',
  'pages',
  'places',
  'posts',
  'queues',
  'remote-account',
  'reports',
  'roles',
  'server',
  'servers',
  'settings',
  'signups',
  'stories',
  'user',
  'users',
]
const adminMessages = (enUS as { webui: { admin: Record<string, Record<string, string>> } }).webui.admin
const groups = [...pageNames.map((name) => name.replaceAll('-', '_')), 'helpers']

describe('plural messages for the admin pages and helpers', () => {
  it('covers every plural key in the page groups and helpers', () => {
    const found = groups.flatMap((group) =>
      Object.entries(adminMessages[group] ?? {})
        .filter(([, message]) => typeof message === 'string' && message.includes(' | '))
        .map(([key]) => `${group}.${key}`),
    )
    expect(pluralCases).toHaveLength(84)
    expect(found.toSorted()).toEqual(pluralCases.map(([key]) => key).toSorted())
  })

  describe.each(pluralCases)('%s', (key, one, many) => {
    it.each([0, 1, 2, 1234])('renders %i with the pre-conversion wording', (count) => {
      const actual = t(`webui.admin.${key}`, { count: formatCount(count), ...params }, count)
      expect(actual).toBe(expand(count === 1 ? one : many, count))
    })
  })

  it('keeps the plural choice when a numeric count param is also passed', () => {
    expect(t('webui.admin.reports.report_count', { count: 1 }, 1)).toBe('1 report')
    expect(t('webui.admin.reports.report_count', { count: 0 }, 0)).toBe('0 reports')
    expect(t('webui.admin.reports.report_count', { count: 1234 }, 1234)).toBe('1234 reports')
  })
})
