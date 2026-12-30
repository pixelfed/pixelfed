import { QueryClient } from '@tanstack/vue-query'
import { describe, expect, it } from 'vitest'
import { keys } from '@/api/keys'
import { setDiscoverInNav } from '@/composables/useNavItems'
import type { Account } from '@/types/pixelfed'

describe('setDiscoverInNav', () => {
  it('updates the signed in account', () => {
    const client = new QueryClient()
    client.setQueryData(keys.session(), { id: '1', username: 'wren', discover_in_nav: false } as Account)

    setDiscoverInNav(client, true)

    expect(client.getQueryData<Account>(keys.session())?.discover_in_nav).toBe(true)
  })

  it('leaves a signed out session alone', () => {
    const client = new QueryClient()
    client.setQueryData(keys.session(), null)

    setDiscoverInNav(client, true)

    expect(client.getQueryData(keys.session())).toBeNull()
  })
})
