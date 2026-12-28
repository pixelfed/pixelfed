import { PosterPainter, RECEIPT_FONT, type Box } from '@/lib/posterPainter'
import type {
  CollectionsCard,
  ColorCard,
  FollowersCard,
  HashtagsCard,
  HoursCard,
  MonthsCard,
  PlacesCard,
  ReceiptCard,
  SoundCard,
  StarterKitsCard,
  StoriesCard,
  TopPhotoCard,
  YearReviewCard,
  YearReviewPhoto,
} from '@/types/yearReview'
import {
  cardPhotos,
  COLLECTION_TURNS,
  FOLLOWER_COLORS,
  FOLLOWING_COLORS,
  HASHTAG_COLORS,
  inkOn,
  KIT_COLORS,
  NAME_LEADING,
  namedColor,
  PLACE_COLORS,
  posterName,
  shares,
  SKY_COLORS,
  spread,
  vivid,
  vividAll,
} from '@/utils/everyColor'

export const STORY_IMAGE = { width: 1080, height: 1920 }
export const FEED_IMAGE = { width: 1080, height: 1350 }

const WIDTH = 405
const EDGE = 20
const INNER = WIDTH - EDGE * 2
const STAMP = 48
const FEED_FOOT = 44

export type ImageSize = typeof STORY_IMAGE

export interface CardWords {
  title: string
  text: string
  lines: { key: string; label: string; value: string }[]
  stamp: string
  hashtags: string
  photos: (count: number) => string
  posts: (count: number) => string
  followers: string
  following: string
  color: string
  receipt: { shop: string; customer: string; total: string; goodYear: string; thanks: string }
  count: (value: number) => string
  shortMonth: (month: number) => string
}

export interface CardImageInput {
  card: YearReviewCard
  size: ImageSize
  words: CardWords
  name: string
  year: number
  stripes: string[]
  accent: string
  roomy: boolean
  photos: Map<string, HTMLImageElement>
}

interface Scene extends CardImageInput {
  paint: PosterPainter
  low: boolean
}

function drawIntro({ paint, words, stripes, low }: Scene) {
  paint.fill('#ffffff')
  paint.stripes(vividAll(stripes), { x: 0, y: 0, width: WIDTH, height: paint.height }, { low: 34, high: 52 })
  paint.poster(words.title, {
    x: EDGE,
    width: INNER,
    size: low ? 92 : 132,
    lines: low ? 3 : 4,
    bottom: paint.height - (low ? FEED_FOOT : 40),
  })
}

function drawColor({ paint, card, words, photos, low }: Scene & { card: ColorCard }) {
  const color = namedColor(card.name, card.hex)
  const ink = inkOn(color)
  paint.fill(color)

  const shown = card.photos
  const columns = low ? shown.length : Math.min(2, shown.length)
  const rows = columns ? Math.ceil(shown.length / columns) : 0
  const gap = low ? 8 : 12
  const height = low ? 86 : 122
  let bottom = paint.height - 27
  if (rows) {
    const top = bottom - rows * height - (rows - 1) * gap
    shown.forEach((photo, index) => {
      const row = Math.floor(index / columns)
      const inRow = Math.min(columns, shown.length - row * columns)
      const width = (INNER - (inRow - 1) * gap) / inRow
      paint.photo(
        photos.get(photo.id),
        { x: EDGE + (index % columns) * (width + gap), y: top + row * (height + gap), width, height },
        photo.focus,
        'rgb(0 0 0 / 0.15)',
      )
    })
    bottom = top - 18
  }
  const text = paint.copy(words.text, { x: EDGE, width: INNER, size: low ? 23 : 25, bottom, color: ink })
  const space = text.top - STAMP - 52
  paint.poster(words.title, {
    x: EDGE,
    width: INNER,
    size: 316,
    lines: 1,
    height: space,
    middle: STAMP + 26 + space / 2,
    color: ink,
    align: 'center',
  })
}

