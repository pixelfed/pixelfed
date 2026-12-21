import { QueryClient, VueQueryPlugin } from '@tanstack/vue-query'
import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import type { AccountSettings } from '@/types/settings'

const settings: AccountSettings = {
  username: 'alice',
  pronouns: [],
  pronoun_options: [],
  pronoun_limit: 4,
  language: 'en-US',
  languages: [
    { code: 'en-US', name: 'English (United States)', native_name: 'English (United States)' },
    { code: 'de-DE', name: 'German (Germany)', native_name: 'Deutsch (Deutschland)' },
  ],
  post_language: null,
  has_custom_avatar: false,
  storage: null,
  aliases_enabled: false,
  migration_enabled: false,
  can_delete: true,
}

const update = vi.fn()

vi.mock('@/api/settings', () => ({
  fetchAccountSettings: () => Promise.resolve({ ...settings }),
  updateAccountSettings: (input: Partial<AccountSettings>) => update(input),
}))

vi.mock('@/components/Settings/SettingsPage.vue', () => ({ default: { template: '<div><slot /></div>' } }))

const { i18n, setLocale } = await import('@/i18n')
const { default: LanguagePage } = await import('@/pages/settings/language.vue')

async function mountPage() {
  const queryClient = new QueryClient({ defaultOptions: { queries: { retry: false }, mutations: { retry: false } } })
  const wrapper = mount(LanguagePage, { global: { plugins: [[VueQueryPlugin, { queryClient }], i18n] } })
  await flushPromises()
  return wrapper
}

beforeEach(async () => {
  update.mockReset()
  await setLocale('en-US')
  document.documentElement.lang = 'en-US'
})

afterEach(async () => {
  await setLocale('en-US')
})

describe('setLocale', () => {
  it('keeps the html lang attribute in step', async () => {
    await setLocale('de-DE')
    expect(document.documentElement.lang).toBe('de-DE')

    await setLocale('en-US')
    expect(document.documentElement.lang).toBe('en-US')
  })
})

describe('language settings', () => {
  it('switches the interface language once the change is saved', async () => {
    update.mockResolvedValue({ ...settings, language: 'de-DE' })
    const wrapper = await mountPage()

    await wrapper.get('#settings-language').setValue('de-DE')
    await flushPromises()

    expect(update).toHaveBeenCalledWith({ language: 'de-DE' })
    expect(i18n.global.locale.value).toBe('de-DE')
    expect(document.documentElement.lang).toBe('de-DE')
  })

  it('keeps the current language when saving fails', async () => {
    update.mockRejectedValue(new Error('nope'))
    const wrapper = await mountPage()

    await wrapper.get('#settings-language').setValue('de-DE')
    await flushPromises()

    expect(i18n.global.locale.value).toBe('en-US')
    expect(document.documentElement.lang).toBe('en-US')
  })

  it('does not switch when only the post language changes', async () => {
    update.mockResolvedValue({ ...settings, post_language: 'fr' })
    const wrapper = await mountPage()

    await wrapper.get('#settings-post-language').setValue('fr')
    await flushPromises()

    expect(update).toHaveBeenCalledWith({ post_language: 'fr' })
    expect(i18n.global.locale.value).toBe('en-US')
  })
})
