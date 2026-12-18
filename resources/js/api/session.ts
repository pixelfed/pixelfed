import { isAxiosError } from 'axios'
import { applyAccountLocale } from '@/i18n'
import { appConfig } from '@/lib/config'
import { getJson, http } from '@/lib/http'
import type { Account } from '@/types/pixelfed'
import { keys } from './keys'

export async function fetchSession(): Promise<Account | null> {
  if (appConfig.guest) {
    return null
  }
  try {
    const account = await getJson<Account>('/api/v1/accounts/verify_credentials?_pe=1', { skipAuthRedirect: true })
    void applyAccountLocale(account)
    return account
  } catch (error) {
    if (isAxiosError(error) && [401, 403].includes(error.response?.status ?? 0)) {
      return null
    }
    throw error
  }
}

export const sessionQuery = {
  queryKey: keys.session(),
  queryFn: fetchSession,
  staleTime: 5 * 60_000,
  retry: false,
}

export async function logout(): Promise<void> {
  await http.post('/logout', undefined, { skipAuthRedirect: true })
}