function drawMonths({ paint, card, words, low }: Scene & { card: MonthsCard }) {
  const top = low ? 84 : 92
  const pitch = (paint.height - top) / 12
  const reach = WIDTH * 0.76
  const most = Math.max(1, ...card.months.map((item) => item.count))
  const label = { size: low ? 14 : 17 }

  paint.fill('#ffffff')
  card.months.forEach((item, index) => {
    const y = top + index * pitch
    const width = (item.count / most) * reach
    const colors = vividAll(item.colors)
    colors.forEach((color, position) =>
      paint.fill(color, { x: (width * position) / colors.length, y, width: width / colors.length, height: pitch }),
    )
    paint.line(
      item.count ? `${words.shortMonth(item.month)} ${words.count(item.count)}` : words.shortMonth(item.month),
      width + 11,
      y + pitch / 2 + label.size * 0.33,
      label,
    )
  })

  const size = low ? 60 : 88
  const zone = Math.min(6, Math.ceil((size * (paint.leading * 2 + 0.66) + 24) / pitch))
  const spare = (from: number, until: number) =>
    WIDTH - 72 - (Math.max(...card.months.slice(from, until).map((item) => item.count)) / most) * reach
  const below = spare(12 - zone, 12) > spare(0, zone)
  const room = Math.max(150, Math.min(INNER, below ? spare(12 - zone, 12) : spare(0, zone)))
  paint.poster(words.title, {
    x: WIDTH - EDGE - room,
    width: room,
    size,
    lines: 3,
    align: 'right',
    ...(below ? { bottom: paint.height - 26 } : { top: top + 22 }),
  })
}

function drawTopPhoto({ paint, card, words, photos, low }: Scene & { card: TopPhotoCard }) {
  paint.fill('#ffffff')
  const text = paint.copy(words.text, {
    x: EDGE,
    width: INNER,
    size: low ? 23 : 25,
    bottom: paint.height - (low ? FEED_FOOT : 28),
  })
  const title = paint.poster(words.title, {
    x: EDGE,
    width: INNER,
    size: low ? 104 : 158,
    bottom: words.text ? text.top - 22 : paint.height - (low ? FEED_FOOT : 32),
  })
  paint.photo(
    photos.get(card.photo.id),
    { x: 0, y: 0, width: WIDTH, height: title.top - 24 },
    card.photo.focus,
    '#16324f',
  )
}

function drawHashtags({ paint, card, words, low }: Scene & { card: HashtagsCard }) {
  const header = low ? 62 : 70
  const foot = low ? 26 : 0
  const heights = shares(
    card.hashtags.map((tag) => tag.count),
    paint.height - header - foot,
    low ? 36 : 52,
  )
  let y = 0
  card.hashtags.forEach((tag, index) => {
    const [color, ink] = HASHTAG_COLORS[index % HASHTAG_COLORS.length]
    const below = index === card.hashtags.length - 1 ? foot : 0
    const height = heights[index] + (index ? 0 : header) + below
    paint.fill(color, { x: 0, y, width: WIDTH, height })
    const count = words.count(tag.count)
    const countStyle = { size: low ? 22 : 25, color: ink, align: 'right' as const }
    const bottom = y + height - below - Math.min(18, heights[index] * 0.24)
    paint.line(count, WIDTH - EDGE, bottom, countStyle)
    paint.label(`#${tag.name}`, {
      x: EDGE,
      width: INNER - paint.measure(count, countStyle) - 18,
      size: Math.min(heights[index] * 0.95, low ? 104 : 150),
      bottom,
      color: ink,
    })
    y += height
  })
  paint.copy(words.hashtags, { x: EDGE, width: INNER, size: low ? 21 : 24, top: low ? 60 : 72, align: 'right' })
}

function drawPlaces({ paint, card, words, photos, low }: Scene & { card: PlacesCard }) {
  const most = Math.max(1, ...card.places.map((place) => place.count))
  const height = low ? 43 : 75
  const top = low ? 60 : 74

  paint.fill('#ffffff')
  card.places.forEach((place, index) => {
    const y = top + index * (height + 6)
    const width = WIDTH * (0.14 + (place.count / most) * 0.48)
    paint.photo(
      place.photo ? photos.get(place.photo.id) : undefined,
      { x: 0, y, width, height },
      place.photo?.focus,
      PLACE_COLORS[index % PLACE_COLORS.length],
    )
    const x = width + 12
    const name = paint.label(place.name, {
      x,
      width: WIDTH - x - 12,
      size: low ? 22 : 31,
      lines: low ? 1 : 2,
      top: y + (low ? 5 : 9),
      height: low ? 18 : 46,
      leading: 0.86,
    })
    paint.line(words.count(place.count), x, name.bottom + (low ? 19 : 22), { size: low ? 17 : 21 })
  })
  const text = paint.copy(words.text, {
    x: EDGE,
    width: INNER,
    size: low ? 22 : 25,
    bottom: paint.height - (low ? FEED_FOOT : 28),
  })
  const end = top + card.places.length * (height + 6)
  paint.poster(words.title, {
    x: EDGE,
    width: INNER,
    size: low ? 84 : 118,
    lines: words.title.length > 21 ? 3 : 2,
    height: text.top - 20 - end - 16,
    bottom: text.top - 20,
  })
}

