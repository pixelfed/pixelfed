import { appConfig } from './config'
import { openRemoteInteraction, type RemoteRequest } from './remoteInteraction'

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

export function loginHereUrl(): string {
  const here = `${window.location.pathname}${window.location.search}`
  return here === '/' ? '/login' : `/login?next=${encodeURIComponent(here)}`
}

export function requireSignIn(remote?: RemoteRequest): boolean {
  if (!appConfig.guest) {
    return true
  }
  if (remote && openRemoteInteraction(remote)) {
    return false
  }
  window.location.assign(loginHereUrl())
  return false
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
