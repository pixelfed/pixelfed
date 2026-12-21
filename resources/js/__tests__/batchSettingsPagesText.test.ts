import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import { i18n } from '@/i18n'
import Muted from '@/pages/settings/privacy/muted.vue'
import Sessions from '@/pages/settings/security/sessions.vue'
import { formatCount } from '@/utils/format'
const mocks = vi.hoisted(() => ({ logins: null as { value: unknown } | null, state: { pending: false, error: false } }))
vi.mock('@tanstack/vue-query', async () => {
  const { ref } = await import('vue')
  mocks.logins = ref<unknown>([])
  return {
    useQuery: () => ({
      data: mocks.logins,
      isPending: {
        get value() {
          return mocks.state.pending
        },
      },
      isError: {
        get value() {
          return mocks.state.error
        },
      },
    }),
  }
})
vi.mock('@/components/Avatar.vue', () => ({ default: { template: '<span />' } }))
vi.mock('@/api/settings', () => ({ fetchLoginActivity: () => Promise.resolve([]) }))
vi.mock('@/api/relationships', () => ({ fetchMutedAccounts: () => {}, unmuteAccount: () => {} }))
vi.mock('@/utils/format', async (importOriginal) => ({
  ...(await importOriginal<typeof import('@/utils/format')>()),
  timeAgo: () => '2h',
}))
const t = i18n.global.t
const SettingsPage = {
  props: ['title', 'description', 'page'],
  template: '<section><h1>{{ title }}</h1><p v-if="description">{{ description }}</p><slot /></section>',
}
const ManagedAccountList = {
  props: ['actionLabel', 'empty', 'fetchPage', 'action', 'listKey'],
  template: '<div><span>{{ empty }}</span><button>{{ actionLabel }}</button></div>',
}
const stubs = { SettingsPage, ManagedAccountList, SettingsSkeleton: { template: '<i>skeleton</i>' }, AppIcon: true }
const flat = (html: string) =>
  html
    .replace(/<[^>]*>/g, ' ')
    .replace(/\s+/g, ' ')
    .trim()
const render = (component: object) => flat(mount(component, { global: { plugins: [i18n], stubs } }).html())
describe('muted accounts page', () => {
  it('matches the pre-conversion text', () => {
    expect(render(Muted)).toBe(
      "Muted accounts You won't see posts from muted accounts. They aren't told they're muted. You haven't muted anyone. Unmute",
    )
  })
})
describe('sign-in activity page', () => {
  const entries = [
    {
      id: '1',
      browser: 'Firefox',
      platform: 'macOS',
      ip: '10.0.0.1',
      ip_current: true,
      is_mobile: false,
      created_at: 'x',
    },
    { id: '2', browser: 'Safari', platform: 'iOS', ip: null, ip_current: false, is_mobile: true, created_at: 'y' },
  ]
  const text = (data: unknown, state = { pending: false, error: false }) => {
    mocks.logins!.value = data
    Object.assign(mocks.state, state)
    return render(Sessions)
  }
  const title =
    "Where you're signed in Recent sign-ins to your account. If you don't recognize one, change your password."
  it('matches the pre-conversion text for each state', () => {
    expect(text(entries)).toBe(`${title} Firefox on macOS This network 10.0.0.1 · 2h Safari on iOS 2h`)
    expect(text([])).toBe(`${title} No recent sign-ins.`)
    expect(text(undefined, { pending: false, error: true })).toBe(`${title} Sign-in activity did not load.`)
  })
})
describe('plural messages under webui.settings render singular, zero and plural forms', () => {
  type Row = [string, (n: number) => Record<string, unknown>, (n: number) => [string, string]]
  const rows: Row[] = [
    [
      'webui.settings.import.import_posts',
      (n) => ({ count: formatCount(n) }),
      (n) => [`Import ${formatCount(n)} post`, n === 0 ? 'Import posts' : `Import ${formatCount(n)} posts`],
    ],
    [
      'webui.settings.parental.limit_text',
      (n) => ({ count: String(3), limit: n }),
      (n) => [`3 of ${n} child account`, `3 of ${n} child accounts`],
    ],
    [
      'webui.settings.parental_add.limit_reached',
      (n) => ({ limit: n }),
      (n) => [`You've reached the limit of ${n} child account.`, `You've reached the limit of ${n} child accounts.`],
    ],
    [
      'webui.settings.password.updated_signed_out',
      (n) => ({ count: n }),
      (n) => [
        `Password updated. ${n} other session was signed out.`,
        `Password updated. ${n} other sessions were signed out.`,
      ],
    ],
    [
      'webui.settings.portfolio.curated_count',
      (n) => ({ count: formatCount(n) }),
      (n) => [`${formatCount(n)} post, in your order`, `${formatCount(n)} posts, in your order`],
    ],
    [
      'webui.settings.security_two_factor.codes_remaining',
      (n) => ({ count: n }),
      (n) => [`${n} unused recovery code left.`, `${n} unused recovery codes left.`],
    ],
  ]
  it.each(rows)('%s', (key, params, forms) => {
    for (const count of [0, 1, 2, 1234]) {
      const [one, other] = forms(count)
      expect(t(key, params(count), count)).toBe(count === 1 ? one : other)
    }
  })
})
