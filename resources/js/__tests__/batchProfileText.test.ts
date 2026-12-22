import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import { ref } from 'vue'
import ProfileMutuals from '@/components/profile/ProfileMutuals.vue'
import ProfileStats from '@/components/profile/ProfileStats.vue'
import { i18n } from '@/i18n'
import FollowIntent from '@/pages/intent/follow.vue'
import type { Account } from '@/types/pixelfed'
import { formatCount } from '@/utils/format'

const mocks = vi.hoisted(() => ({
  account: null as { value: unknown } | null,
  user: null as { value: unknown } | null,
}))

vi.mock('vue-router', () => ({ useRoute: () => ({ query: { user: 'ada' } }) }))
vi.mock('@/composables/useAccount', async () => {
  const { ref } = await import('vue')
  mocks.account = ref<unknown>(null)
  return { useAccount: () => ({ data: mocks.account, isPending: ref(false), error: ref(null) }) }
})
vi.mock('@/composables/useSession', async () => {
  const { ref } = await import('vue')
  mocks.user = ref<unknown>(null)
  return { useSession: () => ({ user: mocks.user }) }
})
vi.mock('@/composables/useInstance', () => ({ useInstance: () => ({ data: ref({ registrations: true }) }) }))
vi.mock('@/composables/useDocumentTitle', () => ({
  profileTitle: (a: Account) => a.username,
  useDocumentTitle: () => {},
}))
vi.mock('@/composables/useFollow', () => ({
  useFollow: () => ({ stateOf: () => 'none', labelOf: () => 'Follow', toggle: () => {} }),
  useRelationship: () => ({ isPending: ref(false) }),
}))
vi.mock('@/lib/auth', () => ({ loginHereUrl: () => '/login' }))
vi.mock('@/lib/config', () => ({
  appConfig: { name: 'Pixelfed', domain: 'example.test', guest: false, intents: true },
  pageTitle: (t?: string) => t,
}))
vi.mock('@/lib/remoteInteraction', () => ({ openRemoteInteraction: () => {} }))
vi.mock('@/components/Avatar.vue', () => ({ default: { template: '<span />' } }))
vi.mock('@/components/FollowListModal.vue', () => ({ default: { template: '<span />' } }))
vi.mock('@/components/profile/MutualsModal.vue', () => ({ default: { template: '<span />' } }))

const t = i18n.global.t
const stubs = {
  RouterLink: { template: '<a><slot /></a>' },
  AppIcon: true,
  Avatar: true,
  EmojiText: { props: ['text'], template: '<span>{{ text }}</span>' },
}
const flat = (html: string) =>
  html
    .replace(/<[^>]*>/g, ' ')
    .replace(/\s+/g, ' ')
    .trim()

function person(followers: number): Account {
  return {
    id: '1',
    username: 'ada',
    acct: 'ada',
    display_name: 'Ada',
    avatar: '',
    emojis: [],
    followers_count: followers,
  } as unknown as Account
}

function intentText(followers: number, loggedIn: boolean) {
  mocks.account!.value = person(followers)
  mocks.user!.value = loggedIn ? { id: '2', username: 'amy' } : null
  return flat(mount(FollowIntent, { global: { plugins: [i18n], stubs } }).html())
}

describe('intent follow page', () => {
  it('keeps the original wording, including the @ inside the profile link', () => {
    expect(intentText(1234, true)).toBe(
      'Pixelfed Ada @ada@example.test 1,234 followers Follow View profile Logged in as @amy About Terms Privacy',
    )
    intentText(1234, true)
    const wrapper = mount(FollowIntent, { global: { plugins: [i18n], stubs } })
    const links = wrapper.findAll('a').filter((link) => link.text().startsWith('@amy'))
    expect(links).toHaveLength(1)
    expect(links[0].text()).toBe('@amy')
  })

  it('uses singular, zero and plural follower labels', () => {
    expect(intentText(1, false)).toContain('1 follower Follow')
    expect(intentText(0, false)).toContain('0 followers Follow')
    expect(intentText(2, false)).toContain('2 followers Follow')
  })

  it('shows the original not-found text', () => {
    mocks.account!.value = null
    mocks.user!.value = null
    expect(flat(mount(FollowIntent, { global: { plugins: [i18n], stubs } }).html())).toContain(
      'This account did not load Try again in a moment. Go to Pixelfed',
    )
  })
})

