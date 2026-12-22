import { mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { i18n } from '@/i18n'
import ConfirmModal from '@/components/Settings/ConfirmModal.vue'
import PinnedCollectionsField from '@/components/Settings/PinnedCollectionsField.vue'
import PinnedCollectionsPicker from '@/components/Settings/PinnedCollectionsPicker.vue'
import PortfolioGalleryModal from '@/components/Settings/PortfolioGalleryModal.vue'
import SettingsSearch from '@/components/Settings/SettingsSearch.vue'
import { formatCount } from '@/utils/format'

const mocks = vi.hoisted(() => ({
  collections: null as { value: unknown } | null,
  resultCount: 0,
}))

vi.mock('vue-router', () => ({ useRouter: () => ({ push: () => {} }) }))
vi.mock('@/composables/useSession', () => ({ useSession: () => ({ user: { value: { username: 'ada' } } }) }))
vi.mock('@/composables/useCollections', async () => {
  const { ref } = await import('vue')
  mocks.collections = ref<unknown>([])
  return {
    useSelfCollections: () => ({ data: mocks.collections, isPending: ref(false), isError: ref(false) }),
  }
})
vi.mock('@/lib/settingsNav', () => ({
  searchSettings: () =>
    Array.from({ length: mocks.resultCount }, (_, i) => ({
      id: String(i),
      to: '/x',
      label: `Result ${i}`,
      trail: 'Trail',
    })),
}))

const t = i18n.global.t
const flat = (html: string) =>
  html
    .replace(/<[^>]*>/g, ' ')
    .replace(/\s+/g, ' ')
    .trim()

const ModalShell = { props: ['label', 'panel'], template: '<div><slot /></div>' }
const stubs = {
  ModalShell,
  AppIcon: true,
  CollectionThumb: true,
  IconButton: { props: ['label'], template: '<button :aria-label="label" />' },
  RouterLink: { template: '<a><slot /></a>' },
}
const render = (component: object, props: Record<string, unknown> = {}) =>
  mount(component, { props, global: { plugins: [i18n], stubs } })

const collection = (id: string, postCount: number, visibility = 'public') => ({
  id,
  title: `Col ${id}`,
  visibility,
  published_at: '2024-01-01',
  post_count: postCount,
  sensitive: false,
})

const pluralCases = [0, 1, 2, 1234]

describe('confirm modal', () => {
  it('matches the pre-conversion text and labels', () => {
    const wrapper = render(ConfirmModal, { title: 'Delete', confirmLabel: 'Confirm', requirePassword: true })
    expect(flat(wrapper.html())).toBe('Delete Password Cancel Confirm')
    expect(wrapper.find('[aria-label="Close"]').exists()).toBe(true)
  })

  it('keeps caller-supplied labels', () => {
    const wrapper = render(ConfirmModal, {
      title: 'Delete',
      confirmLabel: 'Go',
      requirePassword: true,
      passwordLabel: 'Current password',
      cancelLabel: 'Back',
    })
    expect(flat(wrapper.html())).toBe('Delete Current password Back Go')
  })
})

describe('settings search', () => {
  beforeEach(() => {
    mocks.resultCount = 3
  })

  it('matches the pre-conversion labels and count', async () => {
    const wrapper = render(SettingsSearch, { settings: undefined, modelValue: 'ab' })
    const input = wrapper.find('input')
    expect(input.attributes('aria-label')).toBe('Search settings')
    expect(input.attributes('placeholder')).toBe('Search settings')
    expect(wrapper.find('button[aria-label="Clear search"]').exists()).toBe(true)
    expect(wrapper.find('[role="listbox"]').attributes('aria-label')).toBe('Matching settings')
    expect(wrapper.find('[role="status"]').text()).toBe('3 settings')
  })

  it('shows the no-match message', () => {
    mocks.resultCount = 0
    const wrapper = render(SettingsSearch, { settings: undefined, modelValue: '  zz ' })
    expect(wrapper.find('[role="status"]').text()).toBe('No settings match “zz”')
  })

  it.each([
    [1, '1 setting'],
    [2, '2 settings'],
    [1234, '1234 settings'],
  ])('renders count %i with the pre-conversion wording', (n, expected) => {
    mocks.resultCount = n
    const wrapper = render(SettingsSearch, { settings: undefined, modelValue: 'ab' })
    expect(wrapper.find('[role="status"]').text()).toBe(expected)
  })

  it('uses the plural argument for the numeric count param', () => {
    expect(t('webui.settings.settings_search.count', { count: 1 }, 1)).toBe('1 setting')
    expect(t('webui.settings.settings_search.count', { count: 0 }, 0)).toBe('0 settings')
  })
})

describe('pinned collections field', () => {
  it('matches the pre-conversion text for a pinned row', () => {
    const wrapper = render(PinnedCollectionsField, {
      collections: [collection('1', 1)],
      modelValue: ['1'],
    })
    expect(flat(wrapper.html())).toBe('Col 1 1 post Choose collections')
    expect(wrapper.find('ol').attributes('aria-label')).toBe('Pinned collections, in order')
    const labels = wrapper.findAll('button').map((b) => b.attributes('aria-label'))
    expect(labels).toEqual(expect.arrayContaining(['Move Col 1 earlier', 'Move Col 1 later', 'Unpin Col 1']))
  })

  it('matches the pre-conversion empty states', () => {
    const none = render(PinnedCollectionsField, { collections: [], modelValue: [] })
    expect(flat(none.html())).toBe("You don't have any public collections yet. Go to your collections")
  })

  it.each(pluralCases)('renders post_count for %i like the old pluralize call', (n) => {
    const wrapper = render(PinnedCollectionsField, { collections: [collection('1', n)], modelValue: ['1'] })
    const old = `${formatCount(n)} ${n === 1 ? 'post' : 'posts'}`
    expect(wrapper.find('li .text-caption').text()).toBe(old)
  })
})

describe('pinned collections picker', () => {
  it.each(pluralCases)('renders post_count for %i like the old wording', (n) => {
    const wrapper = render(PinnedCollectionsPicker, { collections: [collection('1', n)], selected: [] })
    const old = n > 0 ? `${formatCount(n)} ${n === 1 ? 'post' : 'posts'}` : 'No posts yet'
    expect(flat(wrapper.find('li .text-caption').html())).toBe(old)
  })

  it('matches the pre-conversion text', () => {
    const wrapper = render(PinnedCollectionsPicker, { collections: [collection('1', 3)], selected: ['1'] })
    expect(flat(wrapper.html())).toBe(
      'Pin collections Pick up to 6. They show above the tabs on your profile, in the order you pick them. Col 1 3 posts 1 of 6 pinned Cancel Done',
    )
  })

  it.each([1, 2, 1234])('renders hidden_note for %i like the old wording', (n) => {
    const hidden = Array.from({ length: n }, (_, i) => collection(`h${i}`, 1, 'followers'))
    const wrapper = render(PinnedCollectionsPicker, { collections: hidden, selected: [] })
    const old = `Followers-only and draft collections can't be pinned, so ${n === 1 ? '1 is' : `${formatCount(n)} are`} hidden here.`
    expect(flat(wrapper.find('p.pb-3').html())).toBe(old)
  })

  it('omits the hidden note when nothing is hidden', () => {
    const wrapper = render(PinnedCollectionsPicker, { collections: [collection('1', 1)], selected: [] })
    expect(wrapper.find('p.pb-3').exists()).toBe(false)
    expect(t('webui.settings.pinned_collections.hidden_note', { count: '0' }, 0)).toContain('0 are hidden')
  })
})

describe('portfolio gallery modal', () => {
  it('matches the pre-conversion text', () => {
    mocks.collections!.value = [collection('1', 2)]
    const wrapper = render(PortfolioGalleryModal, { selected: ['1'], limit: 4 })
    expect(flat(wrapper.html())).toBe(
      'Galleries Each collection becomes a gallery on your portfolio. Only public collections can be added, and only your own posts in them are shown. Col 1 2 posts 1 of 4 Cancel Done',
    )
  })

  it.each(pluralCases)('renders post_count for %i like the old wording', (n) => {
    mocks.collections!.value = [collection('1', n)]
    const wrapper = render(PortfolioGalleryModal, { selected: [], limit: 4 })
    const old = `${formatCount(n)} ${n === 1 ? 'post' : 'posts'}`
    expect(wrapper.find('li .text-caption').text()).toBe(old)
  })

  it('shows the empty state', () => {
    mocks.collections!.value = []
    const wrapper = render(PortfolioGalleryModal, { selected: [], limit: 4 })
    expect(flat(wrapper.html())).toContain("You don't have any public collections yet.")
  })
})
