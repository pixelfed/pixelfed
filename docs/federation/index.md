---
title: How Pixelfed federates
description: Addresses, signatures, activities and what is stored.
---

Pixelfed uses [ActivityPub](https://www.w3.org/TR/activitypub/), like Mastodon. This page is for people who work on other ActivityPub software, and for admins who want to know what goes on. For real payloads, see [Activity examples](/federation/examples).

Pixelfed reads activities as plain JSON. It doesn't process JSON-LD, so use the usual property names.

## Finding accounts

| Address | What it is |
| --- | --- |
| `/.well-known/webfinger` | Turns `user@domain` into an actor. Groups are `!group@domain`. |
| `/.well-known/host-meta` | Points to WebFinger |
| `/.well-known/nodeinfo` | Links to NodeInfo 2.0 and the instance actor |
| `/i/actor` | The instance actor, an `Application` that signs requests made by the server |

## Actors

Each account is a `Person` at `https://domain/users/{username}`. A group is a `Group` at `https://domain/groups/{id}`.

Besides the usual properties, a `Person` can have:

| Property | What it is |
| --- | --- |
| `alsoKnownAs`, `movedTo` | Account moves |
| `attachment` | Profile links, as `PropertyValue` like on Mastodon |
| `interactionPolicy.canFeature` | Who can add this account to a starter kit |
| `interactionPolicy.canCollect` | Who can add this account's posts to a collection |
| `featuredCollections` | The account's [starter kits](/federation/feps#starter-kits-fep-7aa9) |
| `postCollections`, `pinnedCollections` | The account's [collections](#collections) |
| `preferredLicense` | The license new posts get by default |
| `assertionMethod` | Extra public keys |
| `suspended` | The account is suspended or being deleted |

`totalItems` on followers and following is 0 if the person hides it. The outbox is empty for private accounts.

## Signatures

Every request Pixelfed sends is signed. It accepts and sends two formats:

- the older `draft-cavage` signatures that most servers use
- HTTP Message Signatures, [RFC 9421](https://www.rfc-editor.org/rfc/rfc9421)

It tries draft-cavage first. If a server answers with a 400 or 401, it tries RFC 9421 and remembers which one worked for 30 days. To turn the order around, set :env[AP_HTTP_SIGNATURE_FORMAT] to `rfc9421`.

Incoming activities have to be signed by the account that sent them. RFC 9421 signatures can use RSA, ECDSA, Ed25519 or ML-DSA.

### Other key types

Pixelfed signs with RSA by default. For RFC 9421 it can use Ed25519, or ML-DSA, which is made to hold up against quantum computers. ML-DSA needs PHP built with OpenSSL 3.5 or newer. Few servers can check these yet, so there is no reason to switch unless you are testing.

```bash [Shell]
php artisan app:signing-keys status
```

If you set :env[AP_HTTP_SIGNATURE_ALGORITHM] to one of them, Pixelfed creates each key the first time it needs it. To create them all at once:

```bash [Shell]
php artisan app:signing-keys generate --all --instance --algorithm=ed25519
```

The RSA key stays in place, and the new ones are published in `assertionMethod`.

### Signed fetches

When an admin [requires signed requests](/configure/private-servers#signed-requests), GET requests for posts, collections and full actors need a signature too. Without one the answer is a 401. Actors are an exception. They still answer with the properties needed to check a signature, so two servers that both require this can talk to each other.

## Activities

| Activity | What for |
| --- | --- |
| `Create` | Posts and comments (`Note`), polls (`Question`), direct messages, collections |
| `Update` | Edited posts, profiles, collections and starter kits |
| `Delete` | Deleted posts, accounts, stories and collections, and quotes someone took back |
| `Follow`, `Accept`, `Reject` | Follows and answers to requests |
| `Like`, `Announce` | Likes and shares |
| `Undo` | Taking back a follow, like, share or block |
| `Block` | Blocks, sent through [block sync](/federation/feps#block-sync-fep-070c) |
| `Flag` | Reports |
| `Move` | Account moves |
| `QuoteRequest` | Asking to [quote a post](/federation/feps#quote-posts-fep-044f) |
| `FeatureRequest` | Asking to add someone to a [starter kit](/federation/feps#starter-kits-fep-7aa9) |
| `ReplyRequest` | Asking to comment on a [protected post](/federation/feps#protected-comments-fep-3a95) |
| `Add`, `Remove` | Stories, collections, starter kits, circles, protected comments, and pinned posts and moderators in groups |
| `Leave` | Leaving a circle |

Activities bigger than 1 MB are refused. Change that with :env[AP_MAX_PAYLOAD_SIZE].

## Extra properties on posts

| Property | What it is |
| --- | --- |
| `blurhash` | A blurred preview of each photo ([blurhash](https://blurha.sh)) |
| `focalPoint` | The part of a photo to keep when it is cropped, like on Mastodon |
| `sensitive`, `summary` | The content warning |
| `contentMap` | The language of the text |
| `capabilities` | `announce`, `like` and `reply`. The value is empty when that isn't allowed. |
| `commentsEnabled` | Whether comments are open |
| `interactionPolicy` | Who can quote the post, or comment on a protected one |
| `quote`, `quoteAuthorization` | The quoted post and the proof that it is allowed |
| `location` | A `Place` with a name, a country, and coordinates if they are exact |
| `license` | The license, on the post or on one attachment |
| `exifData` | Camera details on an attachment |
| `digitalSourceType`, `contentCredentials` | [Content Credentials](/configure/content-credentials) on an attachment |
| `replies`, `context` | Where to fetch the rest of the conversation |

## Stories

Stories are sent to Pixelfed servers with `Add`, and removed with `Delete`. These Pixelfed activities go with them: `View`, `Story:Reaction`, `Story:Reply`, `Story:Vote` and `Story:PollResults`.

## Collections

A collection is a `PostCollection` at `https://domain/c/{id}`, a type from the Pixelfed namespace. It has a name, an optional summary and cover, and an ordered list of links to posts. Actors list theirs in `postCollections` and `pinnedCollections`.

Followers' servers get a `Create`, `Update` or `Delete` when a collection changes. When a post goes in or out, they get an `Add` or `Remove`, and so does the server of the post's author. That server can send a `Remove` back if the author doesn't want their post there.

Only public collections by public accounts are available. Before you show a post in one, check `canCollect` on its author.

## Groups

Groups work like Lemmy communities, with [FEP-1b12](https://codeberg.org/fediverse/fep/src/branch/main/fep/1b12/fep-1b12.md). People follow the group to join. They send posts to it, and it sends each activity on to its members in an `Announce`. Posts are `Page` objects with a title, and comments are `Note`.

Pixelfed also supports group walls from [FEP-400e](https://codeberg.org/fediverse/fep/src/branch/main/fep/400e/fep-400e.md), which Smithereen uses.

Members of private groups are approved first. Posts in them are addressed to the group's followers and are only sent to servers whose software keeps them private.

## Direct messages

A message is a `Note` addressed to its recipients, with a `Mention` for each. For people on Lemmy and PieFed it is a `ChatMessage` instead. Pixelfed reads both, and a `Like` on a message.

## PeerTube

Pixelfed reads PeerTube videos and shows them with PeerTube's own player. It doesn't copy the video. Comments and likes go back to the PeerTube server, and people can follow channels.

## What is stored

A post from another server is saved when someone here follows the author, when it replies to or mentions someone here, or when someone looks it up. Other posts are dropped, unless :env[AP_INGEST_STORE_NOTES_WITHOUT_FOLLOWERS] is on. Pixelfed also fetches [missing replies and recent posts](/operate/servers#missing-posts-and-replies).

Photos and videos load from the server they came from. With :env[MEDIA_REMOTE_STORE_CLOUD], copies are kept in your bucket.

Posts that arrive more than a week late don't show up in home feeds.

## Sending

Pixelfed sends one copy to each server's shared inbox. Servers that are down are [skipped for a while](/operate/servers#when-a-server-stops-answering). Nothing is sent unless `APP_ENV` is `production`.

## Test it

`php artisan app:federation` checks your server, and `--remote=@user@domain` tests another one. See [Troubleshooting](/troubleshooting#check-federation-with-appfederation).
