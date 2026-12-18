import { describe, expect, it } from 'vitest'
import { defineComponent, h } from 'vue'
import { useI18n } from '@/i18n'
import { mountWithI18n } from './helpers/i18n'

const Probe = defineComponent({
  setup() {
    const { t } = useI18n()
    return () => h('button', t('auth.login.submit'))
  },
})

describe('mountWithI18n', () => {
  it('renders translated text from the installed i18n instance', () => {
    const wrapper = mountWithI18n(Probe)
    expect(wrapper.text()).toBe('Log in')
  })
})
