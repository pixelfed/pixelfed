import type { GroupRanking, GroupScope } from '@/types/groups'
import type { IconName } from '@/utils/ionicons'

export const FEATURED_TOPICS = 6

const ICONS: Record<string, IconName> = {
  general: 'chatbubbles-outline',
  photography: 'camera-outline',
  fediverse: 'planet-outline',
  'compsci-programming': 'code-slash-outline',
  'causes-movements': 'megaphone-outline',
  humor: 'happy-outline',
  'science-tech': 'flask-outline',
  travel: 'airplane-outline',
  'buy-sell': 'pricetag-outline',
  business: 'briefcase-outline',
  style: 'shirt-outline',
  animals: 'paw-outline',
  'sports-fitness': 'bicycle-outline',
  education: 'school-outline',
  arts: 'color-palette-outline',
  entertainment: 'film-outline',
  'faith-spirituality': 'flower-outline',
  'relationships-identity': 'heart-outline',
  parenting: 'balloon-outline',
  'hobbies-interests': 'sparkles-outline',
  'food-drink': 'restaurant-outline',
  'vehicles-commutes': 'car-outline',
  'civics-community': 'people-outline',
}

export function topicIcon(slug: string): IconName {
  return ICONS[slug] ?? 'pricetag-outline'
}

export function topicRoute(slug: string) {
  return { name: 'groupsTopic', params: { slug } }
}

export function growingRoute(scope: GroupScope, by: GroupRanking) {
  return { name: 'groupsGrowing', query: { scope, by } }
}

export function scopeOf(value: unknown): GroupScope {
  return value === 'elsewhere' ? 'elsewhere' : 'here'
}

export function rankingOf(value: unknown): GroupRanking {
  return value === 'members' ? 'members' : 'posts'
}