function drawHours({ paint, card, words, low }: Scene & { card: HoursCard }) {
  paint.fill('#0e1742')
  const title = paint.poster(words.title, {
    x: EDGE,
    width: INNER,
    size: low ? 134 : 172,
    top: low ? 74 : 100,
    align: 'right',
    color: '#ffffff',
  })
  const text = paint.copy(words.text, {
    x: EDGE,
    width: INNER,
    size: low ? 23 : 25,
    top: title.bottom + (low ? 20 : 28),
    align: 'right',
    color: '#ffffff',
  })
  const most = Math.max(1, ...card.hours)
  const room = paint.height - text.bottom - 28
  card.hours.forEach((posts, hour) => {
    const height = Math.max(4, (posts / most) * room)
    paint.fill(SKY_COLORS[hour], { x: (WIDTH * hour) / 24, y: paint.height - height, width: WIDTH / 24, height })
  })
}

function drawStories({ paint, card, words, stripes, accent, low }: Scene & { card: StoriesCard }) {
  const [number, word] = words.title.split('\n')
  paint.fill('#5d35ab')
  const total = paint.poster(number, {
    x: EDGE,
    width: INNER,
    size: low ? 124 : 176,
    lines: 1,
    top: low ? 78 : 100,
    color: '#ffffff',
  })
  const label = paint.poster(word, {
    x: EDGE,
    width: INNER,
    size: low ? 80 : 112,
    lines: 1,
    top: total.bottom + (low ? 14 : 22),
    color: '#ffffff',
  })
  paint.copy(words.text, {
    x: EDGE,
    width: INNER,
    size: low ? 22 : 25,
    top: label.bottom + (low ? 16 : 24),
    color: '#ffffff',
  })

  const length = low ? 182 : 310
  const width = low ? 74 : 89
  const x = WIDTH / 2
  const y = paint.height + (low ? 14 : 34)
  const blades = spread(stripes, Math.min(61, card.total))
  blades.forEach((color, index) => {
    paint.turned(-92 + (index * 184) / Math.max(1, blades.length - 1), x, y, () =>
      paint.rounded(
        vivid(color),
        { x: x - width / 2, y: y - length, width, height: length },
        [12, 12, 0, 0],
        'rgb(0 0 0 / 0.18)',
      ),
    )
  })
  const face = low ? { width: 98, height: 174 } : { width: 142, height: 252 }
  paint.turned(-8, x, y, () => {
    const box = { x: x - face.width / 2, y: y - length - (low ? 8 : 22), ...face }
    paint.rounded('#ffffff', { x: box.x - 7, y: box.y - 7, width: box.width + 14, height: box.height + 14 }, 20)
    paint.rounded(accent, box, 14)
  })
}

