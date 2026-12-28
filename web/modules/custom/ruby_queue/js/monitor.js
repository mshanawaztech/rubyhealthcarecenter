/**
 * @file
 * Waiting-room screen: shows token numbers only, refreshes every 10 seconds.
 *
 * Runs without Drupal's libraries so the screen stays light on an old TV
 * browser. A new "called" token plays a chime and, once sound is switched on,
 * is read out.
 */
(() => {
  const root = document.querySelector('.m');
  if (!root) {
    return;
  }
  const url = root.dataset.state;
  const el = (name) => root.querySelector('[data-' + name + ']');
  const shiftNames = { morning: 'Morning OPD', evening: 'Evening OPD' };
  let sound = false;
  let announced = new Set();
  let first = true;

  const chime = () => {
    try {
      const ctx = new (window.AudioContext || window.webkitAudioContext)();
      [660, 880].forEach((freq, i) => {
        const osc = ctx.createOscillator();
        const gain = ctx.createGain();
        osc.frequency.value = freq;
        gain.gain.setValueAtTime(0.2, ctx.currentTime + i * 0.35);
        gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + i * 0.35 + 0.3);
        osc.connect(gain).connect(ctx.destination);
        osc.start(ctx.currentTime + i * 0.35);
        osc.stop(ctx.currentTime + i * 0.35 + 0.32);
      });
    }
    catch (e) {
      // No audio on this device.
    }
  };

  const say = (token) => {
    if (!('speechSynthesis' in window)) {
      return;
    }
    // "RHC012" is read as "Token 12".
    const number = parseInt(token.replace(/\D/g, ''), 10);
    const words = new SpeechSynthesisUtterance('Token ' + number + ', please go to the doctor.');
    words.lang = 'en-IN';
    window.speechSynthesis.speak(words);
  };

  const text = (node, value) => {
    node.textContent = value;
  };

  const render = (data) => {
    text(el('shift'), shiftNames[data.shift] || '');
    const serving = el('serving');
    serving.replaceChildren();
    if (!data.serving.length) {
      const idle = document.createElement('div');
      idle.className = 'm-idle';
      idle.textContent = 'Please wait for your token';
      serving.append(idle);
    }
    data.serving.forEach((item) => {
      const card = document.createElement('div');
      card.className = 'm-token' + (item.called ? ' is-called' : '');
      card.textContent = item.token;
      serving.append(card);
      if (item.called && !announced.has(item.token)) {
        announced.add(item.token);
        if (!first) {
          chime();
          if (sound) {
            setTimeout(() => say(item.token), 800);
          }
        }
      }
    });
    const next = el('next');
    next.replaceChildren();
    data.next.forEach((token) => {
      const li = document.createElement('li');
      li.textContent = token;
      next.append(li);
    });
    text(el('waiting'), data.waiting + (data.waiting === 1 ? ' person waiting' : ' people waiting'));
    text(el('wait'), data.waiting ? 'About ' + data.wait_minutes + ' min for new arrivals' : '');
    first = false;
  };

  const load = async() => {
    try {
      const response = await fetch(url, { cache: 'no-store', credentials: 'omit' });
      if (response.status === 403 || response.status === 404) {
        // The link was replaced in the settings: stop showing old data.
        root.replaceChildren();
        const gone = document.createElement('p');
        gone.className = 'm-gone';
        gone.textContent = 'This screen link is no longer active.';
        root.append(gone);
        return false;
      }
      if (!response.ok) {
        throw new Error(String(response.status));
      }
      render(await response.json());
      el('offline').hidden = true;
    }
    catch (e) {
      el('offline').hidden = false;
    }
    return true;
  };

  const clock = () => {
    text(el('clock'), new Date().toLocaleTimeString('en-IN', { hour: '2-digit', minute: '2-digit', timeZone: 'Asia/Kolkata' }));
  };

  el('sound').addEventListener('click', (event) => {
    sound = !sound;
    event.target.textContent = sound ? 'Sound on' : 'Turn on sound';
    if (sound) {
      chime();
    }
  });

  // Keep the screen awake where the browser allows it.
  if (navigator.wakeLock) {
    const wake = () => navigator.wakeLock.request('screen').catch(() => {});
    wake();
    document.addEventListener('visibilitychange', () => {
      if (!document.hidden) {
        wake();
      }
    });
  }

  clock();
  setInterval(clock, 15000);
  load().then((active) => {
    if (!active) {
      return;
    }
    const timer = setInterval(async() => {
      if (!(await load())) {
        clearInterval(timer);
      }
    }, 10000);
  });
  // Pick up site updates: reload every 6 hours.
  setTimeout(() => window.location.reload(), 6 * 3600 * 1000);
})();
