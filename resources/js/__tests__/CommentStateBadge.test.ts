import { mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h, nextTick } from 'vue'
import { createMemoryHistory, createRouter } from 'vue-router'
import CommentStateBadge from '@/components/CommentStateBadge.vue'
import { provideCommentProtection } from '@/composables/useCommentPostOwner'
import type { Account, Status } from '@/types/pixelfed'

vi.mock('@/components/Avatar.vue', () => ({ default: { name: 'Avatar', render: () => null } }))

const owner = {
  id: '7',
  username: 'earth',
  acct: 'earth@pixelfed.social',
  display_name: 'Earth',
  avatar: '',
  followers_count: 0,
  following_count: 0,
  statuses_count: 0,
} as Account

function comment(state: Status['comment_state'], at: string | null = null): Status {
  return { id: '9', content: 'first!!', comment_state: state, comment_state_at: at } as Status
}

function router() {
  return createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', component: { render: () => null } },
      { path: '/:username', name: 'profile', component: { render: () => null } },
    ],
  })
}

function host(status: Status, protect = true) {
  return defineComponent({
    setup() {
      provideCommentProtection(() => (protect ? { rootId: '1', owner: 'earth@pixelfed.social', account: owner } : null))
      return () => h(CommentStateBadge, { comment: status })
    },
  })
}

afterEach(() => {
  document.body.innerHTML = ''
})

describe('CommentStateBadge', () => {
  it('shows a short pill that still reads in full', () => {
    const wrapper = mount(host(comment('removed')), { global: { plugins: [router()] } })
    const button = wrapper.get('button')
    expect(button.text()).toBe('Removed')
    expect(button.attributes('aria-label')).toBe('Removed by earth@pixelfed.social. Only you can see this.')
    expect(button.attributes('aria-expanded')).toBe('false')
    expect(button.attributes('data-comment-state')).toBe('removed')
    wrapper.unmount()
  })

  it('opens the owner card on click and closes it on a second click', async () => {
    const wrapper = mount(host(comment('declined', new Date(Date.now() - 2 * 3600_000).toISOString())), {
      global: { plugins: [router()] },
      attachTo: document.body,
    })
    const button = wrapper.get('button')
    await button.trigger('click')
    await nextTick()
    expect(button.attributes('aria-expanded')).toBe('true')
    const card = document.body.querySelector('[data-comment-state-card]')
    expect(card?.textContent).toContain('Earth')
    expect(card?.textContent).toContain('@earth@pixelfed.social')
    expect(card?.textContent).toContain("Didn't let your comment in")
    expect(card?.textContent).toContain('2 hours ago · only you can see it')
    await button.trigger('click')
    await nextTick()
    expect(button.attributes('aria-expanded')).toBe('false')
    expect(document.body.querySelector('[data-comment-state-card]')).toBeNull()
    wrapper.unmount()
  })

  it('names the author when the post owner is unknown', async () => {
    const wrapper = mount(host(comment('pending'), false), {
      global: { plugins: [router()] },
      attachTo: document.body,
    })
    const button = wrapper.get('button')
    expect(button.attributes('aria-label')).toBe('Waiting for the author. Only you can see this.')
    await button.trigger('click')
    await nextTick()
    const card = document.body.querySelector('[data-comment-state-card]')
    expect(card?.textContent).toContain("The author hasn't let your comment in yet")
    expect(card?.textContent).not.toContain('@')
    wrapper.unmount()
  })

  it('renders nothing for a withdrawn comment', () => {
    const wrapper = mount(host(comment('withdrawn')), { global: { plugins: [router()] } })
    expect(wrapper.find('button').exists()).toBe(false)
    wrapper.unmount()
  })
})
