import { mount } from '@vue/test-utils'
import { afterEach, describe, expect, it } from 'vitest'
import { i18n, setLocale } from '@/i18n'
import GalleryNav from '@/portfolio/components/GalleryNav.vue'
import SlideshowLayout from '@/portfolio/components/layouts/SlideshowLayout.vue'
import PhotoTile from '@/portfolio/components/PhotoTile.vue'
import PortfolioPostView from '@/portfolio/components/PortfolioPostView.vue'
import DarkroomTemplate from '@/portfolio/components/templates/DarkroomTemplate.vue'
import { cvLabel, portfolioLinks, type PortfolioViewModel } from '@/portfolio/model'
import type { PortfolioDisplaySettings, PortfolioPost } from '@/portfolio/types'

const t = i18n.global.t

const stubs = {
  PfIcon: true,
  PfRoot: { template: '<div><slot /></div>' },
  PfText: { props: ['text'], template: '<span>{{ text }}</span>' },
  PortfolioFooter: true,
  PortfolioStatement: true,
  PostFeed: true,
  PhotoTile: true,
}

const flat = (html: string) =>
  html
    .replace(/<[^>]*>/g, ' ')
    .replace(/\s+/g, ' ')
    .trim()

function settings(over: Partial<PortfolioDisplaySettings> = {}): PortfolioDisplaySettings {
  return {
    template: 'darkroom',
    layout: 'grid',
    columns: 3,
    shape: 'square',
    spacing: 'small',
    theme: 'light',
    colors: { background: '#fff', text: '#000', accent: '#00f' },
    font: 'sans',
    title: null,
    tagline: null,
    statement: null,
    cv: null,
    cv_label: null,
    source: 'recent',
    sensitive: 'blur',
    show_avatar: true,
    show_bio: true,
    show_captions: true,
    show_license: true,
    show_location: true,
    show_date: true,
    show_link: true,
    show_profile_button: true,
    show_website: true,
    rss_enabled: true,
    show_rss_button: true,
    ...over,
  }
}

function post(over: Partial<PortfolioPost> = {}): PortfolioPost {
  return {
    id: '1',
    url: 'https://example.test/p/1',
    created_at: null,
    caption: null,
    sensitive: false,
    spoiler_text: null,
    place: null,
    license: null,
    media: [
      {
        id: 'm1',
        type: 'image',
        url: '/a.jpg',
        preview_url: '/a.jpg',
        blurhash: null,
        width: 10,
        height: 10,
        description: null,
      },
    ],
    ...over,
  }
}

function model(over: Partial<PortfolioViewModel> = {}, s: Partial<PortfolioDisplaySettings> = {}): PortfolioViewModel {
  return {
    account: {
      id: '1',
      username: 'ada',
      display_name: 'Ada',
      avatar: null,
      bio: null,
      website: 'https://ada.test',
      url: null,
      emojis: [],
    },
    settings: settings(s),
    galleries: [{ id: 'g1', title: 'Street', description: null, cover: null }],
    cover: null,
    urls: { portfolio: '/', profile: 'https://example.test/ada', rss: 'https://example.test/rss', app: '/app' },
    galleryId: null,
    posts: [post()],
    loading: false,
    done: true,
    interactive: false,
    ...over,
  }
}

afterEach(async () => {
  await setLocale('en-US')
})

describe('portfolio model helpers', () => {
  it('keeps the original link labels', () => {
    const base = model({}, { cv: 'x' })
    const links = portfolioLinks({ ...base, urls: { ...base.urls, profile: '/ada' } })
    expect(links.map((l) => [l.key, l.label])).toEqual([
      ['profile', 'Profile'],
      ['website', 'Website'],
      ['cv', 'CV'],
      ['rss', 'RSS'],
    ])
  })

  it('uses the handle for the profile link when one exists', () => {
    expect(portfolioLinks(model())[0].label).toBe('@ada@example.test')
  })

  it('falls back to CV and honours a custom label', () => {
    expect(cvLabel({ cv_label: null })).toBe('CV')
    expect(cvLabel({ cv_label: '   ' })).toBe('CV')
    expect(cvLabel({ cv_label: ' Résumé ' })).toBe('Résumé')
  })
})

describe('gallery navigation', () => {
  it('keeps the original labels', () => {
    const wrapper = mount(GalleryNav, { props: { model: model() }, global: { plugins: [i18n] } })
    expect(wrapper.find('nav').attributes('aria-label')).toBe('Galleries')
    expect(flat(wrapper.html())).toBe('All work Street')
  })

  it('accepts a custom first label', () => {
    const wrapper = mount(GalleryNav, { props: { model: model(), allLabel: 'All' }, global: { plugins: [i18n] } })
    expect(flat(wrapper.html())).toBe('All Street')
  })
})

describe('photo tile', () => {
  const label = (p: PortfolioPost) =>
    mount(PhotoTile, { props: { post: p, gallery: null }, global: { plugins: [i18n], stubs } })
  it('labels photos, videos and sensitive posts like before', () => {
    expect(label(post()).find('a').attributes('aria-label')).toBe('Photo')
    const video = post()
    video.media[0].type = 'video'
    expect(label(video).find('a').attributes('aria-label')).toBe('Video')
    const sensitive = label(post({ sensitive: true }))
    expect(sensitive.find('a').attributes('aria-label')).toBe('Photo, sensitive')
    expect(flat(sensitive.html())).toBe('Sensitive')
  })
})

