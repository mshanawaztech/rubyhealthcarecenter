/**
 * @file
 * Live wait line on the website. Shows nothing unless the clinic has switched
 * it on and an OPD is running; never shows anything about a patient.
 */
((Drupal, once) => {
  const shiftNames = {
    morning: Drupal.t('Morning OPD'),
    evening: Drupal.t('Evening OPD'),
  };
  const update = async(node) => {
    try {
      const response = await fetch(node.dataset.rubyWait, { cache: 'no-store', credentials: 'omit' });
      const data = response.ok ? await response.json() : {};
      if (!data.show) {
        node.hidden = true;
        return;
      }
      let line = data.closed
        ? Drupal.t('@shift is unavailable today. Please contact the clinic for another appointment time.', {
          '@shift': shiftNames[data.shift],
        })
        : data.waiting
          ? Drupal.t('@shift now: about @min min wait (@count waiting).', {
          '@shift': shiftNames[data.shift],
          '@min': data.wait_minutes,
          '@count': data.waiting,
          })
          : Drupal.t('@shift now: little or no wait.', { '@shift': shiftNames[data.shift] });
      if (!data.closed && data.full) {
        line += ' ' + Drupal.t('Today\'s regular slots are full; walk-ins join the end of the queue.');
      }
      node.textContent = line;
      node.hidden = false;
    }
    catch (e) {
      node.hidden = true;
    }
  };
  Drupal.behaviors.rubyLiveWait = {
    attach(context) {
      once('ruby-live-wait', '[data-ruby-wait]', context).forEach((node) => {
        update(node);
        setInterval(() => {
          if (!document.hidden) {
            update(node);
          }
        }, 60000);
      });
    },
  };
})(Drupal, once);
