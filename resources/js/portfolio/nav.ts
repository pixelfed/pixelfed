import { inject, type InjectionKey } from 'vue'
import type { PortfolioTarget } from './types'

export interface PortfolioNav {
  interactive: boolean
  href: (target: PortfolioTarget) => string
  go: (target: PortfolioTarget, event: MouseEvent) => void
}

export const NAV_KEY: InjectionKey<PortfolioNav> = Symbol('portfolio-nav')

export const inertNav: PortfolioNav = {
  interactive: false,
  href: () => '#',
  go: (_target, event) => event.preventDefault(),
}

export function usePortfolioNav(): PortfolioNav {
  return inject(NAV_KEY, inertNav)
}
