import { readonly, ref } from 'vue'

export type GroupsStartTab = 'feed' | 'yours' | 'discover'

export const GROUPS_START_TABS: readonly GroupsStartTab[] = ['discover', 'feed', 'yours']

const START_KEY = 'pf:groups:start'
const HIDE_JOINED_KEY = 'pf:groups:hide-joined'

function readStart(): GroupsStartTab {
  try {
    const value = localStorage.getItem(START_KEY)
    return GROUPS_START_TABS.find((tab) => tab === value) ?? 'discover'
  } catch {
    return 'discover'
  }
}

function readHideJoined(): boolean {
  try {
    return localStorage.getItem(HIDE_JOINED_KEY) === '1'
  } catch {
    return false
  }
}

const start = ref<GroupsStartTab>(readStart())
const hideJoined = ref(readHideJoined())

function setStart(value: GroupsStartTab) {
  start.value = value
  try {
    localStorage.setItem(START_KEY, value)
  } catch {}
}

function setHideJoined(value: boolean) {
  hideJoined.value = value
  try {
    if (value) {
      localStorage.setItem(HIDE_JOINED_KEY, '1')
    } else {
      localStorage.removeItem(HIDE_JOINED_KEY)
    }
  } catch {}
}

/**
 * Groups choices saved in this browser: the tab Groups opens on, and whether Discover leaves out groups you're in.
 */
export function useGroupsPrefs() {
  return {
    start: readonly(start),
    hideJoined: readonly(hideJoined),
    setStart,
    setHideJoined,
  }
}