describe('profile stats', () => {
  function statsText(statuses: number, followers: number, videos = false) {
    const account = { ...person(followers), statuses_count: statuses, following_count: 5 } as Account
    const wrapper = mount(ProfileStats, { props: { account, videos }, global: { plugins: [i18n], stubs } })
    return flat(wrapper.html())
  }

  it('matches the pre-conversion labels for singular, zero and plural counts', () => {
    expect(statsText(1, 1)).toBe('1 post 1 follower 5 following')
    expect(statsText(0, 0)).toBe('0 posts 0 followers 5 following')
    expect(statsText(2, 1234)).toBe('2 posts 1,234 followers 5 following')
    expect(statsText(1, 2, true)).toBe('1 video 2 followers 5 following')
    expect(statsText(3, 2, true)).toBe('3 videos 2 followers 5 following')
  })
})

describe('profile mutuals', () => {
  const named = (n: number) =>
    Array.from({ length: n }, (_, i) => ({ id: String(i), acct: ['amy', 'bob'][i], username: ['amy', 'bob'][i] }))
  function sentence(accounts: number, count: number) {
    const mutuals = { count, accounts: named(accounts) } as never
    const wrapper = mount(ProfileMutuals, {
      props: { account: person(0), mutuals, plain: true },
      global: { plugins: [i18n], stubs },
    })
    return wrapper.text().replace(/\s+/g, ' ')
  }

  it('matches the pre-conversion sentences', () => {
    expect(sentence(1, 1)).toBe('Followed by amy')
    expect(sentence(2, 2)).toBe('Followed by amy and bob')
    expect(sentence(1, 2)).toBe('Followed by amy and 1 other')
    expect(sentence(2, 5)).toBe('Followed by amy, bob and 3 others')
  })
})

describe('plural messages in this batch render singular, zero and plural forms', () => {
  type Row = [string, Record<string, unknown>, (n: string) => [string, string], boolean]
  const rows: Row[] = [
    ['webui.auth.onboarding.follow_count', {}, (n) => [`${n} account`, `${n} accounts`], true],
    ['webui.collections.post_count', {}, (n) => [`${n} post`, `${n} posts`], true],
    ['webui.collections.added', {}, (n) => [`Added ${n} post.`, `Added ${n} posts.`], true],
    [
      'webui.collections.remove_body',
      {},
      (n) => [
        `${n} post will be removed from this collection. They stay on their profiles.`,
        `${n} posts will be removed from this collection. They stay on their profiles.`,
      ],
      true,
    ],
    [
      'webui.notifications.requests_summary',
      { acct: 'amy' },
      (n) => [`amy and ${n} other`, `amy and ${n} others`],
      true,
    ],
    ['webui.places.post_count', {}, (n) => [`${n} post`, `${n} posts`], true],
    ['webui.search.followers', {}, (n) => [`${n} follower`, `${n} followers`], true],
    ['webui.search.posts', {}, (n) => [`${n} post`, `${n} posts`], true],
    ['webui.intent.followers_label', {}, () => ['follower', 'followers'], false],
    ['webui.profile.bio.channels', {}, () => ['Channel', 'Channels'], false],
    ['webui.profile.details.verified_links', {}, () => ['Verified link', 'Verified links'], false],
    ['webui.profile.stat_posts', {}, () => ['post', 'posts'], false],
    ['webui.profile.stat_videos', {}, () => ['video', 'videos'], false],
    ['webui.profile.stat_followers', {}, () => ['follower', 'followers'], false],
    ['webui.tags.post_label', {}, () => ['post', 'posts'], false],
  ]

  it.each(rows)('%s', (key, params, forms, usesCount) => {
    for (const count of [0, 1, 2, 1234]) {
      const [one, other] = forms(formatCount(count))
      const text = usesCount ? t(key, { ...params, count: formatCount(count) }, count) : t(key, count)
      expect(text).toBe(count === 1 ? one : other)
    }
  })

  it('renders the mutual others message', () => {
    expect(t('webui.profile.mutuals.others', 1)).toBe('1 other')
    expect(t('webui.profile.mutuals.others', 0)).toBe('0 others')
    expect(t('webui.profile.mutuals.others', 7)).toBe('7 others')
  })
})
