import { QueryClient, VueQueryPlugin } from '@tanstack/vue-query'
import { flushPromises } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'
import { EMPTY_LANDING } from '@/api/instance'
import { keys } from '@/api/keys'
import { i18n, setLocale } from '@/i18n'
import LandingPage from '@/pages/LandingPage.vue'
import { mountWithI18n } from './helpers/i18n'
function mountPage() {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false, staleTime: Infinity } } })
  client.setQueryData(keys.landing(), EMPTY_LANDING)
  client.setQueryData(keys.instance(), {
    uri: 'pixelfed.test',
    registrations: true,
    rules: [],
    stats: { user_count: 12, status_count: 34 },
  })
  const stub = { template: '<div />' }
  const router = createRouter({
    history: createMemoryHistory(),
    routes: ['/', '/about', '/terms', '/privacy'].map((path) => ({
      path,
      name: path === '/' ? 'home' : path.slice(1),
      component: stub,
    })),
  })
  return mountWithI18n(LandingPage, {
    global: { plugins: [router, [VueQueryPlugin, { queryClient: client }]] },
  })
}
beforeEach(async () => {
  await setLocale('de-DE')
})
afterEach(async () => {
  await setLocale('en-US')
  document.documentElement.removeAttribute('lang')
  document.documentElement.removeAttribute('dir')
})
describe('LandingPage in de-DE', () => {
  it('renders German copy and no raw keys', async () => {
    const wrapper = mountPage()
    await flushPromises()
    const text = wrapper.text()
    expect(text).toContain('Konto erstellen')
    expect(text).toContain('Anmelden')
    expect(text).toContain('Nutzungsbedingungen')
    expect(text).toContain('Datenschutz')
    expect(text).not.toMatch(/\blanding\.[a-z]+\.[A-Za-z]+/)
    expect(text).not.toContain('Log in')
    expect(i18n.global.locale.value).toBe('de-DE')
  })
})
