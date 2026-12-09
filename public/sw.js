const VERSION = "v2";
const OFFLINE_CACHE = `pf-offline-${VERSION}`;
const SHARE_CACHE = "pf-share-v1";
const OFFLINE_URL = "/offline";
const SHARE_PATH = "/share-target";
const SHARE_TTL = 24 * 60 * 60 * 1000;

self.addEventListener("install", (event) => {
    event.waitUntil(
        (async () => {
            const cache = await caches.open(OFFLINE_CACHE);
            await cache.add(new Request(OFFLINE_URL, { cache: "reload" }));
            await self.skipWaiting();
        })(),
    );
});

self.addEventListener("activate", (event) => {
    event.waitUntil(
        (async () => {
            const keys = await caches.keys();
            await Promise.all(
                keys
                    .filter((key) => key !== OFFLINE_CACHE && key !== SHARE_CACHE)
                    .map((key) => caches.delete(key)),
            );
            if (self.registration.navigationPreload) {
                await self.registration.navigationPreload.enable();
            }
            await pruneShares();
            await self.clients.claim();
        })(),
    );
});

self.addEventListener("fetch", (event) => {
    const { request } = event;
    const url = new URL(request.url);

    if (url.origin !== self.location.origin) {
        return;
    }

    if (request.method === "POST" && url.pathname === SHARE_PATH) {
        event.respondWith(stashShare(request));
        return;
    }

    if (request.mode !== "navigate" || request.method !== "GET") {
        return;
    }

    event.respondWith(
        (async () => {
            try {
                const preloaded = await event.preloadResponse;
                if (preloaded) {
                    return preloaded;
                }
                return await fetch(request);
            } catch (error) {
                const cache = await caches.open(OFFLINE_CACHE);
                const offline = await cache.match(OFFLINE_URL);
                if (offline) {
                    return offline;
                }
                throw error;
            }
        })(),
    );
});

async function stashShare(request) {
    let form;
    try {
        form = await request.formData();
    } catch (error) {
        return Response.redirect("/compose", 303);
    }

    const id = Date.now().toString(36) + Math.random().toString(36).slice(2, 8);
    const cache = await caches.open(SHARE_CACHE);
    const text = (name) => {
        const value = form.get(name);
        return typeof value === "string" ? value.slice(0, 2000) : "";
    };
    const files = form
        .getAll("media")
        .filter((file) => typeof file === "object" && file !== null && "size" in file && file.size > 0)
        .slice(0, 20);

    const entries = await Promise.all(
        files.map(async (file, index) => {
            const key = `/__share/${id}/${index}`;
            await cache.put(
                key,
                new Response(file, {
                    headers: { "Content-Type": file.type || "application/octet-stream" },
                }),
            );
            return { key, name: file.name || `shared-${index + 1}`, type: file.type || "" };
        }),
    );

    await cache.put(
        `/__share/${id}`,
        new Response(
            JSON.stringify({
                created: Date.now(),
                title: text("title"),
                text: text("text"),
                url: text("url"),
                files: entries,
            }),
            { headers: { "Content-Type": "application/json" } },
        ),
    );

    return Response.redirect(`/compose?shared=${id}`, 303);
}

async function pruneShares() {
    const cache = await caches.open(SHARE_CACHE);
    const requests = await cache.keys();
    const now = Date.now();
    await Promise.all(
        requests.map(async (request) => {
            const path = new URL(request.url).pathname;
            if (!/^\/__share\/[a-z0-9]+$/.test(path)) {
                return;
            }
            const response = await cache.match(request);
            const meta = response ? await response.json().catch(() => null) : null;
            if (meta && now - (meta.created || 0) < SHARE_TTL) {
                return;
            }
            const prefix = `${path}/`;
            await Promise.all(
                requests
                    .filter((other) => new URL(other.url).pathname.startsWith(prefix))
                    .map((other) => cache.delete(other)),
            );
            await cache.delete(request);
        }),
    );
}