function drawCollections({ paint, card, words, photos, low }: Scene & { card: CollectionsCard }) {
  paint.fill('#1fbdae')
  const title = paint.poster(words.title, {
    x: EDGE,
    width: INNER,
    size: low ? 78 : 92,
    top: low ? 66 : 96,
  })
  const gap = low ? 12 : 16
  const rows = Math.ceil(card.collections.length / 2)
  const columns = card.collections.length === 1 ? 1 : 2
  const top = title.bottom + (low ? 22 : 40)
  const width = columns === 1 ? INNER * 0.72 : (INNER - gap) / 2
  const height = (paint.height + 16 - top - (rows - 1) * gap) / rows
  const picture = Math.min(height * 0.62, columns === 1 || rows === 1 ? 190 : low ? 62 : 108)

  card.collections.forEach((collection, index) => {
    const box: Box = {
      x: EDGE + (index % 2) * (width + gap),
      y: top + Math.floor(index / 2) * (height + gap),
      width,
      height,
    }
    const colors = vividAll(collection.colors)
    paint.turned(COLLECTION_TURNS[index], box.x + width / 2, box.y + height / 2, () => {
      paint.context.fillStyle = '#ffffff'
      paint.context.fillRect(box.x, box.y, box.width, box.height)
      paint.photo(
        collection.photo ? photos.get(collection.photo.id) : undefined,
        { x: box.x + 12, y: box.y + 12, width: width - 24, height: picture },
        collection.photo?.focus,
        colors[0] ?? '#000000',
      )
      const start = box.y + 12 + picture + 13
      const name = collection.title
        ? paint.label(collection.title, {
            x: box.x + 14,
            width: width - 28,
            size: low ? 25 : 28,
            lines: 2,
            top: start,
            leading: 0.88,
            height: low ? 19 : 44,
          })
        : { bottom: start - 6 }
      const line = name.bottom + (low ? 21 : 24)
      paint.line(words.posts(collection.count), box.x + 14, line, { size: low ? 18 : 21 })
      const from = line + (low ? 9 : 12)
      colors.forEach((color, position) => {
        paint.context.fillStyle = color
        const band = (box.y + height - from) / colors.length
        paint.context.fillRect(box.x, from + position * band, width, band + 0.5)
      })
    })
  })
}

function drawStarterKits({ paint, card, words, low }: Scene & { card: StarterKitsCard }) {
  paint.fill('#cdb6f0')
  const text = paint.copy(words.text, {
    x: EDGE,
    width: INNER,
    size: low ? 23 : 25,
    bottom: paint.height - (low ? FEED_FOOT : 28),
  })
  const title = paint.poster(words.title, {
    x: EDGE,
    width: INNER,
    size: low ? 98 : 110,
    bottom: words.text ? text.top - 22 : paint.height - (low ? FEED_FOOT : 32),
  })
  const columns = low ? (card.people > 20 ? 10 : 7) : card.people > 20 ? 7 : 5
  const gap = 7
  const size = (INNER - gap * (columns - 1)) / columns
  const top = low ? 68 : 82
  const rows = Math.max(1, Math.floor((title.top - 22 - top + gap) / (size + gap)))
  for (let index = 0; index < Math.min(card.people, rows * columns); index++) {
    paint.context.beginPath()
    paint.context.arc(
      EDGE + (index % columns) * (size + gap) + size / 2,
      top + Math.floor(index / columns) * (size + gap) + size / 2,
      size / 2,
      0,
      Math.PI * 2,
    )
    paint.context.fillStyle = KIT_COLORS[(index * 7) % KIT_COLORS.length]
    paint.context.fill()
  }
}

function drawFollowers({ paint, card, words, low }: Scene & { card: FollowersCard }) {
  const both = card.followers + card.following
  const share = card.following ? Math.min(0.68, Math.max(0.45, card.followers / both)) : 1
  const halves = [
    {
      total: card.followers,
      text: words.followers,
      colors: FOLLOWER_COLORS,
      back: '#ff6a2d',
      ink: '#000000',
      share,
      size: low ? 160 : 210,
    },
    {
      total: card.following,
      text: words.following,
      colors: FOLLOWING_COLORS,
      back: '#123aae',
      ink: '#ffffff',
      share: 1 - share,
      size: low ? 78 : 128,
    },
  ].filter((half) => half.total > 0)

  let y = 0
  halves.forEach((half, index) => {
    const height = paint.height * half.share
    paint.fill(half.back, { x: 0, y, width: WIDTH, height: height + 1 })
    const colors = Array.from(
      { length: Math.min(204, half.total) },
      (_, position) => half.colors[(position * position + position * 3) % half.colors.length],
    )
    const fringe = height * (index ? 0.2 : 0.3)
    paint.stripes(colors, { x: 0, y, width: WIDTH, height: fringe }, { low: 45, high: 100, offset: index * 0.9 })
    const text = paint.copy(half.text, {
      x: EDGE,
      width: INNER,
      size: low ? 23 : 25,
      bottom: y + height - (low ? (index === halves.length - 1 ? FEED_FOOT : 20) : 26),
      color: half.ink,
    })
    paint.poster(`+${words.count(half.total)}`, {
      x: EDGE,
      width: INNER,
      size: half.size,
      lines: 1,
      height: text.top - 20 - y - fringe - 8,
      bottom: text.top - (low ? 18 : 24),
      color: half.ink,
    })
    y += height
  })
}