describe('slideshow layout', () => {
  const mountSlides = (posts: PortfolioPost[], start = 0) =>
    mount(SlideshowLayout, {
      props: { posts, gallery: null, done: true, start },
      global: { plugins: [i18n], stubs },
    })

  it('keeps the original wording', () => {
    const wrapper = mountSlides([post({ id: '1', caption: 'One' }), post({ id: '2' }), post({ id: '3' })])
    expect(wrapper.find('section').attributes('aria-label')).toBe('Slideshow')
    expect(flat(wrapper.find('p').html())).toBe('1 of 3 · One')
    const labels = wrapper.findAll('button').map((b) => b.attributes('aria-label'))
    expect(labels).toContain('Next photo')
    expect(labels).toContain('Previous photo')
  })

  it('shows the sensitive prompt', () => {
    const wrapper = mountSlides([post({ sensitive: true })])
    expect(flat(wrapper.html())).toContain('Sensitive content Show')
  })
})

describe('post view', () => {
  const detail = (p: PortfolioPost) => ({ gallery: null, post: p, previous_id: null, next_id: '2' })
  const view = (p: PortfolioPost, m = model()) =>
    mount(PortfolioPostView, { props: { model: m, detail: detail(p) }, global: { plugins: [i18n], stubs } })

  it('keeps the original detail labels and buttons', () => {
    const second = post().media[0]
    const p = post({
      created_at: '2024-03-05T12:00:00Z',
      place: { name: 'Oslo', country: 'Norway' },
      license: { title: 'CC BY', url: null },
      media: [second, { ...second, id: 'm2' }],
    })
    const wrapper = view(p, model({ posts: [post({ id: '9' })] }))
    const text = flat(wrapper.html())
    expect(text).toContain('Posted')
    expect(text).toContain('Location Oslo, Norway')
    expect(text).toContain('License CC BY')
    expect(text).toContain('View on Pixelfed')
    expect(text).toContain('More from Ada')
    const labels = wrapper.findAll('[aria-label]').map((el) => el.attributes('aria-label'))
    expect(labels).toEqual(
      expect.arrayContaining([
        'Previous post',
        'Next post',
        'Previous photo',
        'Next photo',
        'Photos in this post',
        'Photo 1, selected',
        'Photo 2',
      ]),
    )
  })

  it('shows the sensitive cover and the copy button text', () => {
    const wrapper = view(post({ sensitive: true }))
    const text = flat(wrapper.html())
    expect(text).toContain('Sensitive content Show')
    expect(text).not.toContain('Copy link')
  })

  it('shows the gallery title in the more-from heading', () => {
    const m = model({ posts: [post({ id: '9' })] })
    const wrapper = mount(PortfolioPostView, {
      props: { model: m, detail: { gallery: 'g1', post: post(), previous_id: null, next_id: null } },
      global: { plugins: [i18n], stubs },
    })
    expect(flat(wrapper.find('h2').html())).toBe('More from Street')
  })
})

describe('darkroom template', () => {
  const base = model({}, { cv: 'x' })
  const relativeProfile = { ...base, urls: { ...base.urls, profile: '/ada' } }
  it('keeps the original header and link labels', () => {
    const wrapper = mount(DarkroomTemplate, {
      props: { model: relativeProfile },
      global: { plugins: [i18n], stubs: { ...stubs, GalleryNav } },
    })
    expect(flat(wrapper.find('header').html())).toBe('Ada All Street Slideshow')
    const links = wrapper.findAll('[data-portfolio-link]')
    expect(links.map((a) => a.attributes('aria-label'))).toEqual(['Profile', 'Website', 'CV', 'RSS feed'])
  })
})

describe('portfolio messages', () => {
  it('uses no plural forms in this batch', () => {
    const block = i18n.global.getLocaleMessage('en-US') as {
      webui: { portfolio: Record<string, Record<string, string>> }
    }
    const forms = Object.values(block.webui.portfolio).flatMap((section) => Object.values(section))
    expect(forms.length).toBeGreaterThan(0)
    expect(forms.filter((text) => text.includes('|'))).toEqual([])
  })

  it('interpolates the count-free messages', () => {
    expect(t('webui.portfolio.slideshow_layout.position', { current: 2, total: 1234 })).toBe('2 of 1234')
    expect(t('webui.portfolio.portfolio_post_view.more_from', { name: 'Ada' })).toBe('More from Ada')
    expect(t('webui.portfolio.portfolio_footer.profile_link', { username: 'ada', host: 'x.test' })).toBe(
      'ada on x.test',
    )
  })

  it('falls back to en-US for another locale', async () => {
    await setLocale('de-DE')
    expect(i18n.global.locale.value).toBe('de-DE')
    expect(t('webui.portfolio.gallery_nav.label')).toBe('Galleries')
    expect(t('webui.portfolio.model.cv_label')).toBe('CV')
    const wrapper = mount(GalleryNav, { props: { model: model() }, global: { plugins: [i18n] } })
    expect(wrapper.find('nav').attributes('aria-label')).toBe('Galleries')
  })
})
