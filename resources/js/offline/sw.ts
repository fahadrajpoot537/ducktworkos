/// <reference lib="webworker" />
import { cleanupOutdatedCaches, precacheAndRoute } from 'workbox-precaching';
import { isCacheablePath } from '@/offline/cacheable';

declare let self: ServiceWorkerGlobalScope;

const manifest = self.__WB_MANIFEST;
precacheAndRoute(manifest);
cleanupOutdatedCaches();

let scope = '';

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open('offline-shell').then((cache) => cache.add('/offline.html')).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
    event.waitUntil(self.clients.claim());
});

self.addEventListener('message', (event) => {
    const data = event.data as { type?: string; scope?: string } | null;

    if (data?.type === 'scope' && typeof data.scope === 'string') {
        scope = data.scope;
    }

    if (data?.type === 'clear') {
        event.waitUntil(caches.keys().then((keys) => Promise.all(keys.map((key) => caches.delete(key)))));
    }
});

self.addEventListener('fetch', (event) => {
    const url = new URL(event.request.url);

    if (event.request.method !== 'GET' || url.origin !== self.location.origin) {
        return;
    }

    const inertia = event.request.headers.get('X-Inertia') === 'true';
    const partial = event.request.headers.get('X-Inertia-Partial-Data') !== null
        || event.request.headers.get('X-Inertia-Partial-Component') !== null;

    if (isCacheablePath(url.pathname) && scope !== '' && !partial && (event.request.mode === 'navigate' || inertia)) {
        event.respondWith(cachedNavigation(event.request, inertia));

        return;
    }

    if (event.request.mode === 'navigate') {
        event.respondWith(networkOrOffline(event.request));
    }
});

self.addEventListener('sync', (event) => {
    const syncEvent = event as ExtendableEvent & { tag?: string };

    if (syncEvent.tag !== 'field-sync') {
        return;
    }

    syncEvent.waitUntil(self.clients.matchAll({ type: 'window' }).then((clients) => {
        clients.forEach((client) => client.postMessage({ type: 'replay' }));
    }));
});

function pageCacheKey(request: Request, inertia: boolean): string {
    const url = new URL(request.url);

    return `${url.pathname}${url.search}::${inertia ? 'inertia' : 'document'}`;
}

async function cachedNavigation(request: Request, inertia: boolean): Promise<Response> {
    const cache = await caches.open(`jobs-${scope}`);
    const key = pageCacheKey(request, inertia);

    try {
        const response = await fetch(request);

        if (response.ok && !response.redirected) {
            await cache.put(key, response.clone());
        }

        return response;
    } catch {
        return (await cache.match(key)) ?? (await caches.match('/offline.html')) ?? Response.error();
    }
}

async function networkOrOffline(request: Request): Promise<Response> {
    try {
        return await fetch(request);
    } catch {
        return (await caches.match('/offline.html')) ?? Response.error();
    }
}
