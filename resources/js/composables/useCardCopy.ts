import { useI18n } from 'vue-i18n'
import { usePosterFormat } from '@/composables/usePosterFormat'
import type { YearReviewCard } from '@/types/yearReview'

const MAX_ALT = 1000

export function useCardCopy() {
  const { t } = useI18n()
  const { count, day, hour, month, percent, shortMonth } = usePosterFormat()
  const words = (key: string, values: Record<string, unknown> = {}, choice?: number) =>
    choice === undefined ? t(`webui.every_color.${key}`, values) : t(`webui.every_color.${key}`, values, choice)

  function title(card: YearReviewCard): string {
    switch (card.type) {
      case 'color':
        return words(`colors.${card.name}`)
      case 'months':
        return words('cards.months', { month: month(card.peak_month) })
      case 'top_photo':
        return words('cards.likes', { count: count(card.likes) }, card.likes)
      case 'places': {
        const place = card.places[0]
        return place && place.count > 1 ? words('cards.places', { place: place.name }) : (place?.name ?? '')
      }
      case 'hours':
        return words(`cards.${card.name}`)
      case 'stories':
        return `${count(card.total)}\n${words('cards.stories', {}, card.total)}`
      case 'collections':
        return words('cards.collections', { count: count(card.total) }, card.total)
      case 'starter_kits':
        return words('cards.starter_kits', { count: count(card.total) }, card.total)
      case 'followers':
        return `+${count(card.followers)}`
      case 'receipt':
        return words('receipt.title_line')
      case 'share':
        return words('cards.end')
      default:
        return words(`cards.${card.type}`)
    }
  }

  function text(card: YearReviewCard): string {
    switch (card.type) {
      case 'color': {
        const key = card.peak_count === card.count ? 'color_one_month' : card.peak_count > 1 ? 'color' : 'color_spread'
        return words(
          `cards.${key}`,
          { count: count(card.count), peak: count(card.peak_count), month: month(card.peak_month) },
          card.count,
        )
      }
      case 'top_photo': {
        const date = day(card.posted_at)
        if (!date) {
          return ''
        }
        return card.place ? words('cards.posted_at', { place: card.place.name, date }) : words('cards.posted', { date })
      }
      case 'places': {
        const place = card.places[0]
        return place
          ? words('cards.places_text', { total: count(card.total), count: count(place.count) }, place.count)
          : ''
      }
      case 'hours':
        return words(`cards.${card.name}_text`, {
          percent: percent(card.percent),
          from: hour(card.from),
          until: hour(card.until),
        })
      case 'stories':
        return card.top_views
          ? words('cards.stories_views', { count: count(card.top_views) }, card.top_views)
          : words('cards.stories_text')
      case 'starter_kits':
        return [
          card.people ? words('cards.starter_kits_people', { count: count(card.people) }, card.people) : '',
          card.follows ? words('cards.starter_kits_follows', { count: count(card.follows) }, card.follows) : '',
        ]
          .filter(Boolean)
          .join(' ')
      default:
        return ''
    }
  }

  function receiptLines(card: YearReviewCard): { key: string; label: string; value: string }[] {
    if (card.type !== 'receipt') {
      return []
    }
    return card.lines.map((line) => {
      if (line.key === 'hashtag') {
        return { key: line.key, label: `#${line.name}`, value: `x${count(line.value)}` }
      }
      return {
        key: line.key,
        label: words(`receipt.${line.key}`),
        value: line.key === 'alt_text' ? percent(line.value) : count(line.value),
      }
    })
  }

  function details(card: YearReviewCard): string {
    switch (card.type) {
      case 'months':
        return card.months
          .filter((item) => item.count > 0)
          .map((item) => `${shortMonth(item.month)} ${count(item.count)}`)
          .join(', ')
      case 'hashtags':
        return card.hashtags.map((tag) => `#${tag.name} ${count(tag.count)}`).join(', ')
      case 'places':
        return card.places.map((place) => `${place.name} ${count(place.count)}`).join(', ')
      case 'collections':
        return card.collections
          .filter((collection) => collection.title)
          .map((collection) => collection.title)
          .join(', ')
      case 'receipt':
        return receiptLines(card)
          .map((line) => `${line.label} ${line.value}`)
          .join(', ')
      default:
        return ''
    }
  }

  function followerLines(card: YearReviewCard): string {
    if (card.type !== 'followers') {
      return ''
    }
    return (['followers', 'following'] as const)
      .filter((key) => card[key] > 0)
      .map((key) => `+${count(card[key])} ${words(`cards.${key}`, {}, card[key])}`)
      .join(', ')
  }

  function alt(card: YearReviewCard, name: string, year: number, photos: number): string {
    if (card.type === 'intro' || card.type === 'sound' || card.type === 'share') {
      return words(`alt.${card.type}`, { count: count(photos), name, year }, photos)
    }
    const parts = [
      card.type === 'followers' ? followerLines(card) : title(card).replace(/\s*\n\s*/g, ' '),
      text(card),
      details(card),
    ]
    const body = parts
      .map((part) => part.trim())
      .filter(Boolean)
      .map((part) => (/[.!?]$/.test(part) ? part : `${part}.`))
      .join(' ')
    return `${words('player.name', { name, year })}: ${body}`.slice(0, MAX_ALT)
  }

  return { title, text, receiptLines, alt }
}
