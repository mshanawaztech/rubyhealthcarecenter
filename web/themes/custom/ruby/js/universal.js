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

    // Form errors: screen readers read each field's error with the field,
    // and keyboard users start at the list of errors.
    document.querySelectorAll('.form-item--error').forEach(function (item, i) {
      var message = item.querySelector('.form-item--error-message');
      var field = item.querySelector('input, select, textarea');
      if (message && field) {
        message.id = message.id || 'ruby-error-' + i;
        var ids = (field.getAttribute('aria-describedby') || '').split(' ').filter(Boolean);
        if (ids.indexOf(message.id) === -1) {
          ids.unshift(message.id);
          field.setAttribute('aria-describedby', ids.join(' '));
        }
      }
    });
    var alertBox = document.querySelector('[data-drupal-messages] [role="alert"]');
    var errors = alertBox ? alertBox.parentElement : null;
    if (errors && document.querySelector('.form-item--error')) {
      errors.setAttribute('tabindex', '-1');
      errors.focus();
    }

    // Drupal's staff toolbar shows its logo link without a name on this
    // theme's pages; give it one for screen readers.
    document.querySelectorAll('a.admin-toolbar__logo').forEach(function (link) {
      if (!link.textContent.trim() && !link.getAttribute('aria-label')) {
        link.setAttribute('aria-label', 'Home');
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
