---
title: Activity examples
description: The JSON Pixelfed sends and accepts.
---

These come from a test server at `pixelfed.test`. Many are shortened, and real ones can have more properties. The files are in `snippets/activitypub/` in the [docs repository](https://github.com/pixelfed/docs).

## Actors and collections

### Person actor

A local account's actor document. Fetch it from `https://domain/users/{username}` with an `Accept: application/activity+json` header.

```jsonc [actor_object.json]
{
    "id": "https://example.org/users/dansup",
    "type": "Person",
    "following": "https://example.org/users/dansup/following",
    "followers": "https://example.org/users/dansup/followers",
    "inbox": "https://example.org/users/dansup/inbox",
    "outbox": "https://example.org/users/dansup/outbox",
    "preferredUsername": "dansup",
    "name": "dansup",
    "summary": "Example summary",
    "url": "https://example.org/dansup",
    "manuallyApprovesFollowers": false,
    "indexable": true,
    "publicKey": {
        "id": "https://example.org/users/dansup#main-key",
        "owner": "https://example.org/users/dansup",
        "publicKeyPem": "-----BEGIN PUBLIC KEY--..."
    },
    "icon": {
        "type": "Image",
        "mediaType": "image/jpeg",
        "url": "https://example.org/avatars/avatar.jpg"
    },
    "endpoints": {
        "sharedInbox": "https://example.org/f/inbox"
    },
    "alsoKnownAs": [
        "https://example.net/users/dansup"
    ]
}
```

### Followers collection

`totalItems` is 0 when the person hides their followers.

```jsonc [followers_collection.json]
{
    "@context": "https://www.w3.org/ns/activitystreams",
    "id": "https://pixelfed.test/users/pixelfed/followers",
    "type": "OrderedCollection",
    "totalItems": 18189
}
```

### Following collection

`totalItems` is 0 when the person hides who they follow.

```jsonc [following_collection.json]
{
    "@context": "https://www.w3.org/ns/activitystreams",
    "id": "https://pixelfed.test/users/pixelfed/following",
    "type": "OrderedCollection",
    "totalItems": 2
}
```

### Outbox

Public posts by the account. Empty for private accounts.

```jsonc [outbox_collection.json]
{
    "@context": "https://www.w3.org/ns/activitystreams",
    "id": "https://pixelfed.test/users/pixelfed/outbox",
    "type": "OrderedCollection",
    "totalItems": 22
}
```

### Post context

The `@context` Pixelfed sends with posts, including its extension properties.

```jsonc [status_context.json]
"@context": [
    "https://w3id.org/security/v1",
    "https://www.w3.org/ns/activitystreams",
    {
        "Hashtag": "as:Hashtag",
        "sensitive": "as:sensitive",
        "schema": "http://schema.org/",
        "pixelfed": "http://pixelfed.org/ns#",
        "commentsEnabled": {
            "@id": "pixelfed:commentsEnabled",
            "@type": "schema:Boolean"
        },
        "capabilities": {
            "@id": "pixelfed:capabilities",
            "@container": "@set"
        },
        "announce": {
            "@id": "pixelfed:canAnnounce",
            "@type": "@id"
        },
        "like": {
            "@id": "pixelfed:canLike",
            "@type": "@id"
        },
        "reply": {
            "@id": "pixelfed:canReply",
            "@type": "@id"
        },
        "toot": "http://joinmastodon.org/ns#",
        "Emoji": "toot:Emoji",
        "blurhash": "toot:blurhash"
    }
]
```

## Posts

### Create a post

A new post, delivered to followers.

```jsonc [create_note.json]
{
    "@context": [
        "https://w3id.org/security/v1",
        "https://www.w3.org/ns/activitystreams",
        {
            "Hashtag": "as:Hashtag",
            "sensitive": "as:sensitive",
            "schema": "http://schema.org/",
            "pixelfed": "http://pixelfed.org/ns#",
            "commentsEnabled": {
                "@id": "pixelfed:commentsEnabled",
                "@type": "schema:Boolean"
            },
            "capabilities": {
                "@id": "pixelfed:capabilities",
                "@container": "@set"
            },
            "announce": {
                "@id": "pixelfed:canAnnounce",
                "@type": "@id"
            },
            "like": {
                "@id": "pixelfed:canLike",
                "@type": "@id"
            },
            "reply": {
                "@id": "pixelfed:canReply",
                "@type": "@id"
            },
            "toot": "http://joinmastodon.org/ns#",
            "Emoji": "toot:Emoji",
            "blurhash": "toot:blurhash"
        }
    ],
    "id": "https://pixelfed.test/p/admin/1/activity",
    "type": "Create",
    "actor": "https://pixelfed.test/users/admin",
    "published": "2018-05-31T21:57:27+00:00",
    "to": [
        "https://www.w3.org/ns/activitystreams#Public"
    ],
    "cc": [
        "https://pixelfed.test/users/admin/followers"
    ],
    "object": {
        "id": "https://pixelfed.test/p/admin/1",
        "type": "Note",
        "summary": null,
        "content": "Hello Fediverse! <a href='https://pixelfed.test/discover/tags/pixelfed' class='mention hashtag status-link' rel='noopener'>#pixelfed</a> <a href='https://pixelfed.test/discover/tags/dogsOfPixelFed' class='mention hashtag status-link' rel='noopener'>#dogsOfPixelFed</a>",
        "inReplyTo": null,
        "published": "2018-05-31T21:57:27+00:00",
        "url": "https://pixelfed.test/p/admin/1",
        "attributedTo": "https://pixelfed.test/users/admin",
        "to": [
            "https://www.w3.org/ns/activitystreams#Public"
        ],
        "cc": [
            "https://pixelfed.test/users/admin/followers"
        ],
        "sensitive": false,
        "attachment": [
            {
                "type": "Image",
                "mediaType": "image/jpeg",
                "url": "https://pixelfed.test/storage/m/image.jpeg",
                "name": null
            }
        ],
        "tag": [
            {
                "type": "Hashtag",
                "href": "https://pixelfed.test/discover/tags/pixelfed",
                "name": "#pixelfed"
            },
            {
                "type": "Hashtag",
                "href": "https://pixelfed.test/discover/tags/dogsofpixelfed",
                "name": "#dogsOfPixelFed"
            }
        ],
        "commentsEnabled": true,
        "capabilities": {
            "announce": "https://www.w3.org/ns/activitystreams#Public",
            "like": "https://www.w3.org/ns/activitystreams#Public",
            "reply": "https://www.w3.org/ns/activitystreams#Public"
        },
        "location": null
    }
}
```

### Edit a post

```jsonc [update_note.json]
{
    "@context": [
        "https://w3id.org/security/v1",
        "https://www.w3.org/ns/activitystreams",
        {
            "Hashtag": "as:Hashtag",
            "sensitive": "as:sensitive",
            "schema": "http://schema.org/",
            "pixelfed": "http://pixelfed.org/ns#",
            "commentsEnabled": {
                "@id": "pixelfed:commentsEnabled",
                "@type": "schema:Boolean"
            },
            "capabilities": {
                "@id": "pixelfed:capabilities",
                "@container": "@set"
            },
            "announce": {
                "@id": "pixelfed:canAnnounce",
                "@type": "@id"
            },
            "like": {
                "@id": "pixelfed:canLike",
                "@type": "@id"
            },
            "reply": {
                "@id": "pixelfed:canReply",
                "@type": "@id"
            },
            "toot": "http://joinmastodon.org/ns#",
            "Emoji": "toot:Emoji"
        }
    ],
    "id": "https://pixelfed.test/p/dansup/567257798031955417#updates/4269",
    "type": "Update",
    "actor": "https://pixelfed.test/users/dansup",
    "published": "2023-05-26T21:01:10+00:00",
    "to": [
        "https://www.w3.org/ns/activitystreams#Public"
    ],
    "cc": [
        "https://pixelfed.test/users/dansup/followers",
        "https://example.net/users/pixelfed"
    ],
    "object": {
        "id": "https://pixelfed.test/p/dansup/567257798031955417",
        "type": "Note",
        "summary": null,
        "content": "Don't mind me, just testing post editing on <a class=\"u-url list-slug\" href=\"https://pixelfed.test/@pixelfed@example.net\" rel=\"external nofollow noopener\" target=\"_blank\">@pixelfed@example.net</a> \ud83d\ude09<br />\n<br />\nEdit: It works!!",
        "inReplyTo": null,
        "published": "2023-05-25T01:59:58+00:00",
        "url": "https://pixelfed.test/p/dansup/567257798031955417",
        "attributedTo": "https://pixelfed.test/users/dansup",
        "to": [
            "https://www.w3.org/ns/activitystreams#Public"
        ],
        "cc": [
            "https://pixelfed.test/users/dansup/followers",
            "https://example.net/users/pixelfed"
        ],
        "sensitive": false,
        "attachment": [
            {
                "type": "Image",
                "mediaType": "image/jpeg",
                "url": "https://example.org/m/1.jpg",
                "name": "Night sky"
            },
            {
                "type": "Image",
                "mediaType": "image/jpeg",
                "url": "https://example.org/m/2.jpg",
                "name": "Sunrise at dawn"
            }
        ],
        "tag": [
            {
                "type": "Mention",
                "href": "https://example.net/users/pixelfed",
                "name": "@pixelfed@example.net"
            }
        ],
        "commentsEnabled": true,
        "updated": "2023-05-26T21:01:10+00:00",
        "capabilities": {
            "announce": "https://www.w3.org/ns/activitystreams#Public",
            "like": "https://www.w3.org/ns/activitystreams#Public",
            "reply": "https://www.w3.org/ns/activitystreams#Public"
        },
        "location": null
    }
}
```

### Delete a post

```jsonc [delete_note.json]
{
    "@context": "https://www.w3.org/ns/activitystreams",
    "id": "https://pixelfed.test/p/admin/1#delete",
    "type": "Delete",
    "actor": "https://pixelfed.test/users/admin",
    "object": {
        "id": "https://pixelfed.test/p/admin/1",
        "type": "Tombstone"
    }
}
```

### Content warning

`sensitive` hides the media, and `summary` is the warning text.

```jsonc [note_sensitive.json]
{
    "@context": [
        "https://www.w3.org/ns/activitystreams",
        {
            "sensitive": "as:sensitive",
        }
    ],
    "id": "https://pixelfed.test/p/dansup/618893826647911311",
    "type": "Note",
    "summary": null,
    "content": "Happy #caturday!",
    "sensitive": false
}
```

### Comment controls

`announce`, `like` and `reply` are the public collection when allowed and null when turned off.

```jsonc [note_capabilities.json]
{
    "@context": [
        "https://www.w3.org/ns/activitystreams",
        {
            "pixelfed": "http://pixelfed.org/ns#",
            "commentsEnabled": {
                "@id": "pixelfed:commentsEnabled",
                "@type": "schema:Boolean"
            },
            "capabilities": {
                "@id": "pixelfed:capabilities",
                "@container": "@set"
            },
            "announce": {
                "@id": "pixelfed:canAnnounce",
                "@type": "@id"
            },
            "like": {
                "@id": "pixelfed:canLike",
                "@type": "@id"
            },
            "reply": {
                "@id": "pixelfed:canReply",
                "@type": "@id"
            },
        }
    ],
    "id": "https://pixelfed.test/p/dansup/618893826647911311",
    "type": "Note",
    "content": "Happy #caturday!",
    "capabilities": {
        "announce": "https://www.w3.org/ns/activitystreams#Public",
        "like": "https://www.w3.org/ns/activitystreams#Public",
        "reply": "https://www.w3.org/ns/activitystreams#Public"
    },
}
```

### Blurhash

Each attachment carries a blurhash placeholder.

```jsonc [blurhash_note.json]
{
    "@context": [
        "https://www.w3.org/ns/activitystreams",
        {
            "toot": "http://joinmastodon.org/ns#",
            "blurhash": "toot:blurhash"
        }
    ],

    "id": "https://pixelfed.test/p/dansup/618893826647911311",
    "type": "Note",
    "content": "Happy #caturday!",
    "attachment": [
        {
            "type": "Image",
            "mediaType": "image/jpeg",
            "url": "https://example.org/media/caturday.jpg",
            "blurhash": "UEE:0k_2oexa~pIVtRM{oH%L?bM{9F4nWB~W",
        }
    ]
}
```

### Location

A post tagged with a place.

```jsonc [location_note.json]
{
    "@context": [
        "https://www.w3.org/ns/activitystreams",
    ],
    "id": "https://pixelfed.test/p/dansup/75783646421848064",
    "type": "Note",
    "summary": null,
    "content": "Menlo Park, aka Pixelfed Park",
    "location": {
        "type": "Place",
        "name": "Menlo Park",
        "longitude": "-122.182190",
        "latitude": "37.453830",
        "country": "USA"
    }
}
```

### Camera details

Only the details the author shows, and never the location ([FEP-ee3a](/federation/feps#camera-details-fep-ee3a)).

```jsonc [note_exif.json]
"attachment": [
    {
        "type": "Image",
        "mediaType": "image/jpeg",
        "url": "https://pixelfed.test/storage/m/image.jpeg",
        "name": "A foggy river",
        "exifData": [
            { "@type": "PropertyValue", "name": "Make", "value": "Fujifilm" },
            { "@type": "PropertyValue", "name": "Model", "value": "X-T5" },
            { "@type": "PropertyValue", "name": "FocalLength", "value": "35 mm" },
            { "@type": "PropertyValue", "name": "FNumber", "value": "f/2" },
            { "@type": "PropertyValue", "name": "ExposureTime", "value": "1/250" },
            { "@type": "PropertyValue", "name": "PhotographicSensitivity", "value": "400" }
        ]
    }
]
```

### Custom emoji

Emoji are listed in `tag` and their shortcode appears in the text, as on Mastodon.

```jsonc [custom_emoji.json]
{
    "@context": [
        "https://www.w3.org/ns/activitystreams",
        {
            "toot": "http://joinmastodon.org/ns#",
            "Emoji": "toot:Emoji",
        }
    ],

    "id": "https://pixelfed.test/p/dansup/647727972628135937",
    "type": "Note",
    "content": "test :pixelfed: custom emoji",
    "tag": [
        {
            "id": "https://pixelfed.test/emojis/12",
            "type": "Emoji",
            "name": ":pixelfed:",
            "updated": "2022-01-21T02:01:03+00:00",
            "icon": {
                "type": "Image",
                "mediaType": "image/png",
                "url": "https://pixelfed.test/storage/emoji/12.png"
            }
        }
    ]
}
```

## Interactions

### Follow

```jsonc [follow.json]
{
    "@context": "https://www.w3.org/ns/activitystreams",
    "type": "Follow",
    "actor": "https://pixelfed.test/users/pixelfed",
    "object": "https://pixelfed.test/users/admin"
}
```

### Accept a follow

```jsonc [accept_follow.json]
{
    "@context": "https://www.w3.org/ns/activitystreams",
    "type": "Accept",
    "id": "https://pixelfed.test/users/john#accepts/follows/2985",
    "actor": "https://pixelfed.test/users/john",
    "object": {
        "type": "Follow",
        "id": "https://other.test/35860bf0-9930-4131-b5b4-31d2f31df873",
        "actor": "https://other.test/users/jane",
        "object": "https://pixelfed.test/users/john"
    }
}
```

### Reject a follow

```jsonc [reject_follow.json]
{
    "@context": "https://www.w3.org/ns/activitystreams",
    "type": "Reject",
    "id": "https://pixelfed.test/users/example#rejects/follows/4284",
    "actor": "https://pixelfed.test/users/example",
    "object": {
        "type": "Follow",
        "id": "https://other.test/follows/9k2hoq7pj105mcdm",
        "actor": "https://other.test/users/john",
        "object": "https://pixelfed.test/users/example"
    }
}
```

### Unfollow

```jsonc [undo_follow.json]
{
    "@context": "https://www.w3.org/ns/activitystreams",
    "id": "https://pixelfed.test/users/pixelfed#follow/1/undo",
    "type": "Undo",
    "actor": "https://pixelfed.test/users/pixelfed",
    "object": {
        "id": "https://pixelfed.test/users/pixelfed#follows/1",
        "actor": "https://pixelfed.test/users/pixelfed",
        "object": "https://pixelfed.test/users/admin",
        "type": "Follow"
    }
}
```

### Like

```jsonc [like.json]
{
    "@context": "https://www.w3.org/ns/activitystreams",
    "id": "https://pixelfed.test/users/admin#likes/1",
    "type": "Like",
    "actor": "https://pixelfed.test/users/admin",
    "object": "https://pixelfed.test/p/admin/1"
}
```

### Undo a like

```jsonc [undo_like.json]
{
    "@context": "https://www.w3.org/ns/activitystreams",
    "id": "https://pixelfed.test/users/admin#likes/1/undo",
    "type": "Undo",
    "actor": "https://pixelfed.test/users/admin",
    "object": {
        "id": "https://pixelfed.test/users/admin#likes/1",
        "type": "Like",
        "actor": "https://pixelfed.test/users/admin",
        "object": "https://pixelfed.test/p/admin/1"
    }
}
```

### Share

```jsonc [announce.json]
{
    "@context": "https://www.w3.org/ns/activitystreams",
    "id": "https://pixelfed.test/p/mike/631334127931904009/activity",
    "type": "Announce",
    "actor": "https://pixelfed.test/users/mike",
    "to": [
        "https://www.w3.org/ns/activitystreams#Public"
    ],
    "cc": [
        "https://pixelfed.test/users/mike",
        "https://pixelfed.test/users/mike/followers"
    ],
    "published": "2023-11-18T03:36:25+0000",
    "object": "https://pixelfed.test/p/dansup/630671772572999686"
}
```

### Undo a share

```jsonc [undo_announce.json]
{
    "@context": "https://www.w3.org/ns/activitystreams",
    "id": "https://pixelfed.test/p/dansup/12345/undo",
    "actor": "https://pixelfed.test/users/dansup",
    "type": "Undo",
    "object": {
        "id": "https://pixelfed.test/p/dansup/12345/activity",
        "type": "Announce",
        "actor": "https://pixelfed.test/users/dansup",
        "to": [
            "https://www.w3.org/ns/activitystreams#Public"
        ],
        "cc": [
            "https://pixelfed.test/users/dansup",
            "https://pixelfed.test/users/dansup/followers"
        ],
        "published": "2018-09-10T00:03:25+0000",
        "object": "https://pixelfed.test/p/dansup/11767"
    }
}
```

### Profile update

Sent when someone changes their name, bio or avatar.

```jsonc [update_person.json]
{
    "@context": [
        "https://w3id.org/security/v1",
        "https://www.w3.org/ns/activitystreams",
        {
            "pixelfed": "http://pixelfed.org/ns#",
            "manuallyApprovesFollowers": "as:manuallyApprovesFollowers",
            "alsoKnownAs": {
                "@id": "as:alsoKnownAs",
                "@type": "@id"
            },
            "movedTo": {
                "@id": "as:movedTo",
                "@type": "@id"
            },
            "indexable": "pixelfed:indexable"
        }
    ],
    "id": "https://pixelfed.test/users/admin#updates/1704185077",
    "actor": "https://pixelfed.test/users/admin",
    "type": "Update",
    "object": {
        "id": "https://pixelfed.test/users/admin",
        "type": "Person",
        "following": "https://pixelfed.test/users/admin/following",
        "followers": "https://pixelfed.test/users/admin/followers",
        "inbox": "https://pixelfed.test/users/admin/inbox",
        "outbox": "https://pixelfed.test/users/admin/outbox",
        "preferredUsername": "admin",
        "name": "Admin",
        "summary": "pixelfed.social Admin. Managed by @dansup",
        "url": "https://pixelfed.test/admin",
        "manuallyApprovesFollowers": false,
        "indexable": false,
        "publicKey": {
            "id": "https://pixelfed.test/users/admin#main-key",
            "owner": "https://pixelfed.test/users/admin",
            "publicKeyPem": "-----BEGIN PUBLIC KEY-----\nMIIBIjANBgkqhkiG9w0BAQEFAAOCAQ8AMIIBCgKCAQEAwrugl5+u144q5Lkpfajl\ntx32cSFxYoA0BpMCEThiq195kpMw3h7kAUIOatI9IpoXb70mQr27l1L7kMXoj3nQ\nGy1EvIpZ/8tjH6cGxh65Ld+PXI42qyjyHeGRXWpfKqVxiB3ip9gtDQyWSAjVbt33\nfjJcMXFQXxUeX8eUZ/EJ/6hlK7okfzP55w1UGBfrQETCmf7P2egqM1dCbx7cfZdJ\n4dcGULEAxwYSTtfmUTih/djT5oE7kif8GIr9pdMuobiHrI6BP/ELwFU9t3nIQhjv\nfYGS/I5qIMeF/hvZDcak3aXXejcAwF8MJSiqDJtWeB2t8+xi8HsfMm5NbSmFv6o5\nBwIDAQAB\n-----END PUBLIC KEY-----\n"
        },
        "icon": {
            "type": "Image",
            "mediaType": "image/jpeg",
            "url": "https://pixelfed.test/storage/avatars/avatar.png"
        },
        "endpoints": {
            "sharedInbox": "https://pixelfed.test/f/inbox"
        }
    }
}
```

## Stories

### Add a story

Stories are only sent to Pixelfed servers. The media link needs the token in the activity.

```jsonc [add_story.json]
{
    "@context": "https://www.w3.org/ns/activitystreams",
    "id": "https://pixelfed.test/stories/dansup/123456/activity",
    "type": "Add",
    "actor": "https://pixelfed.test/users/dansup",
    "to": [
        "https://pixelfed.test/users/dansup/followers"
    ],
    "object": {
        "id": "https://pixelfed.test/stories/dansup/123456",
        "type": "Story",
        "object": "bear:?t=XXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXX&u=https://pixelfed.test/stories/dansup/123456"
    }
}
```

### Delete a story

```jsonc [delete_story.json]
{
    "@context": "https://www.w3.org/ns/activitystreams",
    "id": "https://pixelfed.test/stories/dansup/123456#delete",
    "type": "Delete",
    "actor": "https://pixelfed.test/users/dansup",
    "object": {
        "id": "https://pixelfed.test/stories/dansup/123456",
        "type": "Story"
    }
}
```

## Protected comments

### A post with protected comments

`GatedNote` keeps software that doesn't support this from showing the post with open replies. It is only sent to servers that support [FEP-3a95](/federation/feps#protected-comments-fep-3a95).

```jsonc [gated_note.json]
{
    "@context": [
        "https://www.w3.org/ns/activitystreams",
        "https://gotosocial.org/ns",
        "https://w3id.org/fep/044f",
        "https://w3id.org/fep/3a95"
    ],
    "id": "https://pixelfed.test/p/dansup/567257798031955417/activity",
    "type": "Create",
    "actor": "https://pixelfed.test/users/dansup",
    "published": "2026-12-21T10:00:00+00:00",
    "to": [
        "https://www.w3.org/ns/activitystreams#Public"
    ],
    "cc": [
        "https://pixelfed.test/users/dansup/followers"
    ],
    "object": {
        "id": "https://pixelfed.test/p/dansup/567257798031955417",
        "type": "GatedNote",
        "content": "Comments are for followers",
        "attributedTo": "https://pixelfed.test/users/dansup",
        "context": "https://pixelfed.test/p/dansup/567257798031955417/context",
        "to": [
            "https://www.w3.org/ns/activitystreams#Public"
        ],
        "cc": [
            "https://pixelfed.test/users/dansup/followers"
        ],
        "interactionPolicy": {
            "canReply": {
                "automaticApproval": ["https://pixelfed.test/users/dansup/followers"],
                "manualApproval": ["https://www.w3.org/ns/activitystreams#Public"]
            },
            "canLike": {
                "automaticApproval": ["https://www.w3.org/ns/activitystreams#Public"],
                "manualApproval": []
            },
            "canAnnounce": {
                "automaticApproval": ["https://pixelfed.test/users/dansup"],
                "manualApproval": []
            },
            "canQuote": {
                "automaticApproval": ["https://pixelfed.test/users/dansup"],
                "manualApproval": []
            }
        }
    }
}
```

## Collections and starter kits

### Collection

`orderedItems` has links to posts, which can be on any server. Collections with more than 20 posts are split into pages.

```jsonc [post_collection.json]
{
    "@context": [
        "https://www.w3.org/ns/activitystreams",
        {
            "pixelfed": "http://pixelfed.org/ns#",
            "PostCollection": "pixelfed:PostCollection",
            "sensitive": "as:sensitive"
        }
    ],
    "id": "https://pixelfed.test/c/912345678901234567",
    "type": "PostCollection",
    "attributedTo": "https://pixelfed.test/users/dansup",
    "name": "Winter",
    "summary": "<p>Snow, mostly.</p>",
    "url": "https://pixelfed.test/c/912345678901234567",
    "sensitive": false,
    "published": "2026-12-05T10:00:00+00:00",
    "updated": "2026-12-05T10:00:00+00:00",
    "totalItems": 2,
    "orderedItems": [
        "https://pixelfed.test/p/dansup/567257798031955417",
        "https://pixelfed.example/p/alice/567257798031955418"
    ]
}
```

### Starter kit

A `FeaturedCollection` from [FEP-7aa9](/federation/feps#starter-kits-fep-7aa9). Every item has proof that the person agreed.

```jsonc [starter_kit.json]
{
    "@context": [
        "https://www.w3.org/ns/activitystreams",
        {
            "toot": "http://joinmastodon.org/ns#",
            "discoverable": "toot:discoverable",
            "sensitive": "as:sensitive",
            "FeaturedCollection": "https://w3id.org/fep/7aa9#FeaturedCollection",
            "FeaturedItem": "https://w3id.org/fep/7aa9#FeaturedItem",
            "featuredObject": { "@id": "https://w3id.org/fep/7aa9#featuredObject", "@type": "@id" },
            "featureAuthorization": { "@id": "https://w3id.org/fep/7aa9#featureAuthorization", "@type": "@id" }
        }
    ],
    "id": "https://pixelfed.test/kits/912345678901234567",
    "type": "FeaturedCollection",
    "name": "Street photographers",
    "summary": "People to follow for street photos.",
    "attributedTo": "https://pixelfed.test/users/dansup",
    "url": "https://pixelfed.test/kits/912345678901234567",
    "sensitive": false,
    "discoverable": true,
    "published": "2026-12-05T10:00:00+00:00",
    "updated": "2026-12-05T10:00:00+00:00",
    "totalItems": 1,
    "orderedItems": [
        {
            "id": "https://pixelfed.test/kits/912345678901234567/items/1",
            "type": "FeaturedItem",
            "featuredObject": "https://mastodon.example/users/alice",
            "featureAuthorization": "https://mastodon.example/users/alice/feature_authorizations/1",
            "published": "2026-12-05T10:00:00+00:00"
        }
    ]
}
```

## Groups

### Group actor

```jsonc [group_actor.json]
{
    "@context": [
        "https://www.w3.org/ns/activitystreams",
        "https://w3id.org/security/v1",
        {
            "lemmy": "https://join-lemmy.org/ns#",
            "sm": "http://smithereen.software/ns#",
            "toot": "http://joinmastodon.org/ns#",
            "sensitive": "as:sensitive",
            "manuallyApprovesFollowers": "as:manuallyApprovesFollowers",
            "discoverable": "toot:discoverable",
            "postingRestrictedToMods": "lemmy:postingRestrictedToMods",
            "moderators": { "@type": "@id", "@id": "lemmy:moderators" },
            "featured": { "@type": "@id", "@id": "toot:featured" },
            "wall": { "@type": "@id", "@id": "sm:wall" },
            "accessType": "sm:accessType"
        }
    ],
    "id": "https://pixelfed.test/groups/687201346065063941",
    "type": "Group",
    "preferredUsername": "photography",
    "name": "Photography",
    "summary": "<p>Share your photos.</p>",
    "source": {
        "content": "Share your photos.",
        "mediaType": "text/markdown"
    },
    "url": "https://pixelfed.test/groups/687201346065063941",
    "inbox": "https://pixelfed.test/groups/687201346065063941/inbox",
    "outbox": "https://pixelfed.test/groups/687201346065063941/outbox",
    "followers": "https://pixelfed.test/groups/687201346065063941/followers",
    "featured": "https://pixelfed.test/groups/687201346065063941/featured",
    "moderators": "https://pixelfed.test/groups/687201346065063941/moderators",
    "attributedTo": "https://pixelfed.test/groups/687201346065063941/moderators",
    "wall": "https://pixelfed.test/groups/687201346065063941/wall",
    "accessType": "open",
    "postingRestrictedToMods": false,
    "manuallyApprovesFollowers": false,
    "discoverable": true,
    "sensitive": false,
    "endpoints": {
        "sharedInbox": "https://pixelfed.test/f/inbox"
    },
    "publicKey": {
        "id": "https://pixelfed.test/groups/687201346065063941#main-key",
        "owner": "https://pixelfed.test/groups/687201346065063941",
        "publicKeyPem": "-----BEGIN PUBLIC KEY--..."
    },
    "published": "2026-12-06T10:00:00+00:00"
}
```

### Post in a group

The group's server sends each post to every member's server. The `Announce` here is shortened to leave out the context.

```jsonc [group_activity.json]
{
    "id": "https://pixelfed.test/groups/687201346065063941/activities/0b0f3a52-6f3e-4f0e-9a43-2f6a0f1c7d11",
    "type": "Announce",
    "actor": "https://pixelfed.test/groups/687201346065063941",
    "to": [
        "https://www.w3.org/ns/activitystreams#Public"
    ],
    "cc": [
        "https://pixelfed.test/groups/687201346065063941/followers"
    ],
    "object": {
        "type": "Create",
        "actor": "https://pixelfed.test/users/dansup",
        "object": {
            "id": "https://pixelfed.test/groups/687201346065063941/p/721271403909644290",
            "type": "Page",
            "attributedTo": "https://pixelfed.test/users/dansup",
            "to": [
                "https://pixelfed.test/groups/687201346065063941",
                "https://www.w3.org/ns/activitystreams#Public"
            ],
            "audience": "https://pixelfed.test/groups/687201346065063941",
            "name": "Morning fog",
            "content": "<p>Morning fog over the river.</p>",
            "mediaType": "text/html",
            "source": {
                "content": "Morning fog over the river.",
                "mediaType": "text/markdown"
            },
            "attachment": [
                {
                    "type": "Image",
                    "mediaType": "image/webp",
                    "url": "https://pixelfed.test/storage/g/fog.webp"
                }
            ],
            "sensitive": false,
            "commentsEnabled": true,
            "stickied": false,
            "published": "2026-12-06T12:00:00+00:00"
        }
    }
}
```
