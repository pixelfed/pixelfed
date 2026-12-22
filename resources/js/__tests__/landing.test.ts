import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import LandingCount from '@/components/landing/LandingCount.vue'
import LandingFooter from '@/components/landing/LandingFooter.vue'
import LandingPhotoTile from '@/components/landing/LandingPhotoTile.vue'
import { i18n } from '@/i18n'
import { formatCount } from '@/utils/format'
const t = i18n.global.t
const stubs = { RouterLink: { template: '<a><slot /></a>' }, AppIcon: true }
describe('landing text matches the pre-conversion wording', () => {
  it('renders the footer links', () => {
    const wrapper = mount(LandingFooter, {
      props: { domain: 'pixelfed.test' },
      global: { plugins: [i18n], stubs },
    })
    expect(wrapper.text()).toBe('pixelfed.testAboutHelpTermsPrivacyLanguage')
    expect(wrapper.find('nav').attributes('aria-label')).toBe('Footer')
  })
})
describe('landing plural messages', () => {
  const counted: Array<[string, string, string, string]> = [
    ['webui.landing.members', '0 members', '1 member', '2 members'],
    ['webui.landing.posts', '0 posts', '1 post', '2 posts'],
    ['webui.landing.likes', '0 likes', '1 like', '2 likes'],
  ]
  it.each(counted)('%s has zero, singular and plural forms', (key, zero, one, many) => {
    for (const [count, expected] of [
      [0, zero],
      [1, one],
      [2, many],
    ] as const) {
      expect(t(key, { count: formatCount(count) }, count)).toBe(expected)
    }
  })
  it.each(counted)('%s renders through the count component', (key, zero, one, many) => {
    for (const [count, expected] of [
      [0, zero],
      [1, one],
      [2, many],
    ] as const) {
      const wrapper = mount(LandingCount, { props: { keypath: key, count }, global: { plugins: [i18n] } })
      expect(wrapper.text()).toBe(expected)
    }
  })
  it('pluralizes the popular photo threshold', () => {
    const key = 'webui.landing.popular_min_likes'
    expect(t(key, { count: formatCount(0) }, 0)).toBe('Public photos with 0 or more likes')
    expect(t(key, { count: formatCount(1) }, 1)).toBe('Public photos with 1 or more like')
    expect(t(key, { count: formatCount(5) }, 5)).toBe('Public photos with 5 or more likes')
  })
  it('pluralizes the photo label', () => {
    const photo = (likes: number) => ({ acct: 'amy', id: '1', name: 'Amy', src: '/a.jpg', alt: '', likes })
    const label = (likes: number) =>
      mount(LandingPhotoTile, { props: { photo: photo(likes) as never }, global: { plugins: [i18n], stubs } })
        .find('a')
        .attributes('aria-label')
    expect(label(0)).toBe('Photo by Amy, 0 likes')
    expect(label(1)).toBe('Photo by Amy, 1 like')
    expect(label(1200)).toBe('Photo by Amy, 1,200 likes')
  })
})