function drawSound({ paint, card, words, low }: Scene & { card: SoundCard }) {
  paint.fill('#ffffff')
  const notes = vividAll(spread(card.colors, Math.min(11, card.colors.length)))
  paint.stripes(notes, { x: 0, y: 0, width: WIDTH, height: paint.height * (low ? 0.6 : 0.43) }, { low: 66, high: 100 })
  paint.poster(words.title, {
    x: EDGE,
    width: INNER,
    size: low ? 86 : 122,
    lines: low ? 2 : 4,
    bottom: paint.height - (low ? FEED_FOOT : 40),
  })
}

function drawReceipt({ paint, words, stripes, low }: Scene & { card: ReceiptCard }) {
  const { context } = paint
  const x = 32
  const width = WIDTH - x * 2
  const size = low ? 19 : 24
  const pitch = size * (low ? 1.12 : 1.3)
  const inside = { left: x + 24, right: x + width - 24 }
  const start = STAMP + (low ? 22 : 40)
  const height = start + size * 2.9 + words.lines.length * pitch + size * 6.4 + (low ? 0 : 12)
  const row = (left: string, right: string, y: number, scale = 1) => {
    const style = { size: size * scale, weight: 400 as const, font: RECEIPT_FONT }
    const gap = paint.measure(right, style)
    paint.line(paint.clip(left, inside.right - inside.left - gap - 12, style), inside.left, y, style)
    paint.line(right, inside.right, y, { ...style, align: 'right' })
  }
  const middle = (text: string, y: number, scale = 1) => {
    const room = inside.right - inside.left
    const full = { size: size * scale, weight: 400 as const, font: RECEIPT_FONT, align: 'center' as const }
    const style = { ...full, size: full.size * Math.max(0.6, Math.min(1, room / paint.measure(text, full))) }
    paint.line(paint.clip(text, room, style), WIDTH / 2, y, style)
  }
  const dashes = (y: number) => {
    context.save()
    context.beginPath()
    context.setLineDash([8, 5])
    context.moveTo(inside.left, y)
    context.lineTo(inside.right, y)
    context.lineWidth = 2.5
    context.strokeStyle = '#000000'
    context.stroke()
    context.restore()
  }

  paint.fill('#ff8fb3')
  context.beginPath()
  context.moveTo(x, 0)
  context.lineTo(x + width, 0)
  for (let tooth = 0; tooth <= 20; tooth++) {
    context.lineTo(x + width - (width * tooth) / 20, height + (tooth % 2 ? 9 : 0))
  }
  context.closePath()
  context.fillStyle = '#ffffff'
  context.fill()

  let y = start + size * 0.8
  middle(words.receipt.shop.toLocaleUpperCase(), y, 1.3)
  y += size * 1.25
  middle(words.receipt.customer, y)
  y += size * 0.65
  dashes(y)
  y += size * 0.3
  for (const line of words.lines) {
    y += pitch
    row(line.label, line.value, y)
  }
  y += size * 0.75
  dashes(y)
  y += size * 1.35
  row(words.receipt.total.toLocaleUpperCase(), words.receipt.goodYear, y, 1.2)
  y += size * 0.6
  const bars = vividAll(spread(stripes, 80))
  const weights = bars.map((_, index) => 1 + ((index * 7) % 4))
  const sum = weights.reduce((all, weight) => all + weight, 0)
  let left = inside.left
  bars.forEach((color, index) => {
    const bar = ((inside.right - inside.left) * weights[index]) / sum
    paint.fill(color, { x: left, y, width: bar, height: size * 2 })
    left += bar
  })
  y += size * 3
  middle(words.receipt.thanks, y)

  const room = paint.height - height - 9
  if (room > 96) {
    paint.poster(words.title, {
      x: EDGE,
      width: INNER,
      size: 84,
      lines: 1,
      align: 'center',
      bottom: paint.height - (low ? FEED_FOOT : 30),
    })
  }
}

