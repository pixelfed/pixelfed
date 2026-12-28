import { useI18n } from 'vue-i18n'

export function usePosterFormat() {
  const { locale } = useI18n()

  const number = (value: number, options: Intl.NumberFormatOptions = {}) =>
    new Intl.NumberFormat(tag(), options).format(value)
  const date = (value: number | Date, options: Intl.DateTimeFormatOptions) =>
    new Intl.DateTimeFormat(tag(), options).format(value)
  const inMonth = (month: number) => Date.UTC(2026, month - 1, 15)

  function tag(): string | undefined {
    try {
      return Intl.getCanonicalLocales(locale.value)[0]
    } catch {
      return undefined
    }
  }

  return {
    count: (value: number) => number(value),
    percent: (value: number) => number(value / 100, { style: 'percent' }),
    month: (month: number) => date(inMonth(month), { month: 'long', timeZone: 'UTC' }),
    shortMonth: (month: number) => date(inMonth(month), { month: 'short', timeZone: 'UTC' }),
    hour: (hour: number) => date(Date.UTC(2026, 0, 1, hour), { hour: 'numeric', timeZone: 'UTC' }),
    day(value: string | null | undefined, zoned = true): string {
      const match = zoned ? value?.match(/^(\d{4})-(\d{2})-(\d{2})/) : null
      if (match) {
        return date(Date.UTC(Number(match[1]), Number(match[2]) - 1, Number(match[3])), {
          month: 'long',
          day: 'numeric',
          timeZone: 'UTC',
        })
      }
      const time = value ? new Date(value) : null
      return time && Number.isFinite(time.getTime()) ? date(time, { month: 'long', day: 'numeric' }) : ''
    },
  }
}
