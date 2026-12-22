// Lightweight Service Worker for PWA installability (network-first, never caches API/auth)
const CACHE_NAME = 'oneject-bms-v1';
self.addEventListener('install', (e) => {
  self.skipWaiting();
});
self.addEventListener('activate', (e) => {
  e.waitUntil(self.clients.claim());
});
self.addEventListener('fetch', (e) => {
  // Pass through network requests directly so live telemetry & auth are always fresh
  e.respondWith(fetch(e.request));
});
