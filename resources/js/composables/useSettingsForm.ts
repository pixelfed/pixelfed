import { computed, inject, provide, type InjectionKey, type Ref } from 'vue'
import type { AdminSettings } from '@/types/admin'

export type SettingsForm = Omit<AdminSettings, 'banner' | 'brand' | 'options' | 'email' | 'changed'>

interface SettingsContext {
  form: Ref<SettingsForm>
  base: Ref<SettingsForm>
  data: Ref<AdminSettings>
  options: Ref<AdminSettings['options']>
  showNotice: (message: string) => void
}

const KEY: InjectionKey<SettingsContext> = Symbol('settings-form')

export function provideSettingsForm(context: SettingsContext) {
  provide(KEY, context)
}

export function useSettingsForm(): SettingsContext {
  const context = inject(KEY)
  if (!context) {
    throw new Error('The settings form is missing.')
  }
  return context
}

export function inRange(value: number, min: number, max: number): boolean {
  return Number.isInteger(value) && value >= min && value <= max
}

export function numberProxy(get: () => number, set: (value: number) => void) {
  return computed({
    get,
    set: (value: number | string) => set(Number(value)),
  })
}
