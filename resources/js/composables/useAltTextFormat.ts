import { useI18n } from 'vue-i18n'
import { shareDigits } from '@/utils/altText'

export function useAltTextFormat() {
  const { locale } = useI18n()

  function tag(): string | undefined {
    try {
      return Intl.getCanonicalLocales(locale.value)[0]
    } catch {
      return undefined
    }
  }

  function percent(share: number, total: number): string {
    const digits = share > 0 && share < 100 ? shareDigits(total) : 0
    return new Intl.NumberFormat(tag(), {
      style: 'percent',
      minimumFractionDigits: digits,
      maximumFractionDigits: digits,
    }).format(share / 100)
  }

  function date(value: string | null): string {
    const time = value ? new Date(value) : null
    if (!time || !Number.isFinite(time.getTime())) {
      return ''
    }
    return new Intl.DateTimeFormat(tag(), {
      month: 'short',
      day: 'numeric',
      year: time.getFullYear() === new Date().getFullYear() ? undefined : 'numeric',
    }).format(time)
  }

  return { percent, date }
}
