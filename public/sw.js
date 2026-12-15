/*
 * NEXUS-FIELD Campo — Service Worker PWA
 * Habilita instalação nativa no celular (Android/iOS/Desktop) e mantém cache
 * apenas de ícones/manifesto estáticos, sem jamais armazenar dados autenticados.
 */
const CACHE_NAME = 'nexusfield-pwa-v1';
const STATIC_ASSETS = [
    '/manifest.webmanifest',
    '/img/marca-nexus-192.png',
    '/img/apple-touch-icon.png',
];

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(CACHE_NAME)
            .then((cache) => cache.addAll(STATIC_ASSETS))
            .then(() => self.skipWaiting()),
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys().then((keys) =>
            Promise.all(keys.filter((k) => k !== CACHE_NAME).map((k) => caches.delete(k))),
        ).then(() => self.clients.claim()),
    );
});

self.addEventListener('fetch', (event) => {
    if (event.request.method !== 'GET') {
        return;
    }

    const url = new URL(event.request.url);
    if (url.origin !== self.location.origin) {
        return;
    }

    // Só responde do cache para assets estáticos públicos listados; páginas
    // autenticadas sempre passam direto pela rede (no-store).
    if (STATIC_ASSETS.includes(url.pathname)) {
        event.respondWith(
            caches.match(event.request).then((cached) => cached || fetch(event.request)),
        );
    }
});
