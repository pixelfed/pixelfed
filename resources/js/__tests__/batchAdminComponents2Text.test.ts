import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import { ref } from 'vue'
import RemoteAccounts from '@/components/admin/RemoteAccounts.vue'
import SortHeader from '@/components/admin/SortHeader.vue'
import { i18n } from '@/i18n'
import enUS from '@/i18n/locales/en-US.json'
import { formatCount } from '@/utils/format'

const state = vi.hoisted(() => ({ rows: [] as Record<string, unknown>[] }))

vi.mock('vue-router', () => ({
  useRoute: () => ({ query: {} }),
  useRouter: () => ({ replace: () => {} }),
  RouterLink: { template: '<a><slot /></a>' },
}))
vi.mock('@/components/Avatar.vue', () => ({ default: { props: ['name'], template: '<span>{{ name }}</span>' } }))
vi.mock('@/components/admin/UserSortMenu.vue', () => ({ default: { template: '<div />' } }))
vi.mock('@/composables/useAdminTools', () => ({
  useRemoteAccounts: () => ({
    data: ref({
      data: state.rows,
      meta: { has_more: false },
      stats: { total: 1234, new: 2, rules: 0, filtered: 1, reported: 3 },
    }),
    isError: ref(false),
    isFetching: ref(false),
    isPending: ref(false),
    error: ref(null),
    refetch: () => {},
  }),
}))

const t = i18n.global.t
const flat = (html: string) =>
  html
    .replace(/<[^>]*>/g, ' ')
    .replace(/\s+/g, ' ')
    .trim()
const stubs = { AppIcon: true, EmojiText: { props: ['text'], template: '<span>{{ text }}</span>' } }
const render = (component: object, props: Record<string, unknown> = {}) =>
  mount(component, { props, global: { plugins: [i18n], stubs } })

const row = (patch: Record<string, unknown> = {}) => ({
  id: '1',
  acct: 'ada@example.social',
  display_name: '',
  avatar: null,
  domain: 'example.social',
  url: null,
  posts: 4,
  followers: 12,
  following: 3,
  first_seen_at: null,
  last_post_at: null,
  rule: null,
  feed_hidden: false,
  open_reports: 0,
  ...patch,
})

describe('remote accounts', () => {
  it('matches the pre-conversion text for headings, tiles and filters', () => {
    state.rows = [row()]
    const wrapper = render(RemoteAccounts)
    expect(flat(wrapper.html())).toContain(
      'Remote accounts 1,234 New this week 2 With open reports 3 With profile rules 0 Filtered from feeds 1',
    )
    expect(wrapper.find('input').attributes('placeholder')).toBe('name@server, server or profile link')
    expect(wrapper.find('[role="group"]').attributes('aria-label')).toBe('Filter remote accounts')
    expect(wrapper.find('.sr-only').text()).toBe('Search remote accounts')
    expect(wrapper.findAll('[role="group"] button').map((b) => b.text())).toEqual([
      'All',
      'New this week',
      'Reported',
      'With profile rules',
      'Filtered from feeds',
    ])
    expect(wrapper.findAll('thead th').map((th) => th.text())).toEqual([
      'Account',
      'Server',
      'Posts here',
      'Followers',
      'First seen',
      'Moderation',
    ])
    expect(wrapper.find('a[aria-label]').attributes('aria-label')).toBe('Server example.social')
    expect(wrapper.find('tbody td:last-child').text()).toBe('None')
  })

  it('shows flag labels with the pre-conversion wording and styling', () => {
    state.rows = [
      row({
        sensitive_profile: { photos: true },
        rule: { sensitive: true, unlisted: true },
        feed_hidden: true,
        open_reports: 1234,
      }),
    ]
    const flags = render(RemoteAccounts).findAll('tbody td:last-child span span')
    expect(flags.map((f) => f.text())).toEqual(['Sensitive profile', 'Hidden from feeds', 'Filtered', '1,234 reports'])
    expect(flags.map((f) => f.classes('text-like'))).toEqual([false, false, false, true])
    expect(flags.map((f) => f.classes('text-ink-soft'))).toEqual([true, true, true, false])
  })

  it.each([
    [{ sensitive_profile: null, rule: { sensitive: true, unlisted: false } }, 'Sensitive'],
    [{ open_reports: 1 }, '1 report'],
    [{ open_reports: 2 }, '2 reports'],
  ])('shows a single flag for %j', (patch, expected) => {
    state.rows = [row(patch)]
    const flags = render(RemoteAccounts).findAll('tbody td:last-child span span')
    expect(flags.map((f) => f.text())).toEqual([expected])
  })
})

