import { inject, onBeforeUnmount, provide, watch, type InjectionKey } from 'vue'
import { useI18n } from 'vue-i18n'
import { useCardCopy } from '@/composables/useCardCopy'
import { usePosterFormat } from '@/composables/usePosterFormat'
import { useSiteConfig } from '@/composables/useSiteConfig'
import { drawCardImage, imagePhotos, type CardWords, type ImageSize } from '@/lib/everyColorImage'
import { POSTER_FONT, RECEIPT_FONT } from '@/lib/posterPainter'
import type { YearReview, YearReviewCard, YearReviewPhoto } from '@/types/yearReview'
import { namedColor } from '@/utils/everyColor'

const PHOTO_QUALITY = 0.93
const ACCENT = '#e32012'

export interface CardImage {
  blob: Blob
  url: string
}

export interface CardImages {
  make: (card: YearReviewCard, size: ImageSize) => Promise<CardImage>
  alt: (card: YearReviewCard) => string
  title: (card: YearReviewCard) => string
  filename: (card: YearReviewCard, blob: Blob) => string
  posted: Set<string>
}

const IMAGES: InjectionKey<CardImages> = Symbol('card-images')

function toBlob(canvas: HTMLCanvasElement, type: string): Blob {
  const [head, data] = canvas.toDataURL(type, PHOTO_QUALITY).split(',')
  if (!data) {
    throw new Error('This image could not be made.')
  }
  const bytes = Uint8Array.from(atob(data), (letter) => letter.charCodeAt(0))
  return new Blob([bytes], { type: head.slice('data:'.length, head.indexOf(';')) })
}

export function provideCardImages(story: () => YearReview, name: () => string): CardImages {
  const { t, locale } = useI18n()
  const copy = useCardCopy()
  const format = usePosterFormat()
  const { limits } = useSiteConfig()

  const photos = new Map<string, Promise<HTMLImageElement | null>>()
  const made = new Map<string, Promise<CardImage>>()
  const posted = new Set<string>()
  let queue: Promise<unknown> = Promise.resolve()
  let fonts: Promise<unknown> | null = null

  const cards = () => story().cards ?? []
  const total = () => story().totals?.photos ?? 0

  function loadFonts(): Promise<unknown> {
    fonts ??= Promise.all([
      document.fonts.load(`900 100px ${POSTER_FONT}`, name()),
      document.fonts.load(`700 24px ${POSTER_FONT}`, name()),
      document.fonts.load(`400 24px ${RECEIPT_FONT}`, name()),
    ]).catch(() => null)
    return fonts
  }

  async function fetchPhoto(photo: YearReviewPhoto): Promise<HTMLImageElement | null> {
    try {
      const response = await fetch(photo.image_url, { credentials: 'same-origin' })
      if (!response.ok) {
        return null
      }
      const url = URL.createObjectURL(await response.blob())
      try {
        const image = new Image()
        image.src = url
        await image.decode()
        return image
      } finally {
        URL.revokeObjectURL(url)
      }
    } catch {
      return null
    }
  }

  function loadPhoto(photo: YearReviewPhoto): Promise<HTMLImageElement | null> {
    const known = photos.get(photo.id)
    if (known) {
      return known
    }
    const loading = fetchPhoto(photo)
    photos.set(photo.id, loading)
    void loading.then((image) => {
      if (!image) {
        photos.delete(photo.id)
      }
    })
    return loading
  }

  function wordsFor(card: YearReviewCard): CardWords {
    const words = (key: string, values: Record<string, unknown> = {}) => t(`webui.every_color.${key}`, values)
    const amount = (key: string) => (value: number) =>
      t(`webui.every_color.cards.${key}`, { count: format.count(value) }, value)
    const people = (key: 'followers' | 'following') =>
      card.type === 'followers' ? t(`webui.every_color.cards.${key}`, card[key]) : ''

    return {
      title: copy.title(card),
      text: copy.text(card),
      lines: copy.receiptLines(card),
      stamp: words('player.name', { name: name(), year: story().year }),
      hashtags: words('cards.hashtags'),
      photos: amount('photos'),
      posts: amount('posts'),
      followers: people('followers'),
      following: people('following'),
      color: card.type === 'share' && card.color ? words(`colors.${card.color}`) : '',
      receipt: {
        shop: words('receipt.shop'),
        customer: words('receipt.customer', { name: name() }),
        total: words('receipt.total'),
        goodYear: words('receipt.good_year'),
        thanks: words('receipt.thanks'),
      },
      count: format.count,
      shortMonth: format.shortMonth,
    }
  }

  async function render(card: YearReviewCard, size: ImageSize): Promise<CardImage> {
    const wanted = imagePhotos(card)
    const [loaded] = await Promise.all([Promise.all(wanted.map(loadPhoto)), loadFonts()])
    const images = new Map<string, HTMLImageElement>()
    wanted.forEach((photo, index) => {
      const image = loaded[index]
      if (image) {
        images.set(photo.id, image)
      }
    })

    const intro = cards().find((item) => item.type === 'intro')
    const color = cards().find((item) => item.type === 'color')
    const canvas = document.createElement('canvas')
    drawCardImage(canvas, {
      card,
      size,
      words: wordsFor(card),
      name: name(),
      year: story().year,
      stripes: intro?.type === 'intro' ? intro.stripes : [],
      accent: color?.type === 'color' ? namedColor(color.name, color.hex) : ACCENT,
      roomy: !locale.value.toLowerCase().startsWith('en'),
      photos: images,
    })

    const png = images.size === 0 && limits.value.mimeTypes.includes('image/png')
    const blob = toBlob(canvas, png ? 'image/png' : 'image/jpeg')
    canvas.width = 0
    canvas.height = 0
    return { blob, url: URL.createObjectURL(blob) }
  }

  function make(card: YearReviewCard, size: ImageSize): Promise<CardImage> {
    const key = `${card.type}:${size.height}`
    const known = made.get(key)
    if (known) {
      return known
    }
    const image = queue.then(() => render(card, size))
    queue = image.catch(() => null)
    made.set(key, image)
    image.catch(() => made.delete(key))
    return image
  }

  function clear() {
    for (const image of made.values()) {
      image.then(({ url }) => URL.revokeObjectURL(url)).catch(() => null)
    }
    made.clear()
    posted.clear()
  }

  watch(() => story().cards, clear)
  onBeforeUnmount(clear)

  const images: CardImages = {
    make,
    posted,
    alt: (card) => copy.alt(card, name(), story().year, total()),
    title: (card) => (card.type === 'share' ? `${name()} ${story().year}` : copy.title(card).replace(/\s*\n\s*/g, ' ')),
    filename: (card, blob) => {
      const position = String(cards().findIndex((item) => item.type === card.type) + 1).padStart(2, '0')
      return `every-color-${story().year}-${position}.${blob.type === 'image/png' ? 'png' : 'jpg'}`
    },
  }
  provide(IMAGES, images)
  return images
}

export function useCardImages(): CardImages {
  const images = inject(IMAGES)
  if (!images) {
    throw new Error('Card images are only available inside the story.')
  }
  return images
}