function drawPoster({ paint, card, words, name, year, stripes, low }: Scene) {
  paint.fill('#ffffff')
  const footer = { size: low ? 29 : 32 }
  const base = paint.height - (low ? FEED_FOOT : 28)
  const photos = card.type === 'share' ? words.photos(card.photos) : ''
  paint.line(photos, EDGE + 4, base, footer)
  if (words.color) {
    const from = EDGE + 4 + paint.measure(photos, footer)
    const until = WIDTH - EDGE - 4 - paint.measure('Pixelfed', footer)
    paint.line(words.color, (from + until) / 2, base, { ...footer, align: 'center' })
  }
  paint.line('Pixelfed', WIDTH - EDGE - 4, base, { ...footer, align: 'right' })
  const size = low ? 136 : 168
  const room = low ? 94 : 146
  const block = { x: EDGE + 4, width: INNER - 8, size, lines: 1 }
  const below = paint.poster(String(year), { ...block, bottom: base - footer.size * 0.66 - (low ? 20 : 28) })
  const title = paint.poster(posterName(name, room / block.width), {
    ...block,
    lines: 3,
    height: room,
    leading: NAME_LEADING,
    bottom: below.top - size * (paint.leading - 0.66) - 2,
  })

  paint.context.globalCompositeOperation = 'multiply'
  paint.stripes(
    vividAll(spread(stripes, Math.min(84, stripes.length))),
    { x: 0, y: 0, width: WIDTH, height: Math.min(paint.height * (low ? 0.44 : 0.64), title.top + title.size * 0.36) },
    { low: 62, high: 100 },
  )
  paint.context.globalCompositeOperation = 'source-over'
}

function drawCard(scene: Scene) {
  const { card } = scene
  switch (card.type) {
    case 'intro':
      return drawIntro(scene)
    case 'color':
      return drawColor({ ...scene, card })
    case 'months':
      return drawMonths({ ...scene, card })
    case 'top_photo':
      return drawTopPhoto({ ...scene, card })
    case 'hashtags':
      return drawHashtags({ ...scene, card })
    case 'places':
      return drawPlaces({ ...scene, card })
    case 'hours':
      return drawHours({ ...scene, card })
    case 'stories':
      return drawStories({ ...scene, card })
    case 'collections':
      return drawCollections({ ...scene, card })
    case 'starter_kits':
      return drawStarterKits({ ...scene, card })
    case 'followers':
      return drawFollowers({ ...scene, card })
    case 'sound':
      return drawSound({ ...scene, card })
    case 'receipt':
      return drawReceipt({ ...scene, card })
    case 'share':
      return drawPoster(scene)
  }
}

function drawStamp({ paint, words, low }: Scene) {
  const brand = { size: 24 }
  const width = paint.measure('Pixelfed', brand) + 40
  const room = WIDTH - width - EDGE * 2
  const fitted = { size: Math.max(16, Math.min(brand.size, (brand.size * room) / paint.measure(words.stamp, brand))) }
  const name = paint.clip(words.stamp, room, fitted)
  const label = paint.measure(name, fitted) + 36
  const left = low ? label : WIDTH - width
  paint.fill('#ffffff', { x: 0, y: 0, width: label, height: STAMP })
  paint.line(name, EDGE, 24 + fitted.size / 3, fitted)
  paint.fill('#000000', { x: left, y: 0, width, height: STAMP })
  paint.line('Pixelfed', left + 20, 32, { ...brand, color: '#ffffff' })
}

export function imagePhotos(card: YearReviewCard): YearReviewPhoto[] {
  return card.type === 'stories' ? [] : cardPhotos(card)
}

export function drawCardImage(canvas: HTMLCanvasElement, input: CardImageInput): void {
  const context = canvas.getContext('2d')
  if (!context) {
    throw new Error('This browser cannot draw images.')
  }
  canvas.width = input.size.width
  canvas.height = input.size.height
  const scale = input.size.width / WIDTH
  const height = input.size.height / scale
  const paint = new PosterPainter(context, WIDTH, height, scale, input.roomy ? 0.94 : 0.78)
  const scene: Scene = { ...input, paint, low: height < 600 }
  drawCard(scene)
  if (input.card.type !== 'share') {
    drawStamp(scene)
  }
}
