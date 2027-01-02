/**
 * @file
 * Registers the service worker: the offline emergency page (108/112) and
 * saved copies of the theme's fonts and images.
 *
 * A file of its own, because the Content-Security-Policy blocks inline
 * scripts.
 */
(function () {
  'use strict';

  if (!('serviceWorker' in navigator)) {
    return;
  }
  // Hostinger's CDN keeps /sw.js for up to 7 days whatever the headers say.
  // A new version number is a new address, so phones get the new worker at
  // once. Raise it with CACHE_NAME in web/sw.js whenever sw.js changes.
  var VERSION = '3';
  window.addEventListener('load', function () {
    navigator.serviceWorker.register('/sw.js?v=' + VERSION).catch(function () {
      // Private browsing or an old browser: the site works without it.
    });
  });
})();
