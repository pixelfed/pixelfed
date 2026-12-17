export type FilterOpName = 'sepia' | 'saturate' | 'hue' | 'brightness' | 'contrast' | 'grayscale'
export type FilterOp = [FilterOpName, number]
export type BlendMode = 'multiply' | 'overlay' | 'lighten' | 'darken' | 'soft-light' | 'screen'
export type Rgba = [number, number, number, number]

export interface FilterOverlay {
  shape: 'solid' | 'radial' | 'linear'
  from: Rgba
  to: Rgba
  stops: [number, number]
  blend: BlendMode
}

export interface PhotoFilter {
  name: string
  key: string
  ops: FilterOp[]
  overlay: FilterOverlay | null
}

export const BLEND_MODES: BlendMode[] = ['multiply', 'overlay', 'lighten', 'darken', 'soft-light', 'screen']

export const MAX_FILTER_OPS = 5

export const PHOTO_FILTERS: PhotoFilter[] = [
  {
    name: '1984',
    key: 'filter-1977',
    ops: [
      ['sepia', 0.5],
      ['hue', -30],
      ['saturate', 1.4],
    ],
    overlay: null,
  },
  {
    name: 'Azen',
    key: 'filter-aden',
    ops: [
      ['sepia', 0.2],
      ['brightness', 1.15],
      ['saturate', 1.4],
    ],
    overlay: { shape: 'solid', from: [125, 105, 24, 0.1], to: [125, 105, 24, 0.1], stops: [0, 1], blend: 'multiply' },
  },
  {
    name: 'Astairo',
    key: 'filter-amaro',
    ops: [
      ['sepia', 0.35],
      ['contrast', 1.1],
      ['brightness', 1.2],
      ['saturate', 1.3],
    ],
    overlay: { shape: 'solid', from: [125, 105, 24, 0.2], to: [125, 105, 24, 0.2], stops: [0, 1], blend: 'overlay' },
  },
  {
    name: 'Grassbee',
    key: 'filter-ashby',
    ops: [
      ['sepia', 0.5],
      ['contrast', 1.2],
      ['saturate', 1.8],
    ],
    overlay: { shape: 'solid', from: [125, 105, 24, 0.35], to: [125, 105, 24, 0.35], stops: [0, 1], blend: 'lighten' },
  },
  {
    name: 'Bookrun',
    key: 'filter-brannan',
    ops: [
      ['sepia', 0.4],
      ['contrast', 1.25],
      ['brightness', 1.1],
      ['saturate', 0.9],
      ['hue', -2],
    ],
    overlay: null,
  },
  {
    name: 'Borough',
    key: 'filter-brooklyn',
    ops: [
      ['sepia', 0.25],
      ['contrast', 1.25],
      ['brightness', 1.25],
      ['hue', 5],
    ],
    overlay: { shape: 'solid', from: [127, 187, 227, 0.2], to: [127, 187, 227, 0.2], stops: [0, 1], blend: 'overlay' },
  },
  {
    name: 'Farms',
    key: 'filter-charmes',
    ops: [
      ['sepia', 0.25],
      ['contrast', 1.25],
      ['brightness', 1.25],
      ['saturate', 1.35],
      ['hue', -5],
    ],
    overlay: { shape: 'solid', from: [125, 105, 24, 0.25], to: [125, 105, 24, 0.25], stops: [0, 1], blend: 'darken' },
  },
  {
    name: 'Hairsadone',
    key: 'filter-clarendon',
    ops: [
      ['sepia', 0.15],
      ['contrast', 1.25],
      ['brightness', 1.25],
      ['hue', 5],
    ],
    overlay: { shape: 'solid', from: [127, 187, 227, 0.4], to: [127, 187, 227, 0.4], stops: [0, 1], blend: 'overlay' },
  },
  {
    name: 'Cleana',
    key: 'filter-crema',
    ops: [
      ['sepia', 0.5],
      ['contrast', 1.25],
      ['brightness', 1.15],
      ['saturate', 0.9],
      ['hue', -2],
    ],
    overlay: { shape: 'solid', from: [125, 105, 24, 0.2], to: [125, 105, 24, 0.2], stops: [0, 1], blend: 'multiply' },
  },
  {
    name: 'Catpatch',
    key: 'filter-dogpatch',
    ops: [
      ['sepia', 0.35],
      ['saturate', 1.1],
      ['contrast', 1.5],
    ],
    overlay: null,
  },
  {
    name: 'Earlyworm',
    key: 'filter-earlybird',
    ops: [
      ['sepia', 0.25],
      ['contrast', 1.25],
      ['brightness', 1.15],
      ['saturate', 0.9],
      ['hue', -5],
    ],
    overlay: { shape: 'radial', from: [0, 0, 0, 0], to: [125, 105, 24, 0.2], stops: [0, 1], blend: 'multiply' },
  },
  {
    name: 'Plaid',
    key: 'filter-gingham',
    ops: [
      ['contrast', 1.1],
      ['brightness', 1.1],
    ],
    overlay: { shape: 'solid', from: [230, 230, 230, 1], to: [230, 230, 230, 1], stops: [0, 1], blend: 'soft-light' },
  },
  {
    name: 'Kyo',
    key: 'filter-ginza',
    ops: [
      ['sepia', 0.25],
      ['contrast', 1.15],
      ['brightness', 1.2],
      ['saturate', 1.35],
      ['hue', -5],
    ],
    overlay: { shape: 'solid', from: [125, 105, 24, 0.15], to: [125, 105, 24, 0.15], stops: [0, 1], blend: 'darken' },
  },
  {
    name: 'Yefe',
    key: 'filter-hefe',
    ops: [
      ['sepia', 0.4],
      ['contrast', 1.5],
      ['brightness', 1.2],
      ['saturate', 1.4],
      ['hue', -10],
    ],
    overlay: { shape: 'radial', from: [0, 0, 0, 0], to: [0, 0, 0, 0.25], stops: [0, 1], blend: 'multiply' },
  },
  {
    name: 'Goddess',
    key: 'filter-helena',
    ops: [
      ['sepia', 0.5],
      ['contrast', 1.05],
      ['brightness', 1.05],
      ['saturate', 1.35],
    ],
    overlay: { shape: 'solid', from: [158, 175, 30, 0.25], to: [158, 175, 30, 0.25], stops: [0, 1], blend: 'overlay' },
  },
  {
    name: 'Yards',
    key: 'filter-hudson',
    ops: [
      ['sepia', 0.25],
      ['contrast', 1.2],
      ['brightness', 1.2],
      ['saturate', 1.05],
      ['hue', -15],
    ],
    overlay: { shape: 'radial', from: [0, 0, 0, 0], to: [25, 62, 167, 0.25], stops: [0.25, 1], blend: 'multiply' },
  },
  {
    name: 'Quill',
    key: 'filter-inkwell',
    ops: [
      ['brightness', 1.25],
      ['contrast', 0.85],
      ['grayscale', 1],
    ],
    overlay: null,
  },
  {
    name: 'Rankine',
    key: 'filter-kelvin',
    ops: [
      ['sepia', 0.15],
      ['contrast', 1.5],
      ['brightness', 1.1],
      ['hue', -10],
    ],
    overlay: { shape: 'radial', from: [128, 78, 15, 0.25], to: [128, 78, 15, 0.5], stops: [0, 1], blend: 'overlay' },
  },
  {
    name: 'Juno',
    key: 'filter-juno',
    ops: [
      ['sepia', 0.35],
      ['contrast', 1.15],
      ['brightness', 1.15],
      ['saturate', 1.8],
    ],
    overlay: { shape: 'solid', from: [127, 187, 227, 0.2], to: [127, 187, 227, 0.2], stops: [0, 1], blend: 'overlay' },
  },
  {
    name: 'Mark',
    key: 'filter-lark',
    ops: [
      ['sepia', 0.25],
      ['contrast', 1.2],
      ['brightness', 1.3],
      ['saturate', 1.25],
    ],
    overlay: null,
  },
  {
    name: 'Chill',
    key: 'filter-lofi',
    ops: [
      ['saturate', 1.1],
      ['contrast', 1.5],
    ],
    overlay: null,
  },
  {
    name: 'Van',
    key: 'filter-ludwig',
    ops: [
      ['sepia', 0.25],
      ['contrast', 1.05],
      ['brightness', 1.05],
      ['saturate', 2],
    ],
    overlay: { shape: 'solid', from: [125, 105, 24, 0.1], to: [125, 105, 24, 0.1], stops: [0, 1], blend: 'overlay' },
  },
  {
    name: 'Apache',
    key: 'filter-maven',
    ops: [
      ['sepia', 0.35],
      ['contrast', 1.05],
      ['brightness', 1.05],
      ['saturate', 1.75],
    ],
    overlay: { shape: 'solid', from: [158, 175, 30, 0.25], to: [158, 175, 30, 0.25], stops: [0, 1], blend: 'darken' },
  },
  {
    name: 'May',
    key: 'filter-mayfair',
    ops: [
      ['contrast', 1.1],
      ['brightness', 1.15],
      ['saturate', 1.1],
    ],
    overlay: { shape: 'radial', from: [0, 0, 0, 0], to: [175, 105, 24, 0.4], stops: [0, 1], blend: 'multiply' },
  },
  {
    name: 'Ceres',
    key: 'filter-moon',
    ops: [
      ['brightness', 1.4],
      ['contrast', 0.95],
      ['saturate', 0],
      ['sepia', 0.35],
    ],
    overlay: null,
  },
  {
    name: 'Knoxville',
    key: 'filter-nashville',
    ops: [
      ['sepia', 0.25],
      ['contrast', 1.5],
      ['brightness', 0.9],
      ['hue', -15],
    ],
    overlay: { shape: 'radial', from: [128, 78, 15, 0.5], to: [128, 78, 15, 0.65], stops: [0, 1], blend: 'screen' },
  },
  {
    name: 'Felicity',
    key: 'filter-perpetua',
    ops: [
      ['contrast', 1.1],
      ['brightness', 1.25],
      ['saturate', 1.1],
    ],
    overlay: { shape: 'linear', from: [0, 91, 154, 0.25], to: [230, 193, 61, 0.25], stops: [0, 1], blend: 'multiply' },
  },
  {
    name: 'Sandblast',
    key: 'filter-poprocket',
    ops: [
      ['sepia', 0.15],
      ['brightness', 1.2],
    ],
    overlay: { shape: 'radial', from: [206, 39, 70, 0.75], to: [0, 0, 0, 1], stops: [0.4, 0.8], blend: 'screen' },
  },
  {
    name: 'Daisy',
    key: 'filter-reyes',
    ops: [
      ['sepia', 0.75],
      ['contrast', 0.75],
      ['brightness', 1.25],
      ['saturate', 1.4],
    ],
    overlay: null,
  },
  {
    name: 'Elevate',
    key: 'filter-rise',
    ops: [
      ['sepia', 0.25],
      ['contrast', 1.25],
      ['brightness', 1.2],
      ['saturate', 0.9],
    ],
    overlay: { shape: 'radial', from: [0, 0, 0, 0], to: [230, 193, 61, 0.25], stops: [0, 1], blend: 'lighten' },
  },
  {
    name: 'Nevada',
    key: 'filter-sierra',
    ops: [
      ['sepia', 0.25],
      ['contrast', 1.5],
      ['brightness', 0.9],
      ['hue', -15],
    ],
    overlay: { shape: 'radial', from: [128, 78, 15, 0.5], to: [0, 0, 0, 0.65], stops: [0, 1], blend: 'screen' },
  },
  {
    name: 'Futura',
    key: 'filter-skyline',
    ops: [
      ['sepia', 0.15],
      ['contrast', 1.25],
      ['brightness', 1.25],
      ['saturate', 1.2],
    ],
    overlay: null,
  },
  {
    name: 'Sleepy',
    key: 'filter-slumber',
    ops: [
      ['sepia', 0.35],
      ['contrast', 1.25],
      ['saturate', 1.25],
    ],
    overlay: { shape: 'solid', from: [125, 105, 24, 0.2], to: [125, 105, 24, 0.2], stops: [0, 1], blend: 'darken' },
  },
  {
    name: 'Steward',
    key: 'filter-stinson',
    ops: [
      ['sepia', 0.35],
      ['contrast', 1.25],
      ['brightness', 1.1],
      ['saturate', 1.25],
    ],
    overlay: { shape: 'solid', from: [125, 105, 24, 0.45], to: [125, 105, 24, 0.45], stops: [0, 1], blend: 'lighten' },
  },
  {
    name: 'Savoy',
    key: 'filter-sutro',
    ops: [
      ['sepia', 0.4],
      ['contrast', 1.2],
      ['brightness', 0.9],
      ['saturate', 1.4],
      ['hue', -10],
    ],
    overlay: { shape: 'radial', from: [0, 0, 0, 0], to: [0, 0, 0, 0.5], stops: [0.5, 0.9], blend: 'darken' },
  },
  {
    name: 'Blaze',
    key: 'filter-toaster',
    ops: [
      ['sepia', 0.25],
      ['contrast', 1.5],
      ['brightness', 0.95],
      ['hue', -15],
    ],
    overlay: { shape: 'radial', from: [128, 78, 15, 1], to: [0, 0, 0, 0.25], stops: [0, 1], blend: 'screen' },
  },
  {
    name: 'Apricot',
    key: 'filter-valencia',
    ops: [
      ['sepia', 0.25],
      ['contrast', 1.1],
      ['brightness', 1.1],
    ],
    overlay: { shape: 'solid', from: [230, 193, 61, 0.1], to: [230, 193, 61, 0.1], stops: [0, 1], blend: 'lighten' },
  },
  {
    name: 'Gloming',
    key: 'filter-vesper',
    ops: [
      ['sepia', 0.35],
      ['contrast', 1.15],
      ['brightness', 1.2],
      ['saturate', 1.3],
    ],
    overlay: { shape: 'solid', from: [125, 105, 24, 0.25], to: [125, 105, 24, 0.25], stops: [0, 1], blend: 'overlay' },
  },
  {
    name: 'Walter',
    key: 'filter-walden',
    ops: [
      ['sepia', 0.35],
      ['contrast', 0.8],
      ['brightness', 1.25],
      ['saturate', 1.4],
    ],
    overlay: { shape: 'solid', from: [229, 240, 128, 0.5], to: [229, 240, 128, 0.5], stops: [0, 1], blend: 'darken' },
  },
  {
    name: 'Poplar',
    key: 'filter-willow',
    ops: [
      ['brightness', 1.2],
      ['contrast', 0.85],
      ['saturate', 0.05],
      ['sepia', 0.2],
    ],
    overlay: null,
  },
  {
    name: 'Xenon',
    key: 'filter-xpro-ii',
    ops: [
      ['sepia', 0.45],
      ['contrast', 1.25],
      ['brightness', 1.75],
      ['saturate', 1.3],
      ['hue', -5],
    ],
    overlay: { shape: 'radial', from: [0, 91, 154, 0.35], to: [0, 0, 0, 0.65], stops: [0, 1], blend: 'multiply' },
  },
]

