/**
 * @file
 * Ask Ruby chat button: answers from clinic-approved text only.
 */
(function (Drupal, drupalSettings, once) {
  'use strict';

  const settings = drupalSettings.rubyAsk || {};

  function el(tag, className, text) {
    const node = document.createElement(tag);
    if (className) {
      node.className = className;
    }
    if (text) {
      node.textContent = text;
    }
    return node;
  }

  // Plain text, with email addresses and phone numbers made clickable.
  function richText(text) {
    const frag = document.createDocumentFragment();
    const pattern = /([\w.+-]+@[\w-]+\.[\w.]+|\b(?:108|112|14416)\b)/g;
    let last = 0;
    let match;
    while ((match = pattern.exec(text)) !== null) {
      frag.appendChild(document.createTextNode(text.slice(last, match.index)));
      const link = el('a', '', match[0]);
      link.href = match[0].includes('@') ? 'mailto:' + match[0] : 'tel:' + match[0];
      frag.appendChild(link);
      last = match.index + match[0].length;
    }
    frag.appendChild(document.createTextNode(text.slice(last)));
    return frag;
  }

  Drupal.behaviors.rubyAsk = {
    attach(context) {
      once('ruby-ask', 'body', context).forEach(function (body) {
        const root = el('div', 'rc-chat');
        const toggle = el('button', 'rc-chat__toggle');
        toggle.type = 'button';
        toggle.setAttribute('aria-expanded', 'false');
        toggle.setAttribute('aria-controls', 'rc-chat-panel');
        toggle.innerHTML = '<svg viewBox="0 0 24 24" width="24" height="24" aria-hidden="true"><path fill="currentColor" d="M4 4h16a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H9l-5 4v-4a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2Zm3 6.5a1.5 1.5 0 1 0 0 .01Zm5 0a1.5 1.5 0 1 0 0 .01Zm5 0a1.5 1.5 0 1 0 0 .01Z"/></svg><span>' + Drupal.t('Ask Ruby') + '</span>';

        const panel = el('section', 'rc-chat__panel');
        panel.id = 'rc-chat-panel';
        panel.hidden = true;
        panel.setAttribute('role', 'dialog');
        panel.setAttribute('aria-label', Drupal.t('Ask Ruby, the clinic assistant'));

        const head = el('header', 'rc-chat__head');
        const title = el('div', 'rc-chat__title');
        title.appendChild(el('strong', '', Drupal.t('Ask Ruby')));
        title.appendChild(el('span', '', Drupal.t('Clinic assistant · answers from the clinic')));
        const close = el('button', 'rc-chat__close', '×');
        close.type = 'button';
        close.setAttribute('aria-label', Drupal.t('Close'));
        head.append(title, close);

        const log = el('div', 'rc-chat__log');
        log.setAttribute('role', 'log');
        log.setAttribute('aria-live', 'polite');

        const chips = el('div', 'rc-chat__chips');
        const form = el('form', 'rc-chat__form');
        const input = el('input');
        input.type = 'text';
        input.maxLength = 300;
        input.autocomplete = 'off';
        input.placeholder = Drupal.t('Type your question…');
        input.setAttribute('aria-label', Drupal.t('Your question'));
        const send = el('button', 'rc-chat__send', Drupal.t('Send'));
        send.type = 'submit';
        form.append(input, send);

        const foot = el('p', 'rc-chat__foot', Drupal.t('Automated answers about the clinic. Not medical advice. In an emergency call 108 or 112.'));

        panel.append(head, log, chips, form, foot);
        root.append(panel, toggle);
        body.appendChild(root);

        function bubble(who, text, type, heading) {
          const msg = el('div', 'rc-msg rc-msg--' + who + (type ? ' rc-msg--' + type : ''));
          if (heading) {
            msg.appendChild(el('strong', 'rc-msg__q', heading));
          }
          const p = el('p');
          p.appendChild(who === 'bot' ? richText(text) : document.createTextNode(text));
          msg.appendChild(p);
          log.appendChild(msg);
          log.scrollTop = log.scrollHeight;
          return msg;
        }

        function showChips(list) {
          chips.textContent = '';
          (list || []).forEach(function (item) {
            const chip = el('button', 'rc-chip', item.text);
            chip.type = 'button';
            chip.addEventListener('click', function () {
              ask({faq: item.id}, item.text);
            });
            chips.appendChild(chip);
          });
        }

        let busy = false;
        function ask(params, shown) {
          if (busy) {
            return;
          }
          busy = true;
          bubble('me', shown);
          const typing = el('div', 'rc-msg rc-msg--bot rc-typing');
          typing.innerHTML = '<span></span><span></span><span></span>';
          typing.setAttribute('aria-label', Drupal.t('Ruby is typing'));
          log.appendChild(typing);
          log.scrollTop = log.scrollHeight;
          const url = settings.url + '?' + new URLSearchParams(params).toString();
          fetch(url, {headers: {Accept: 'application/json'}, credentials: 'same-origin'})
            .then(function (r) {
              if (!r.ok) {
                throw new Error(r.status);
              }
              return r.json();
            })
            .then(function (data) {
              typing.remove();
              if (data.type === 'empty') {
                return;
              }
              bubble('bot', data.text, data.type, data.question || '');
              showChips(data.related && data.related.length ? data.related : settings.suggestions);
              log.scrollTop = log.scrollHeight;
            })
            .catch(function () {
              typing.remove();
              bubble('bot', Drupal.t('Sorry, I could not answer just now. Please use the call-back form on the Contact page.'), 'unknown');
            })
            .finally(function () {
              busy = false;
            });
        }

        let started = false;
        function open() {
          panel.hidden = false;
          root.classList.add('is-open');
          toggle.setAttribute('aria-expanded', 'true');
          if (!started) {
            started = true;
            bubble('bot', Drupal.t('Hello! I can answer common questions about Ruby Health Care Center: timings, services, doctors and how to reach us. What would you like to know?'));
            showChips(settings.suggestions);
          }
          input.focus();
        }
        function shut() {
          panel.hidden = true;
          root.classList.remove('is-open');
          toggle.setAttribute('aria-expanded', 'false');
          toggle.focus();
        }

        toggle.addEventListener('click', function () {
          panel.hidden ? open() : shut();
        });
        close.addEventListener('click', shut);
        panel.addEventListener('keydown', function (e) {
          if (e.key === 'Escape') {
            shut();
          }
        });
        form.addEventListener('submit', function (e) {
          e.preventDefault();
          const q = input.value.trim();
          if (q) {
            input.value = '';
            ask({q: q}, q);
          }
        });
      });
    }
  };
})(Drupal, drupalSettings, once);
