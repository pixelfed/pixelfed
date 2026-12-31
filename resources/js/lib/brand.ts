import { reactive } from 'vue'

export type BrandLogoStyle = 'mark' | 'color' | 'tint' | 'letter' | 'own' | 'none'

export interface BrandPicture {
  src: string
  srcset?: string
  round?: boolean
}

export const MARK_PATH =
  'M25 50C11.193 50 0 38.807 0 25S11.193 0 25 0s25 11.193 25 25-11.193 25-25 25zm-1.985-19.542h4.586c4.32 0 7.823-3.41 7.823-7.615 0-4.206-3.502-7.616-7.823-7.616h-6.619c-2.492 0-4.513 1.967-4.513 4.394v17.1l6.546-6.263z'

interface BrandWide {
  src: string
  width: number
  height: number
  page: { light: boolean; dark: boolean }
  bar: { light: boolean; dark: boolean }
}

export interface Brand {
  name: string
  logo: BrandLogoStyle
  letter: string
  images: {
    logo: BrandPicture | null
    logo_dark: BrandPicture | null
    wide: BrandWide | null
    banner: BrandPicture | null
    avatar: string | null
    touch: string | null
  }
  theme: { light: string; dark: string }
  bar: { light: boolean; dark: boolean } | null
}

const DEFAULT: Brand = {
  name: 'Pixelfed',
  logo: 'mark',
  letter: 'P',
  images: { logo: null, logo_dark: null, wide: null, banner: null, avatar: null, touch: null },
  theme: { light: '#ffffff', dark: '#0b0b0c' },
  bar: null,
}

function read(): Brand {
  try {
    return { ...DEFAULT, ...JSON.parse(document.getElementById('app')?.dataset.brand ?? '{}') }
  } catch {
    return DEFAULT
  }
}

export const brand = reactive<Brand>(read())

export function applyBrand(page: Brand, css: string) {
  Object.assign(brand, page)
  let sheet = document.getElementById('brand-css')
  if (!sheet) {
    sheet = document.createElement('style')
    sheet.id = 'brand-css'
    document.head.insertBefore(sheet, document.getElementById('custom-css'))
  }
  sheet.textContent = css
}