export function findFilter(key: string | null | undefined): PhotoFilter | null {
  return key ? (PHOTO_FILTERS.find((filter) => filter.key === key) ?? null) : null
}

export type ColorMatrix = [
  number,
  number,
  number,
  number,
  number,
  number,
  number,
  number,
  number,
  number,
  number,
  number,
]

function scaled(amount: number, offset = 0): ColorMatrix {
  return [amount, 0, 0, offset, 0, amount, 0, offset, 0, 0, amount, offset]
}

export function opMatrix([name, value]: FilterOp): ColorMatrix {
  if (name === 'brightness') {
    return scaled(value)
  }
  if (name === 'contrast') {
    return scaled(value, 0.5 - 0.5 * value)
  }
  if (name === 'sepia') {
    const k = 1 - Math.min(1, value)
    return [
      0.393 + 0.607 * k,
      0.769 - 0.769 * k,
      0.189 - 0.189 * k,
      0,
      0.349 - 0.349 * k,
      0.686 + 0.314 * k,
      0.168 - 0.168 * k,
      0,
      0.272 - 0.272 * k,
      0.534 - 0.534 * k,
      0.131 + 0.869 * k,
      0,
    ]
  }
  if (name === 'grayscale') {
    const k = 1 - Math.min(1, value)
    return [
      0.2126 + 0.7874 * k,
      0.7152 - 0.7152 * k,
      0.0722 - 0.0722 * k,
      0,
      0.2126 - 0.2126 * k,
      0.7152 + 0.2848 * k,
      0.0722 - 0.0722 * k,
      0,
      0.2126 - 0.2126 * k,
      0.7152 - 0.7152 * k,
      0.0722 + 0.9278 * k,
      0,
    ]
  }
  if (name === 'saturate') {
    const s = value
    return [
      0.213 + 0.787 * s,
      0.715 - 0.715 * s,
      0.072 - 0.072 * s,
      0,
      0.213 - 0.213 * s,
      0.715 + 0.285 * s,
      0.072 - 0.072 * s,
      0,
      0.213 - 0.213 * s,
      0.715 - 0.715 * s,
      0.072 + 0.928 * s,
      0,
    ]
  }
  const angle = (value * Math.PI) / 180
  const c = Math.cos(angle)
  const s = Math.sin(angle)
  return [
    0.213 + c * 0.787 - s * 0.213,
    0.715 - c * 0.715 - s * 0.715,
    0.072 - c * 0.072 + s * 0.928,
    0,
    0.213 - c * 0.213 + s * 0.143,
    0.715 + c * 0.285 + s * 0.14,
    0.072 - c * 0.072 - s * 0.283,
    0,
    0.213 - c * 0.213 - s * 0.787,
    0.715 - c * 0.715 + s * 0.715,
    0.072 + c * 0.928 + s * 0.072,
    0,
  ]
}
