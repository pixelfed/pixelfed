const el = document.getElementById('app')

export const appConfig = {
  base: el?.dataset.base || '/',
  name: el?.dataset.name || 'Pixelfed',
  domain: el?.dataset.domain || window.location.host,
  guest: el?.dataset.guest === '1',
  landing: el?.dataset.landing || 'gallery',
  welcome: el?.dataset.welcome === '1',
  remoteKits: el?.dataset.remoteKits === '1',
  intents: el?.dataset.intents === '1',
  build: el?.dataset.build || '',
  storyLinkFollowers: Number(el?.dataset.storyLinkFollowers ?? 1000) || 0,
  reduceMotion: el?.dataset.reduceMotion === '1',
  staticHeader: el?.dataset.staticHeader === '1',
  staticHeaderLocked: el?.dataset.staticHeaderLocked === '1',
}

export function pageTitle(title?: string | null): string {
  return title ? `${title} · ${appConfig.name}` : appConfig.name
}
