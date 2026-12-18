import type { Plugin } from 'vite'

const frontendFile = /[\\/]lang[\\/][^\\/]+[\\/]frontend\.json(?:\?.*)?$/

export function dropEmptyMessages(): Plugin {
  return {
    name: 'drop-empty-messages',
    enforce: 'pre',
    transform(code, id) {
      if (!frontendFile.test(id)) return null
      const messages = JSON.parse(code) as Record<string, string>
      const kept = Object.fromEntries(Object.entries(messages).filter(([, value]) => value !== ''))
      return { code: JSON.stringify(kept), map: null }
    },
  }
}
