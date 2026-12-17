import { onBeforeUnmount, readonly, ref, toValue, watchEffect, type MaybeRefOrGetter } from 'vue'

const active = ref(false)

export function useImmersive(when: MaybeRefOrGetter<boolean>) {
  watchEffect(() => {
    active.value = toValue(when)
  })
  onBeforeUnmount(() => {
    active.value = false
  })
}

export function useImmersiveState() {
  return readonly(active)
}
