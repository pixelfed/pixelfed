---
title: Starter kits
description: Lists of people to follow, made by your members or by you.
---

A starter kit is a list of accounts that someone recommends, like "Street photographers in Lisbon". Others can open it and follow everyone at once. They work with starter packs on Mastodon, where they are called collections.

People choose who can add them in **Settings › Privacy**, and can take themselves out of a kit.

## Settings

These are under **Admin › Starter kits**.

| Setting | Default | |
| --- | --- | --- |
| :env[PF_STARTER_KITS_ENABLED] | On | |
| :env[PF_STARTER_KITS_CREATE_MODE] | Everyone | Or accounts older than 7 days, staff only, or nobody |
| :env[PF_STARTER_KIT_MAX_PER_ACCOUNT] | 10 | Kits per person |
| :env[PF_STARTER_KIT_MAX_ITEMS] | 25 | People per kit, up to 150 |
| :env[PF_STARTER_KITS_REMOTE] | On | Lets people open kits from other servers |

Lowering a limit doesn't change kits people already made.

## Show kits to new people

New members see an empty feed until they follow someone. Under **For new people** in **Admin › Starter kits**, pick a few kits to show right after signup. They appear once, in the order you set.

## Moderation

People can report a kit. In **Admin › Starter kits** you can hide it, mark it as sensitive or remove it, and you can block kits from another server.

Copies of kits from other servers are deleted when nobody has opened them for 30 days.
