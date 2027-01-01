/**
 * @file
 * Universal banner and website alerts: close an alert (remembered in this
 * browser), and close the Translate menu or the banner panel on Escape or a
 * click outside.
 */
(function () {
  'use strict';

  var KEY = 'ruby-closed-alerts';

  function closed() {
    try {
      return JSON.parse(window.localStorage.getItem(KEY) || '[]');
    }
    catch (e) {
      return [];
    }
  }

  function remember(key) {
    try {
      var list = closed().filter(function (k) { return k !== key; });
      list.push(key);
      window.localStorage.setItem(KEY, JSON.stringify(list.slice(-50)));
    }
    catch (e) {
      // Private browsing: the alert stays closed for this page only.
    }
  }

  function init() {
    var gone = closed();
    document.querySelectorAll('.site-alert[data-alert-key]').forEach(function (alert) {
      var key = alert.getAttribute('data-alert-key');
      var button = alert.querySelector('[data-alert-close]');
      if (button && gone.indexOf(key) !== -1) {
        alert.hidden = true;
      }
      if (button) {
        button.addEventListener('click', function () {
          alert.hidden = true;
          remember(key);
          // Keyboard users keep their place: the next alert's close button,
          // or the start of the page content.
          var next = document.querySelector('.site-alert:not([hidden]) [data-alert-close]') ||
            document.getElementById('main-content');
          if (next) {
            next.focus();
          }
        });
      }
    });

    var menus = document.querySelectorAll('.site-translate, .site-banner__trust');
    document.addEventListener('click', function (event) {
      menus.forEach(function (menu) {
        if (menu.open && !menu.contains(event.target) && menu.classList.contains('site-translate')) {
          menu.open = false;
        }
      });
    });
    document.addEventListener('keydown', function (event) {
      if (event.key !== 'Escape') {
        return;
      }
      menus.forEach(function (menu) {
        if (menu.open) {
          menu.open = false;
          var summary = menu.querySelector('summary');
          if (summary) {
            summary.focus();
          }
        }
      });
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  }
  else {
    init();
  }
})();
