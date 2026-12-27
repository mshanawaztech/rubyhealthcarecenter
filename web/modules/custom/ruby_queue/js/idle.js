/**
 * @file
 * Reloads a staff page after the idle limit so the server can sign out.
 *
 * Only keys, taps, clicks and scrolling count as activity.
 */
((Drupal, drupalSettings, once) => {
  Drupal.behaviors.rubyIdleLogout = {
    attach(context) {
      const settings = drupalSettings.rubyIdle;
      if (!settings || !once('ruby-idle', 'body', context).length) {
        return;
      }
      const limit = settings.minutes * 60000 + 5000;
      let last = Date.now();
      ['keydown', 'pointerdown', 'scroll', 'touchstart'].forEach((name) => {
        document.addEventListener(name, () => {
          last = Date.now();
        });
      });
      setInterval(() => {
        if (Date.now() - last > limit) {
          // A fresh GET, never a form re-post.
          window.location.assign(window.location.href);
        }
      }, 30000);
    },
  };
})(Drupal, drupalSettings, once);
