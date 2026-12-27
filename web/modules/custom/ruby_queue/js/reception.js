/**
 * @file
 * Reception desk: reload when another desk changes today's queue.
 *
 * Polls a small fingerprint every 15 seconds; never reloads while a staff
 * member is typing in a field.
 */
((Drupal, drupalSettings, once) => {
  Drupal.behaviors.rubyQueueRefresh = {
    attach(context) {
      const settings = drupalSettings.rubyQueue;
      if (!settings || !once('ruby-queue-refresh', 'body', context).length) {
        return;
      }
      let current = settings.version;
      const busy = () => {
        const el = document.activeElement;
        return el && ['INPUT', 'SELECT', 'TEXTAREA'].includes(el.tagName);
      };
      const check = async() => {
        if (document.hidden || busy()) {
          return;
        }
        try {
          const response = await fetch(settings.versionUrl, {
            credentials: 'same-origin',
            cache: 'no-store',
          });
          if (response.status === 401) {
            // Signed out for inactivity: go to the sign-in page.
            const out = await response.json();
            window.location.assign(out.login || window.location.href);
            return;
          }
          if (!response.ok) {
            return;
          }
          const data = await response.json();
          if (data.version && data.version !== current) {
            current = data.version;
            window.location.reload();
          }
        } catch (e) {
          // Offline for a moment: try again on the next tick.
        }
      };
      setInterval(check, 15000);
      document.addEventListener('visibilitychange', () => {
        if (!document.hidden) {
          check();
        }
      });
    },
  };
})(Drupal, drupalSettings, once);
