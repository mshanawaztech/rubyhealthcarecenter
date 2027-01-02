'use strict';

// Keep the number in step with VERSION in themes/custom/ruby/js/sw-register.js.
const CACHE_NAME = 'ruby-clinic-v3';
const OFFLINE_URL = '/offline.html';
const THEME_ASSET_PREFIX = '/themes/custom/ruby/';
const STATIC_ASSET = /\.(?:css|js|png|jpe?g|svg|webp|woff2?)$/i;

self.addEventListener('install', event => {
  event.waitUntil(caches.open(CACHE_NAME).then(cache => cache.add(OFFLINE_URL)));
  self.skipWaiting();
});

self.addEventListener('activate', event => {
  event.waitUntil(
    caches.keys().then(keys =>
      Promise.all(keys.filter(key => key.startsWith('ruby-clinic-') && key !== CACHE_NAME).map(key => caches.delete(key)))
    ).then(() => self.clients.claim())
  );
});

self.addEventListener('fetch', event => {
  if (event.request.method !== 'GET') {
    return;
  }
  const url = new URL(event.request.url);
  if (url.origin !== self.location.origin) {
    return;
  }
  if (event.request.mode === 'navigate') {
    event.respondWith(fetch(event.request).catch(() => caches.match(OFFLINE_URL)));
    return;
  }
  if (!url.pathname.startsWith(THEME_ASSET_PREFIX) || !STATIC_ASSET.test(url.pathname)) {
    return;
  }
  // Stale while revalidate: answer from the saved copy at once, and fetch a
  // fresh copy for next time, so a new logo or font reaches every phone.
  event.respondWith(caches.open(CACHE_NAME).then(cache => cache.match(event.request).then(cached => {
    const fresh = fetch(event.request).then(response => {
      if (response.ok) {
        cache.put(event.request, response.clone());
      }
      return response;
    });
    if (cached) {
      event.waitUntil(fresh.catch(() => undefined));
      return cached;
    }
    return fresh;
  })));
});
