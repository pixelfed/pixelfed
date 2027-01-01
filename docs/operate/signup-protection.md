---
title: Signup protection
description: Stop signups by network, country, IP address, email or username.
---

Signup rules stop an account before it is created. They are under **Admin › Signup protection**.

## Add a rule

| Type | Example | |
| --- | --- | --- |
| IP address | `203.0.113.7` or `203.0.113.0/24` | One address or a range |
| Network | `AS64496` | Everyone on one hosting company or internet provider. Needs [IP data](#ip-data). |
| Country | `NZ` | Needs [IP data](#ip-data) |
| Email domain | `spam.example` | Every address at that domain |
| Email | `spam*@example.com` | |
| Username | `casino*` | |

Email, email domain and username rules can match exactly, with `*` as a wildcard, or with a regular expression.

A rule can end after some time, which suits IP addresses because they change hands. Notes are for your staff.

**Test a signup** tells you what your rules would do with an IP address, email and username. Do this after you add a wide rule.

::callout{type="warning" title="Check your proxy first"}
Behind Cloudflare or another proxy, Pixelfed needs :env[TRUST_PROXIES] to see real IP addresses. Without it, every visitor seems to come from the proxy, and one IP rule could block everyone.
::

## Stop sign ins too

IP address, network and country rules can also stop existing accounts from signing in. Turn on **Stop sign ins too** when you add the rule. Admins can always sign in.

## IP data

To know which network and country an address belongs to, Pixelfed needs two files from [iplocate.io](https://iplocate.io). Both are free. Download the **IP to Country** and **IP to ASN** CSV files.

Upload them under **Admin › Signup protection › IP data**. If they are too big for your connection, put them on the server and run:

```bash [Shell]
php artisan app:ip-data import /path/to/ip-to-country.csv
php artisan app:ip-data import /path/to/ip-to-asn.csv
```

Pixelfed works out which file is which. Signups keep working during an import, and the old data is used until it is done. Import new files every month or so, because networks change.

Everything stays on your server. No addresses are sent anywhere when someone signs up.

Once the data is loaded, you also get:

- the network and country each account signed up from, in **Admin › Users**
- **Admin › Networks**, which shows how many accounts from each network were removed later. If nearly all of them were, consider a rule for that network.

New accounts are labeled from then on. To label the ones you already have:

```bash [Shell]
php artisan app:ip-data backfill
```

To look up one address, run `php artisan app:ip-data lookup 203.0.113.7`.

## Share rules with other admins

**Import and export** saves your rules as JSON or CSV, and reads files from other Pixelfed servers. It shows what will be added before anything changes, and warns you about very wide rules.

## From the command line

```bash [Shell]
php artisan admin:registration-blocks list
php artisan admin:registration-blocks add email_domain spam.example --note="Spam wave"
php artisan admin:registration-blocks add asn AS64496 --expires=4w
php artisan admin:registration-blocks test --ip=203.0.113.7 --email=someone@example.com
php artisan admin:registration-blocks export rules.json
php artisan admin:registration-blocks import rules.json --dry-run
```

To see which existing accounts match your rules, run `scan`. It doesn't change anything.

```bash [Shell]
php artisan admin:registration-blocks scan --days=30
```
