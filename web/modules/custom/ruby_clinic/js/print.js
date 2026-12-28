/**
 * @file
 * Print button on the prescription page, and open the print dialog once.
 */
(() => {
  const button = document.querySelector('[data-print]');
  if (button) {
    button.addEventListener('click', () => window.print());
  }
  window.addEventListener('load', () => setTimeout(() => window.print(), 300));
})();
