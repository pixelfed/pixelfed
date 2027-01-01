---
title: Places
description: The list of places people can tag, and checking the ones they add.
---

People can add a place to their posts. Pixelfed comes with a list of towns and cities from [GeoNames](https://www.geonames.org), so it doesn't need an outside service.

## Load the list

```bash [Shell]
php artisan import:cities
```

Run it once when you install. If you are coming from 0.15 or older, run it again, because 0.16 has a new list with more places and with states and provinces. Places people already used keep working.

## Places people add

If a place is missing, people can add it. They can use it in their own posts right away. Others can find it once you approve it under **Admin › Places**.

The review page shows places that look similar, so you can merge duplicates. You can also fix names, accept suggested edits and hide a place.

If the person didn't share where the place is, Pixelfed only knows roughly, from the state or country. It doesn't send coordinates for those places to other servers.

## Update the list yourself

You only need this if you want newer data than what comes with Pixelfed. Download `cities500.zip` and `admin1CodesASCII.txt` from [download.geonames.org](https://download.geonames.org/export/dump/), then run:

```bash [Shell]
php artisan places:build /path/to/cities500.zip /path/to/admin1CodesASCII.txt
php artisan import:cities
```
