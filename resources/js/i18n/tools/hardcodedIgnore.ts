export interface IgnoredText {
  text: string
  reason: string
}

export const IGNORED_TEXT: IgnoredText[] = [
  { text: 'Pixelfed', reason: 'product name' },
  { text: 'ActivityPub', reason: 'protocol name' },
  { text: 'Mastodon', reason: 'product name' },
  { text: 'GitHub', reason: 'product name' },
  { text: 'Crowdin', reason: 'product name' },
  { text: 'JPEG', reason: 'file format' },
  { text: 'PNG', reason: 'file format' },
  { text: 'GIF', reason: 'file format' },
  { text: 'MP4', reason: 'file format' },
  { text: 'URL', reason: 'technical term' },
  { text: 'API', reason: 'technical term' },
  { text: 'OK', reason: 'technical term' },
  { text: 'Pentax K1000', reason: 'example camera model in a placeholder' },
  { text: 'SMC 50mm F2', reason: 'example lens model in a placeholder' },
  { text: 'mm', reason: 'unit symbol' },
  { text: 's', reason: 'unit symbol' },
  { text: 'ƒ/', reason: 'aperture symbol' },
  { text: 'ISO', reason: 'photography term' },
  { text: 'EV', reason: 'photography term' },
  { text: 'mastodon.example', reason: 'example server name in a placeholder' },
  { text: 'username@example.social', reason: 'example handle in a placeholder' },
  { text: 'example.social', reason: 'example domain in a placeholder' },
  { text: '!fediverse@lemmy.world', reason: 'example group handle passed to a message slot' },
  { text: 'you@example.org', reason: 'example address in a placeholder' },
  { text: 'name@example.com', reason: 'example address in a placeholder' },
  { text: 'https://example.com/callback', reason: 'example URL in a placeholder' },
  { text: 'https://', reason: 'URL scheme placeholder' },
  { text: 'mastodon.social\npixelfed.art\n*.example.com', reason: 'example domains in a placeholder' },
  { text: 'spam.example', reason: 'example domain in a placeholder' },
  { text: 'example.com', reason: 'example domain in a placeholder' },
  { text: 'someone@example.com', reason: 'example address in a placeholder' },
  { text: 'newperson', reason: 'example username in a placeholder' },
  { text: '@username', reason: 'example handle in a placeholder' },
  { text: '#filmisnotdead', reason: 'example hashtag in a placeholder' },
  { text: 'film_camera', reason: 'example shortcode in a placeholder' },
  { text: 'text-small', reason: 'CSS class passed as a prop' },
  { text: 'text-caption', reason: 'CSS class passed as a prop' },
  { text: 'admin@example.com', reason: 'example address in a placeholder' },
  { text: 'mastodon.social', reason: 'example domain in a placeholder' },
  { text: 'https://cap.example.com', reason: 'example URL in a placeholder' },
  { text: 'us-east-1', reason: 'example region in a placeholder' },
  { text: 'https://s3.us-east-1.amazonaws.com', reason: 'example URL in a placeholder' },
  { text: 'https://media.example.com', reason: 'example URL in a placeholder' },
  { text: '!film@lemmy.world', reason: 'example group handle in a placeholder' },
  { text: 'iplocate.io', reason: 'service domain used as link text' },
  { text: 'IPLocate.io', reason: 'service name used as link text' },
  { text: 'partner.klipy.com', reason: 'service domain used as link text' },
  { text: 'AS', reason: 'autonomous system prefix' },
  { text: 'GB', reason: 'storage unit' },
  { text: 'CSS', reason: 'technical term' },
  { text: 'A', reason: 'keyboard shortcut key' },
  { text: 'Q', reason: 'keyboard shortcut key' },
  { text: 'R', reason: 'keyboard shortcut key' },
]

const lookup = new Set(IGNORED_TEXT.map((entry) => entry.text))

export function ignoredText(text: string): boolean {
  return lookup.has(text)
}
