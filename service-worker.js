/**
 * SmartAttend - Service Worker
 * Pre-caches offline assets (Bootstrap, face-api logic, and AI model weights) 
 * and routes fetch requests using custom network-first fallback schemas.
 */

const CACHE_NAME = 'smartattend-cache-v1';

// Static resources to cache on install
const STATIC_ASSETS = [
    'manifest.json',
    'assets/css/bootstrap.min.css',
    'assets/js/bootstrap.bundle.min.js',
    'assets/css/bootstrap-icons.css',
    'assets/css/fonts/bootstrap-icons.woff2',
    'assets/css/fonts/bootstrap-icons.woff',
    'assets/css/style.css',
    'assets/js/app.js',
    'assets/js/chart.js',
    'assets/js/face-api.js',
    'assets/js/camera.js',
    // Local AI weight files caching (Ensures face scanner runs instantly offline)
    'assets/models/tiny_face_detector_model-weights_manifest.json',
    'assets/models/tiny_face_detector_model-shard1',
    'assets/models/face_landmark_68_model-weights_manifest.json',
    'assets/models/face_landmark_68_model-shard1',
    'assets/models/face_recognition_model-weights_manifest.json',
    'assets/models/face_recognition_model-shard1'
];

// 1. INSTALL LISTENER (Pre-caches static assets)
self.addEventListener('install', (e) => {
    e.waitUntil(
        caches.open(CACHE_NAME).then((cache) => {
            console.log('[SW] Pre-caching static assets and models...');
            return cache.addAll(STATIC_ASSETS);
        }).then(() => self.skipWaiting())
    );
});

// 2. ACTIVATE LISTENER (Cleans up previous cache scopes)
self.addEventListener('activate', (e) => {
    e.waitUntil(
        caches.keys().then((keys) => {
            return Promise.all(
                keys.map((key) => {
                    if (key !== CACHE_NAME) {
                        console.log('[SW] Clearing old cache registry scope: ', key);
                        return caches.delete(key);
                    }
                })
            );
        }).then(() => self.clients.claim())
    );
});

// 3. FETCH LISTENER (Intelligent caching routers)
self.addEventListener('fetch', (e) => {
    const url = new URL(e.request.url);

    // Skip non-GET requests (like POST registrations/loggers) and PHP API pages
    if (e.request.method !== 'GET' || url.pathname.includes('/api/') || url.pathname.endsWith('.php')) {
        // Network-only or Network-first with no cache write
        e.respondWith(
            fetch(e.request).catch(() => {
                // If offline, return a friendly offline message or json
                if (url.pathname.includes('/api/')) {
                    return new Response(JSON.stringify({ 
                        status: 'error', 
                        message: 'Connection breakdown. You are currently offline.' 
                    }), { headers: { 'Content-Type': 'application/json' } });
                }
            })
        );
        return;
    }

    // Cache-First Strategy for static assets (fonts, weights, bootstrap, scripts)
    e.respondWith(
        caches.match(e.request).then((cachedResponse) => {
            if (cachedResponse) {
                return cachedResponse;
            }

            // If missing from cache, fetch, cache and return
            return fetch(e.request).then((networkResponse) => {
                if (!networkResponse || networkResponse.status !== 200) {
                    return networkResponse;
                }
                
                const responseToCache = networkResponse.clone();
                caches.open(CACHE_NAME).then((cache) => {
                    cache.put(e.request, responseToCache);
                });
                return networkResponse;
            }).catch(() => {
                // Return fallback shell if offline
            });
        })
    );
});
