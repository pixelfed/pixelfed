import { mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h, nextTick } from 'vue'
import { createMemoryHistory, createRouter, type Router } from 'vue-router'

async function setup(path: string) {
  vi.resetModules()
  const { useTagNsfw } = await import('@/composables/useTagNsfw')
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [{ path: '/discover/tags/:name', component: { render: () => null } }],
  })
  await router.push(path)
  await router.isReady()
  let api!: ReturnType<typeof useTagNsfw>
  const host = defineComponent({
    setup() {
      api = useTagNsfw()
      return () => h('div')
    },
  })
  const wrapper = mount(host, { global: { plugins: [router] } })
  return { api, router, wrapper }
}

async function settle(router: Router) {
  await nextTick()
  await router.isReady()
  await new Promise((resolve) => setTimeout(resolve, 0))
}

beforeEach(() => {
  localStorage.clear()
})

afterEach(() => {
  localStorage.clear()
})

describe('useTagNsfw', () => {
  it('hides NSFW posts by default', async () => {
    const { api, wrapper } = await setup('/discover/tags/harbor')
    expect(api.show.value).toBe(false)
    wrapper.unmount()
  })

  it('remembers the choice and puts it in the address', async () => {
    const { api, router, wrapper } = await setup('/discover/tags/harbor')
    api.setShow(true)
    await settle(router)
    expect(localStorage.getItem('pf:tags-nsfw')).toBe('on')
    expect(router.currentRoute.value.query.nsfw).toBe('1')
    expect(api.show.value).toBe(true)

    api.setShow(false)
    await settle(router)
    expect(localStorage.getItem('pf:tags-nsfw')).toBeNull()
    expect(router.currentRoute.value.query.nsfw).toBeUndefined()
    expect(api.show.value).toBe(false)
    wrapper.unmount()
  })

  it('adds the address parameter when the choice was saved before', async () => {
    localStorage.setItem('pf:tags-nsfw', 'on')
    const { api, router, wrapper } = await setup('/discover/tags/harbor')
    api.syncParam()
    await settle(router)
    expect(router.currentRoute.value.query.nsfw).toBe('1')
    wrapper.unmount()
  })

  it('follows a shared link without saving it', async () => {
    const { api, wrapper } = await setup('/discover/tags/harbor?nsfw=1')
    expect(api.show.value).toBe(true)
    expect(localStorage.getItem('pf:tags-nsfw')).toBeNull()
    wrapper.unmount()
  })
})
