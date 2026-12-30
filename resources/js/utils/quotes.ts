import type { QuoteApproval } from '@/types/pixelfed'

export function quoteHint(approval: QuoteApproval | null | undefined, acct: string): string {
  if (!approval || approval.current_user === 'automatic') {
    return 'Add your own words or photos'
  }
  if (approval.current_user === 'manual') {
    return `${acct} will be asked to approve`
  }
  switch (approval.reason) {
    case 'off':
      return `${acct} turned off quotes`
    case 'followers':
      return `Only followers of ${acct} can quote`
    case 'following':
      return `Only people ${acct} follows can quote`
    case 'unsupported':
      return 'Their server does not support quotes'
    case 'audience':
      return 'Only public and unlisted posts can be quoted'
    default:
      return "You can't quote this post"
  }
}
