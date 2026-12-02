import { appConfig } from './config'

export function appPath(fullPath: string): string {
  const base = appConfig.base.replace(/\/+$/, '')
  return `${base}${fullPath.startsWith('/') ? fullPath : `/${fullPath}`}`
}

export function loginUrl(fullPath?: string): string {
  if (!fullPath) {
    return '/login'
  }
  const next = appPath(fullPath)
  return next === '/' ? '/login' : `/login?next=${encodeURIComponent(next)}`
}

export function redirectToLogin(fullPath?: string): void {
  window.location.assign(loginUrl(fullPath))
}

let leavingForSudo = false

export function redirectToSudo(): void {
  if (leavingForSudo) {
    return
  }
  leavingForSudo = true
  const here = `${window.location.pathname}${window.location.search}`
  window.location.assign(`/i/auth/sudo?redirect=${encodeURIComponent(here)}`)
}
