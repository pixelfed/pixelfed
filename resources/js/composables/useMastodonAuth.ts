import { useMutation, useQuery } from '@tanstack/vue-query'
import {
  fetchMastodonConfig,
  fetchMastodonDomains,
  mastodonPreflightUrl,
  requestMastodonRedirect,
} from '@/api/mastodonAuth'
import { keys } from '@/api/keys'
import { i18n } from '@/i18n'
export function useMastodonServers() {
  return useQuery({
    queryKey: keys.mastodonAuth(),
    queryFn: async () => {
      const [config, domains] = await Promise.all([fetchMastodonConfig(), fetchMastodonDomains()])
      return { config, domains }
    },
    staleTime: Infinity,
    retry: false,
  })
}

export function useMastodonRedirect() {
  return useMutation({
    mutationFn: async (domain: string) => {
      const res = await requestMastodonRedirect(domain)
      if (!res.ready) {
        throw new MastodonServerError(res.action)
      }
      window.location.assign(mastodonPreflightUrl(res.domain, res.dsh))
      return res
    },
  })
}

export class MastodonServerError extends Error {
  readonly action: 'incompatible_domain' | 'blocked_domain'

  constructor(action: 'incompatible_domain' | 'blocked_domain') {
    super(
      action === 'blocked_domain'
        ? i18n.global.t('webui.auth.start.server_blocked')
        : i18n.global.t('webui.auth.start.server_incompatible'),
    )
    this.action = action
  }
}

export function normalizeMastodonDomain(input: string): string | null {
  let value = input.trim().toLowerCase()
  value = value.replace(/^[a-z][a-z0-9+.-]*:\/\//, '')
  const at = value.lastIndexOf('@')
  if (at !== -1) {
    value = value.slice(at + 1)
  }
  value = value.split(/[/?#]/)[0] ?? ''
  if (value.length < 4 || !value.includes('.') || /\s/.test(value) || value.startsWith('.') || value.endsWith('.')) {
    return null
  }
  return value
}
