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
  window.addEventListener('load', function () {
    navigator.serviceWorker.register('/sw.js').catch(function () {
      // Private browsing or an old browser: the site works without it.
    });
  });
})();
