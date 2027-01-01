'use strict';

const CACHE_NAME = 'ruby-clinic-v2';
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
  event.respondWith(caches.match(event.request).then(cached => {
    if (cached) {
      return cached;
    }
    return fetch(event.request).then(response => {
      if (response.ok) {
        const copy = response.clone();
        event.waitUntil(caches.open(CACHE_NAME).then(cache => cache.put(event.request, copy)));
      }
      return response;
    });
  }));
});
