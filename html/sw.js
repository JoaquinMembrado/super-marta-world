/* Super Marta World — Service Worker seguro (PWA)
 * Reglas de seguridad:
 * - NUNCA cachea peticiones no-GET, /api/*, /games/sandbox/* ni HTML dinámico/autenticado.
 * - Solo precachea /offline.html y activos estáticos públicos bajo /assets/.
 * - En navegación: siempre red; solo sirve /offline.html si la red falla.
 */
'use strict';

const CACHE_NAME = 'smw-static-v9';
const OFFLINE_URL = '/offline.html';

const PRECACHE_URLS = [
    OFFLINE_URL,
    '/assets/css/smw-base.css',
    '/assets/css/smw-phase2.css',
    '/assets/css/smw-world.css',
    '/assets/css/smw-pwa.css',
    '/assets/css/smw-suggestions.css',
    '/assets/js/smw-base.js',
    '/assets/js/smw-pwa.js',
    '/assets/js/smw-telemetry.js',
    '/assets/js/smw-offline.js',
    '/assets/js/smw-qr.js',
    '/assets/js/smw-invitations.js',
    '/assets/js/smw-suggestions.js',
    '/assets/images/merengue-cap.svg',
    '/assets/icons/icon-192.png'
];

const STATIC_ASSET_REGEX = /\.(?:css|js|svg|png|webp|ico|woff2?)$/i;

function isExcludedPath(pathname) {
    return (
        pathname === '/merengue' ||
        pathname.startsWith('/merengue/') ||
        pathname === '/ideas' ||
        pathname.startsWith('/ideas/') ||
        pathname === '/invite' ||
        pathname.startsWith('/invite/') ||
        pathname.startsWith('/api/') ||
        pathname === '/api' ||
        pathname.startsWith('/games/sandbox/') ||
        pathname.startsWith('/smw_core/') ||
        pathname === '/sw.js' ||
        pathname === '/manifest.webmanifest'
    );
}

function isCacheablePublicAsset(pathname) {
    if (pathname === OFFLINE_URL) {
        return true;
    }
    return pathname.startsWith('/assets/') && STATIC_ASSET_REGEX.test(pathname);
}

self.addEventListener('install', function (event) {
    event.waitUntil(
        caches.open(CACHE_NAME).then(function (cache) {
            return Promise.all(
                PRECACHE_URLS.map(function (assetUrl) {
                    var req = new Request(assetUrl, { cache: 'reload' });
                    return fetch(req).then(function (resp) {
                        if (resp && resp.status === 200 && resp.type === 'basic') {
                            return cache.put(assetUrl, resp);
                        }
                        return null;
                    }).catch(function () {
                        // No bloquear instalación si un recurso secundario falla temporalmente
                        return null;
                    });
                })
            );
        }).then(function () {
            // En la primera instalación (sin clientes controlados) activar de inmediato;
            // en actualizaciones posteriores, no interrumpir partidas activas en /play.
            return self.clients.matchAll({ type: 'window', includeUncontrolled: false }).then(function (clients) {
                var hasActivePlaySession = clients.some(function (client) {
                    try {
                        var u = new URL(client.url);
                        return u.pathname.indexOf('/play') !== -1 && u.searchParams.has('phase');
                    } catch (e) {
                        return false;
                    }
                });
                if (!hasActivePlaySession) {
                    return self.skipWaiting();
                }
                return undefined;
            });
        })
    );
});

self.addEventListener('activate', function (event) {
    event.waitUntil(
        caches.keys().then(function (cacheNames) {
            return Promise.all(
                cacheNames
                    .filter(function (name) { return name !== CACHE_NAME; })
                    .map(function (oldName) { return caches.delete(oldName); })
            );
        }).then(function () {
            return self.clients.claim();
        })
    );
});

self.addEventListener('message', function (event) {
    if (event.data && event.data.type === 'SMW_SW_SKIP_WAITING') {
        self.skipWaiting();
    }
});

self.addEventListener('fetch', function (event) {
    var request = event.request;

    // 1. Nunca interceptar métodos distintos de GET (POST, PUT, DELETE...)
    if (request.method !== 'GET') {
        return;
    }

    var url;
    try {
        url = new URL(request.url);
    } catch (e) {
        return;
    }

    // 2. Solo mismo origen
    if (url.origin !== self.location.origin) {
        return;
    }

    // 3. Exclusiones críticas (API, sandbox de minijuegos, SW, manifest, núcleo)
    if (isExcludedPath(url.pathname)) {
        return;
    }

    // 4. Navegación HTML: ir siempre a la red y nunca cachear HTML autenticado/CSRF
    if (request.mode === 'navigate') {
        event.respondWith(
            fetch(request).catch(function () {
                return caches.match(OFFLINE_URL).then(function (cachedOffline) {
                    if (cachedOffline) {
                        return cachedOffline;
                    }
                    return new Response(
                        '¡Sin señal en la isla! Vuelve a intentarlo cuando recuperes la conexión.',
                        { status: 503, headers: { 'Content-Type': 'text/plain; charset=UTF-8' } }
                    );
                });
            })
        );
        return;
    }

    // 5. Stale-While-Revalidate exclusivamente para activos estáticos públicos (/assets/*)
    if (!isCacheablePublicAsset(url.pathname)) {
        return;
    }

    event.respondWith(
        caches.open(CACHE_NAME).then(function (cache) {
            return cache.match(request).then(function (cachedResponse) {
                var networkFetch = fetch(request).then(function (networkResponse) {
                    if (
                        networkResponse &&
                        networkResponse.status === 200 &&
                        networkResponse.type === 'basic'
                    ) {
                        cache.put(request, networkResponse.clone());
                    }
                    return networkResponse;
                }).catch(function () {
                    return cachedResponse;
                });

                return cachedResponse || networkFetch;
            });
        })
    );
});
