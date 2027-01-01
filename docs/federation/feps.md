---
title: Supported FEPs
description: Extensions to ActivityPub that Pixelfed supports.
---

[Fediverse Enhancement Proposals](https://codeberg.org/fediverse/fep) are extensions that define features with strict schemas that implementations support. They power new and innovative features across platforms so that people can use them no matter where they call home.

| FEP | What it is for | In Pixelfed |
| --- | --- | --- |
| [FEP-044f](https://codeberg.org/fediverse/fep/src/branch/main/fep/044f/fep-044f.md) | [Quote posts](#quote-posts-fep-044f) | Quoting and being quoted |
| [FEP-7aa9](https://codeberg.org/fediverse/fep/src/branch/main/fep/7aa9/fep-7aa9.md) | [Starter kits](#starter-kits-fep-7aa9) | Making, opening and being in them |
| [FEP-3a95](https://codeberg.org/fediverse/fep/src/branch/main/fep/3a95/fep-3a95.md) | [Protected comments](#protected-comments-fep-3a95) | Sending and receiving |
| [FEP-1b12](https://codeberg.org/fediverse/fep/src/branch/main/fep/1b12/fep-1b12.md) | [Groups](/federation#groups) | Hosting and joining |
| [FEP-400e](https://codeberg.org/fediverse/fep/src/branch/main/fep/400e/fep-400e.md) | Group walls, as in Smithereen | Hosting and joining |
| [FEP-3b86](https://codeberg.org/fediverse/fep/src/branch/main/fep/3b86/fep-3b86.md) | [Activity Intents](#activity-intents-fep-3b86) | Sending and receiving |
| [FEP-8fcf](https://codeberg.org/fediverse/fep/src/branch/main/fep/8fcf/fep-8fcf.md) | [Follower sync](#follower-sync-fep-8fcf) | Sending and receiving |
| [FEP-070c](https://codeberg.org/fediverse/fep/src/branch/main/fep/070c/fep-070c.md) | [Block sync](#block-sync-fep-070c) | Sending and receiving |
| [FEP-6757](https://codeberg.org/fediverse/fep/src/branch/main/fep/6757/fep-6757.md) | [Licenses](#licenses-fep-6757) | Sending and receiving |
| [FEP-5837](https://codeberg.org/fediverse/fep/src/branch/main/fep/5837/fep-5837.md) | [Content Credentials](#content-credentials-fep-5837) | Sending and receiving |
| [FEP-ee3a](https://codeberg.org/fediverse/fep/src/branch/main/fep/ee3a/fep-ee3a.md) | [Camera details](#camera-details-fep-ee3a) | Sending and receiving |
| [FEP-521a](https://codeberg.org/fediverse/fep/src/branch/main/fep/521a/fep-521a.md) | [Extra public keys](/federation#other-key-types) | Sending and receiving |
| [FEP-844e](https://codeberg.org/fediverse/fep/src/branch/main/fep/844e/fep-844e.md) | Saying what a server supports | Used for protected comments |

## Quote posts (FEP-044f)

Each public or unlisted post says who can quote it, in `interactionPolicy.canQuote`. The default is everyone. People can change that for their account or for one post.

To quote a post, a server sends a `QuoteRequest`. Pixelfed answers with an `Accept` that links to a `QuoteAuthorization`, or with a `Reject`. When the author takes a quote back, Pixelfed sends a `Delete` for the authorization.

Quotes made on Pixelfed also have the older `quoteUri` and `_misskey_quote` properties, plus a link in the text for software that doesn't show quotes.

## Starter kits (FEP-7aa9)

A [starter kit](/features/starter-kits) is a `FeaturedCollection`. Each person in it is a `FeaturedItem` with a link to proof that they agreed. Mastodon uses the same format.

To add someone from another server, Pixelfed sends a `FeatureRequest` and waits for the answer. When a request comes in, it is answered based on the person's `canFeature` setting. The default is everyone. If someone took themselves out of a kit, later requests from that kit are rejected.

## Protected comments (FEP-3a95)

With [protected comments](/features/comments-and-circles#protected-comments), the author's server decides which comments belong to a post and passes them on.

1. The post is a `GatedNote` with a `canReply` policy. Software that doesn't know this type ignores it.
2. A commenter's server sends a `ReplyRequest` to the author with the comment in `instrument`.
3. The author's server answers with `Accept` and a `ReplyAuthorization`, or with `Reject`. If the author has to decide, nothing is sent until they do.
4. Accepted comments are sent on with `Add`, and removed ones with `Remove`.

A server shows that it supports this by listing `https://w3id.org/fep/3a95` in `implements` on its instance actor. Pixelfed only sends protected posts to Pixelfed servers that list it.

[Circles](/features/comments-and-circles#circles) use the same method. The circle is a `Collection` that only its members' servers can fetch.

## Activity Intents (FEP-3b86)

WebFinger lists links for following, liking, sharing and posting. A button on another website can use them to send people to their own server, where they finish the action. Pixelfed uses the same links to send its visitors home.

Turn it off with :env[ACTIVITY_INTENTS].

## Follower sync (FEP-8fcf)

Sometimes an unfollow never arrives, and a server keeps showing someone's followers-only posts to people who left. To fix that, Pixelfed sends a `Collection-Synchronization` header with those posts. It has a fingerprint of the author's followers on the receiving server. If it doesn't match, that server fetches the list and corrects its own.

Settings: :env[AP_FOLLOWERS_SYNC], :env[AP_FOLLOWERS_SYNC_COOLDOWN], :env[AP_FOLLOWERS_SYNC_MAX_PAGES].

## Block sync (FEP-070c)

When someone blocks an account on another server, Pixelfed tells that server, so the block works on both sides. The lists are compared once a day at `/f/block_sync`.

To honor blocks from others without sharing the ones made here, turn off :env[AP_BLOCK_SYNC_DISCLOSE].

Settings: :env[AP_BLOCK_SYNC], :env[AP_BLOCK_SYNC_COOLDOWN], :env[AP_BLOCK_SYNC_MAX_PAGES], :env[AP_BLOCK_SYNC_RECONCILE_LIMIT].

## Licenses (FEP-6757)

People can choose a license, such as Creative Commons, for each photo and set a default. It is sent as `license` on the post or the attachment, and the default as `preferredLicense` on the actor. "All rights reserved" is not sent.

Pixelfed sends license links without a slash at the end, and accepts them with or without one.

## Content Credentials (FEP-5837)

With [Content Credentials](/configure/content-credentials) on, attachments can have two more properties from the `https://w3id.org/fep/5837` context:

| Property | What it is |
| --- | --- |
| `digitalSourceType` | The [IPTC digital source type](https://cv.iptc.org/newscodes/digitalsourcetype/), such as `trainedAlgorithmicMedia` for an AI image |
| `contentCredentials` | `validationState` (`Trusted`, `Valid` or `Invalid`), `signer` and `claimGenerator` |

Only the result is sent, not the credentials themselves, so the receiving server doesn't need any C2PA tools.

```jsonc [attachment]
{
  "type": "Image",
  "mediaType": "image/jpeg",
  "url": "https://pixelfed.example/storage/m/_v2/1234/abcd.jpg",
  "digitalSourceType": "http://cv.iptc.org/newscodes/digitalsourcetype/trainedAlgorithmicMedia",
  "contentCredentials": {
    "validationState": "Valid",
    "signer": "Example AI Inc.",
    "claimGenerator": "Example Image Generator"
  }
}
```

## Camera details (FEP-ee3a)

If the author shows [camera details](/configure/media#camera-details), each photo has an `exifData` list with the camera, lens and settings. The date is only included if they allow it, and the location never is. Details from other servers are shown in the same way.
