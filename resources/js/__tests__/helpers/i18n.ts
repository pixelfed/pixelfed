import { mount, type ComponentMountingOptions } from '@vue/test-utils'
import { createApp, defineComponent, h, type Component } from 'vue'
import { i18n } from '@/i18n'

export function mountWithI18n<T extends Component>(
  component: T,
  options: ComponentMountingOptions<T> = {} as ComponentMountingOptions<T>,
) {
  const global = options.global ?? {}
  return mount(component, {
    ...options,
    global: { ...global, plugins: [i18n, ...(global.plugins ?? [])] },
  } as ComponentMountingOptions<T>)
}

export function runWithI18n<R>(fn: () => R): R {
  let result!: R
  const app = createApp(
    defineComponent({
      setup() {
        result = fn()
        return () => h('div')
      },
    }),
  )
  app.use(i18n)
  app.mount(document.createElement('div'))
  app.unmount()
  return result
}
