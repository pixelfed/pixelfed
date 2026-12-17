import { ref } from 'vue'

export type ProfileView = 'layout' | 'feed'

const chosen = ref<ProfileView>('layout')

export function useProfileView() {
  function setView(value: ProfileView) {
    chosen.value = value
  }

  return { view: chosen, setView }
}
