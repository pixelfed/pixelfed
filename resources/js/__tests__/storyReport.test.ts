import { VueQueryPlugin } from '@tanstack/vue-query'
import { mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { computed, defineComponent, h, ref } from 'vue'
import { createMemoryHistory, createRouter } from 'vue-router'
import StoryViewer from '@/components/StoryViewer.vue'
import type { StoryNode } from '@/types/stories'

const node = ref<StoryNode | null>(null)

vi.mock('@/lib/http', async (original) => ({
  ...(await original<typeof import('@/lib/http')>()),
  getJson: () => new Promise(() => undefined),
}))
vi.mock('@/components/Avatar.vue', () => ({ default: { name: 'Avatar', render: () => null } }))
vi.mock('@/components/ReportModal.vue', () => ({
  default: defineComponent({
    name: 'ReportModal',
    props: { objectType: String, objectId: String, name: String },
    emits: ['close'],
    render() {
      return h('div', { 'data-report': `${this.objectType}:${this.objectId}:${this.name}` })
    },
  }),
}))
vi.mock('@/composables/useStoryViewer', () => {
  const mutation = () => ({ isPending: ref(false), isError: ref(false), mutate: vi.fn(), reset: vi.fn() })
  const query = () => ({ data: ref(undefined), isPending: ref(false), isError: ref(false), hasNextPage: ref(false) })
  return {
    useStoryViewer: () => ({
      node,
      item: computed(() => node.value?.stories[0] ?? null),
      itemIndex: ref(0),
      previousNode: ref(null),
      nextNode: ref(null),
      close: vi.fn(),
      dismiss: vi.fn(),
      next: vi.fn(),
      previous: vi.fn(),
      jump: vi.fn(),
      markSeen: vi.fn(),
      reply: mutation(),
      remove: mutation(),
      vote: mutation(),
    }),
    useStoryViewers: query,
    useStoryPollVoters: query,
  }
})

function story(isAuthor: boolean): StoryNode {
  return {
    id: '7',
    username: 'mara',
    username_acct: 'mara',
    avatar: '',
    url: '',
    local: true,
    is_author: isAuthor,
    seen: false,
    stories: [
      {
        id: '42',
        type: 'photo',
        url: 'https://pixelfed.test/story.jpg',
        duration: 5,
        viewed: true,
        can_reply: false,
        created_at: '2026-12-01T00:00:00Z',
      },
    ],
  } as unknown as StoryNode
}

function viewer(isAuthor: boolean) {
  node.value = story(isAuthor)
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', component: { render: () => null } },
      { path: '/:username', name: 'profile', component: { render: () => null } },
    ],
  })
  return mount(StoryViewer, { global: { plugins: [router, VueQueryPlugin] }, attachTo: document.body })
}

afterEach(() => {
  document.body.innerHTML = ''
})

describe('reporting a story', () => {
  it('opens the report form for the story on screen', async () => {
    const wrapper = viewer(false)
    const button = document.querySelector<HTMLButtonElement>('[data-story-report]')
    expect(button?.getAttribute('aria-label')).toBe('Report story')

    button?.click()
    await wrapper.vm.$nextTick()

    expect(document.querySelector('[data-report]')?.getAttribute('data-report')).toBe('story:42:mara')
    wrapper.unmount()
  })

  it('has no report button on your own story', () => {
    const wrapper = viewer(true)
    expect(document.querySelector('[data-story-report]')).toBeNull()
    wrapper.unmount()
  })
})
