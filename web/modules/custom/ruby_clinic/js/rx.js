/**
 * @file
 * Prescription rows: picking a medicine from the clinic list fills in its
 * usual dose, timing and days, where those boxes are still empty.
 */
((Drupal, drupalSettings, once) => {
  Drupal.behaviors.rubyClinicRx = {
    attach(context) {
      const list = (drupalSettings.rubyClinic && drupalSettings.rubyClinic.medicines) || [];
      if (!list.length) {
        return;
      }
      const byName = new Map(list.map((item) => [item.name.toLowerCase(), item]));
      once('rc-rx', '.rc-med-name', context).forEach((input) => {
        input.addEventListener('change', () => {
          const item = byName.get(input.value.trim().toLowerCase());
          const row = input.closest('tr');
          if (!item || !row) {
            return;
          }
          [['.rc-med-dose', item.dose], ['.rc-med-when', item.when], ['.rc-med-days', item.days]].forEach(([selector, value]) => {
            const field = row.querySelector(selector);
            if (field && !field.value && value) {
              field.value = value;
            }
          });
        });
      });
    },
  };
})(Drupal, drupalSettings, once);
