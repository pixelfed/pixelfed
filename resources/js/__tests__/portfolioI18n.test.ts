import { mount } from '@vue/test-utils'
import { afterEach, describe, expect, it } from 'vitest'
import { defineComponent } from 'vue'
import { i18n, setLocale } from '@/i18n'
const Probe = defineComponent({
  template: '<div><h1>{{ $t("helpcenter.helpcenter") }}</h1></div>',
})
describe('portfolio i18n', () => {
  afterEach(async () => {
    await setLocale('en-US')
  })
  it('renders a translated string with i18n installed', async () => {
    const wrapper = mount(Probe, { global: { plugins: [i18n] } })
    expect(wrapper.text()).toBe('Help Center')
  })
  it('follows the document language', async () => {
    document.documentElement.lang = 'de-DE'
    await setLocale(document.documentElement.lang)
    const wrapper = mount(Probe, { global: { plugins: [i18n] } })
    expect(wrapper.text()).toBe(i18n.global.t('helpcenter.helpcenter'))
    expect(i18n.global.locale.value).toBe('de-DE')
  })
})