describe('sort header', () => {
  it.each([
    [null, 'Sort by posts here'],
    ['descending', 'Sorted by posts here, high to low. Click to flip.'],
    ['ascending', 'Sorted by posts here, low to high. Click to flip.'],
  ])('matches the pre-conversion hint for %s', (direction, expected) => {
    const wrapper = mount(SortHeader, {
      props: { label: 'Posts here', direction: direction as 'ascending' | null },
      global: { plugins: [i18n], stubs },
    })
    expect(wrapper.find('button').attributes('title')).toBe(expected)
  })
})

type Case = {
  key: string
  params?: Record<string, string | number>
  one: string
  many: string
}

const n = (template: string, count: number) => template.replace('{n}', formatCount(count))

const pluralCases: Case[] = [
  {
    key: 'place_review_panel.hidden_notice_posts',
    params: { name: 'Cafe' },
    one: 'Cafe is hidden and removed from {n} post.',
    many: 'Cafe is hidden and removed from {n} posts.',
  },
  {
    key: 'place_review_panel.hide_body_posts',
    one: "It's taken off {n} post and nobody can pick it again.",
    many: "It's taken off {n} posts and nobody can pick it again.",
  },
  {
    key: 'place_review_panel.merge_body_posts',
    params: { where: 'Paris', name: 'Cafe', target: 'Cafe Roma' },
    one: "{n} post moves to Paris. People searching for Cafe find Cafe Roma instead. This can't be undone.",
    many: "{n} posts move to Paris. People searching for Cafe find Cafe Roma instead. This can't be undone.",
  },
  {
    key: 'place_review_panel.merged_notice_posts',
    params: { name: 'Cafe', target: 'Cafe Roma' },
    one: 'Cafe is merged into Cafe Roma. {n} post moved.',
    many: 'Cafe is merged into Cafe Roma. {n} posts moved.',
  },
  { key: 'place_review_panel.post_count', one: '{n} post', many: '{n} posts' },
  { key: 'place_review_panel.suggestion_count', one: '{n} suggestion', many: '{n} suggestions' },
  { key: 'remote_accounts.report_count', one: '{n} report', many: '{n} reports' },
  {
    key: 'report_detail_panel.closed_from_reporter',
    params: { reporter: 'ada' },
    one: 'Closed {n} report from @ada.',
    many: 'Closed {n} reports from @ada.',
  },
  { key: 'report_detail_panel.follower_count', one: '{n} follower', many: '{n} followers' },
  { key: 'report_detail_panel.history_reports', one: '{n} other report', many: '{n} other reports' },
  { key: 'report_detail_panel.history_warnings', one: '{n} past warning', many: '{n} past warnings' },
  {
    key: 'report_detail_panel.kicker_account',
    params: { acct: 'bob' },
    one: 'Account @bob · {n} report',
    many: 'Account @bob · {n} reports',
  },
  {
    key: 'report_detail_panel.kicker_content',
    params: { kind: 'Post', acct: 'bob' },
    one: 'Post by @bob · {n} report',
    many: 'Post by @bob · {n} reports',
  },
  {
    key: 'report_detail_panel.kicker_remote_posts',
    params: { instance: 'example.social', acct: 'bob' },
    one: 'From example.social · {n} post by @bob',
    many: 'From example.social · {n} posts by @bob',
  },
  { key: 'report_detail_panel.post_count', one: '{n} post', many: '{n} posts' },
  {
    key: 'settings_landing.qualifying',
    one: 'In the past week. {n} photo qualifies right now.',
    many: 'In the past week. {n} photos qualify right now.',
  },
  {
    key: 'settings_landing.qualifying_mosaic',
    params: { minimum: 9 },
    one: 'In the past week. {n} photo qualifies right now. The mosaic needs 9, so the page shows your banner or a gradient until then.',
    many: 'In the past week. {n} photos qualify right now. The mosaic needs 9, so the page shows your banner or a gradient until then.',
  },
  { key: 'settings_translation.models', one: '{n} language model', many: '{n} language models' },
  { key: 'signup_import_modal.import_rules', one: 'Import {n} rule', many: 'Import {n} rules' },
  {
    key: 'signup_import_modal.invalid',
    one: '{n} line is not valid and will be skipped',
    many: '{n} lines are not valid and will be skipped',
  },
  {
    key: 'signup_import_modal.preview_added',
    one: '{n} rule would be added',
    many: '{n} rules would be added',
  },
  { key: 'signup_rule_modal.add_rules', one: 'Add {n} rule', many: 'Add {n} rules' },
  {
    key: 'signup_rule_modal.partial_added',
    one: 'Added {n} rule. Fix the ones below and try again.',
    many: 'Added {n} rules. Fix the ones below and try again.',
  },
  {
    key: 'signup_rule_modal.rejected',
    one: '{n} pattern was not added',
    many: '{n} patterns were not added',
  },
  { key: 'starter_kit_picks_panel.people_count', one: '{n} person', many: '{n} people' },
  { key: 'starter_kit_reports_panel.follow_count', one: '{n} follow', many: '{n} follows' },
  { key: 'starter_kit_reports_panel.open_reports', one: '{n} open report', many: '{n} open reports' },
  { key: 'starter_kit_reports_panel.people_count', one: '{n} person', many: '{n} people' },
  { key: 'user_filter_picker.account_count', one: '{n} account', many: '{n} accounts' },
]

