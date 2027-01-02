/**
 * @file
 * Staff attendance screen: loads a fresh QR code every 2½ minutes.
 *
 * Only the image changes, so the page never reloads under a screen reader
 * or a keyboard user.
 */
(function () {
  'use strict';

  var image = document.querySelector('[data-ruby-attendance-qr]');
  if (!image) {
    return;
  }
  var base = image.getAttribute('src').split('?')[0];
  window.setInterval(function () {
    image.setAttribute('src', base + '?t=' + Date.now());
  }, 150000);
})();