const adminMessages = (enUS as { webui: { admin: Record<string, Record<string, string>> } }).webui.admin

const batchGroups = [
  'landing_layout_thumb',
  'moderated_profile_modal',
  'moderated_profiles_panel',
  'onboarding_templates_modal',
  'place_review_panel',
  'remote_accounts',
  'report_detail_panel',
  'rich_text_editor',
  'role_form_modal',
  'sensitive_labels_fields',
  'sensitive_profile_modal',
  'server_block_modal',
  'settings_banner',
  'settings_landing',
  'settings_rules',
  'settings_translation',
  'signup_import_modal',
  'signup_rule_modal',
  'signup_test_modal',
  'sort_header',
  'starter_kit_picks_panel',
  'starter_kit_reports_panel',
  'starter_kit_settings_panel',
  'testimonial_modal',
  'user_edit_modal',
  'user_filter_picker',
  'user_sort_menu',
]

describe('plural messages in this batch', () => {
  it('covers every plural key in the converted groups', () => {
    const found = Object.entries(adminMessages)
      .filter(([group]) => batchGroups.includes(group))
      .flatMap(([group, keys]) =>
        Object.entries(keys)
          .filter(([, message]) => typeof message === 'string' && message.includes(' | '))
          .map(([key]) => `${group}.${key}`),
      )
    expect(pluralCases).toHaveLength(29)
    expect(found.toSorted()).toEqual(pluralCases.map((c) => c.key).toSorted())
  })

  describe.each(pluralCases)('$key', ({ key, params = {}, one, many }) => {
    it.each([0, 1, 2, 1234])('renders %i with the pre-conversion wording', (count) => {
      const actual = t(`webui.admin.${key}`, { count: formatCount(count), ...params }, count)
      expect(actual).toBe(n(count === 1 ? one : many, count))
    })
  })

  it('keeps the plural choice when a numeric count param is also passed', () => {
    expect(t('webui.admin.remote_accounts.report_count', { count: 1 }, 1)).toBe('1 report')
    expect(t('webui.admin.remote_accounts.report_count', { count: 0 }, 0)).toBe('0 reports')
  })
})
