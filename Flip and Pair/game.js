/* Flip & Pair: Christmas Edition */
(() => {
  'use strict';

  // ---------------------------------------------------------------- config
  const API = 'api.php';
  const LEVELS = {
    // limit = clock length; par = time the speed bonus counts down from (keeps old scores comparable)
    easy:   { cols: 3, rows: 4, normal: 6,  star: 0, snow: 0, coal: 0, limit: 60,  par: 60,  preview: 2500, mult: 1.0 },
    medium: { cols: 4, rows: 5, normal: 7,  star: 1, snow: 1, coal: 2, limit: 120, par: 100, preview: 3000, mult: 1.5 },
    hard:   { cols: 5, rows: 6, normal: 12, star: 1, snow: 1, coal: 2, limit: 180, par: 150, preview: 3500, mult: 2.2 },
  };
  const EMOJIS = ['🎅', '🎄', '🎁', '⛄', '🦌', '🔔', '🍪', '🧦', '🕯️', '🍭', '🛷', '🧤', '🎀', '🥛', '🐧', '🧁', '🎶', '🍫', '🦉', '🏠'];
  const STAR = '⭐', SNOW = '❄️', COAL = '🪨';
  const COAL_PENALTY = 5, SNOW_BONUS = 10;
  const PRAISE = ['Nice!', 'Jolly!', 'Merry!', 'Festive!', 'Ho Ho Ho!', 'Sleigh!', 'Unstoppable!', 'Santa-tastic!'];

  // ---------------------------------------------------------------- helpers
  const $ = (s) => document.querySelector(s);
  const $$ = (s) => [...document.querySelectorAll(s)];
  const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
  const shuffle = (a) => { for (let i = a.length - 1; i > 0; i--) { const j = (Math.random() * (i + 1)) | 0; [a[i], a[j]] = [a[j], a[i]]; } return a; };
  const esc = (s) => String(s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const store = {
    get(k, d) { try { const v = localStorage.getItem('fp_' + k); return v === null ? d : JSON.parse(v); } catch { return d; } },
    set(k, v) { try { localStorage.setItem('fp_' + k, JSON.stringify(v)); } catch { /* private mode */ } },
  };

  async function api(action, data, query = '') {
    const opts = data ? { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(data) } : {};
    const res = await fetch(`${API}?action=${action}${query}`, opts);
    let json;
    try { json = await res.json(); } catch { throw new Error('Server unavailable'); }
    if (!res.ok) throw new Error(json.error || 'Request failed');
    return json;
  }

  function toast(msg, ms = 2200) {
    const t = $('#toast');
    t.textContent = msg;
    t.classList.add('show');
    clearTimeout(toast._t);
    toast._t = setTimeout(() => t.classList.remove('show'), ms);
  }

  function banner(text) {
    const b = $('#banner');
    b.textContent = text;
    b.classList.remove('show');
    void b.offsetWidth;
    b.classList.add('show');
  }

  function floatText(el, text, bad = false) {
    const r = el.getBoundingClientRect();
    const f = document.createElement('div');
    f.className = 'float' + (bad ? ' bad' : '');
    f.textContent = text;
    f.style.left = r.left + r.width / 2 - 20 + 'px';
    f.style.top = r.top + 'px';
    document.body.appendChild(f);
    setTimeout(() => f.remove(), 1000);
  }

  function vibrate(p) { if (navigator.vibrate && store.get('sound', true)) navigator.vibrate(p); }

  // ---------------------------------------------------------------- sound (WebAudio, no files)
  const Sound = {
    ctx: null,
    on: store.get('sound', true),
    init() {
      if (!this.ctx) {
        const AC = window.AudioContext || window.webkitAudioContext;
        if (AC) this.ctx = new AC();
      }
      if (this.ctx && this.ctx.state === 'suspended') this.ctx.resume();
    },
    tone(freq, dur = 0.12, type = 'sine', vol = 0.18, delay = 0) {
      if (!this.on || !this.ctx) return;
      const t = this.ctx.currentTime + delay;
      const o = this.ctx.createOscillator();
      const g = this.ctx.createGain();
      o.type = type;
      o.frequency.setValueAtTime(freq, t);
      g.gain.setValueAtTime(0.0001, t);
      g.gain.exponentialRampToValueAtTime(vol, t + 0.01);
      g.gain.exponentialRampToValueAtTime(0.0001, t + dur);
      o.connect(g).connect(this.ctx.destination);
      o.start(t);
      o.stop(t + dur + 0.02);
    },
    bell(freq, delay = 0, dur = 0.5) {
      this.tone(freq, dur, 'sine', 0.16, delay);
      this.tone(freq * 2.01, dur * 0.6, 'sine', 0.05, delay);
      this.tone(freq * 3.02, dur * 0.3, 'triangle', 0.03, delay);
    },
    flip() { this.tone(520 + Math.random() * 80, 0.06, 'triangle', 0.12); },
    match(combo) {
      const base = 523 * Math.pow(1.0595, Math.min(combo, 12) * 2);
      this.bell(base, 0, 0.35);
      this.bell(base * 1.26, 0.08, 0.35);
      this.bell(base * 1.5, 0.16, 0.5);
    },
    miss() { this.tone(220, 0.18, 'sawtooth', 0.06); this.tone(180, 0.22, 'sawtooth', 0.06, 0.08); },
    coal() { this.tone(110, 0.35, 'square', 0.08); this.tone(82, 0.4, 'square', 0.08, 0.1); },
    tick() { this.tone(1200, 0.04, 'square', 0.05); },
    magic() { [784, 988, 1175, 1568].forEach((f, i) => this.bell(f, i * 0.07, 0.4)); },
    win() {
      // Jingle Bells (public domain) — E E E, E E E, E G C D E
      const E = 659, G = 784, C = 523, D = 587;
      const notes = [[E, .15], [E, .15], [E, .3], [E, .15], [E, .15], [E, .3], [E, .15], [G, .15], [C, .2], [D, .1], [E, .5]];
      let t = 0;
      notes.forEach(([f, d]) => { this.bell(f, t, d + 0.25); t += d + 0.03; });
    },
    lose() { [392, 349, 311, 262].forEach((f, i) => this.tone(f, 0.3, 'triangle', 0.12, i * 0.22)); },
  };

  // ---------------------------------------------------------------- snow
  const Snow = (() => {
    const c = $('#snow'), ctx = c.getContext('2d');
    let flakes = [], w, h, dpr;
    const reduced = matchMedia('(prefers-reduced-motion: reduce)').matches;
    function resize() {
      dpr = Math.min(devicePixelRatio || 1, 2);
      w = innerWidth; h = innerHeight;
      c.width = w * dpr; c.height = h * dpr;
      ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
      const n = Math.min(110, Math.round((w * h) / 9000));
      flakes = Array.from({ length: reduced ? 15 : n }, () => mk(true));
    }
    function mk(any) {
      return { x: Math.random() * w, y: any ? Math.random() * h : -10, r: Math.random() * 2.6 + 0.8, s: Math.random() * 0.6 + 0.3, d: Math.random() * Math.PI * 2, o: Math.random() * 0.5 + 0.4 };
    }
    function frame() {
      ctx.clearRect(0, 0, w, h);
      for (const f of flakes) {
        f.y += f.s * (reduced ? 0.3 : 1);
        f.d += 0.01;
        f.x += Math.sin(f.d) * 0.4;
        if (f.y > h + 10) Object.assign(f, mk(false));
        ctx.beginPath();
        ctx.fillStyle = `rgba(255,255,255,${f.o})`;
        ctx.arc(f.x, f.y, f.r, 0, Math.PI * 2);
        ctx.fill();
      }
      requestAnimationFrame(frame);
    }
    addEventListener('resize', resize);
    resize();
    requestAnimationFrame(frame);
  })();

  // ---------------------------------------------------------------- confetti
  const Confetti = (() => {
    const c = $('#confetti'), ctx = c.getContext('2d');
    let parts = [], running = false;
    const colors = ['#c8102e', '#f4c542', '#36d17c', '#ffffff', '#3bc4ff'];
    function burst(n = 160) {
      const dpr = Math.min(devicePixelRatio || 1, 2);
      c.width = innerWidth * dpr; c.height = innerHeight * dpr;
      ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
      for (let i = 0; i < n; i++) {
        parts.push({
          x: innerWidth / 2 + (Math.random() - 0.5) * 120, y: innerHeight * 0.35,
          vx: (Math.random() - 0.5) * 14, vy: Math.random() * -14 - 4,
          w: Math.random() * 8 + 4, h: Math.random() * 5 + 3, r: Math.random() * 6, vr: (Math.random() - 0.5) * 0.3,
          c: colors[(Math.random() * colors.length) | 0], life: 180,
        });
      }
      if (!running) { running = true; requestAnimationFrame(frame); }
    }
    function frame() {
      ctx.clearRect(0, 0, innerWidth, innerHeight);
      parts = parts.filter((p) => p.life-- > 0 && p.y < innerHeight + 20);
      for (const p of parts) {
        p.vy += 0.35; p.vx *= 0.99; p.x += p.vx; p.y += p.vy; p.r += p.vr;
        ctx.save(); ctx.translate(p.x, p.y); ctx.rotate(p.r);
        ctx.fillStyle = p.c; ctx.globalAlpha = Math.min(1, p.life / 40);
        ctx.fillRect(-p.w / 2, -p.h / 2, p.w, p.h);
        ctx.restore();
      }
      if (parts.length) requestAnimationFrame(frame);
      else { running = false; ctx.clearRect(0, 0, innerWidth, innerHeight); }
    }
    return { burst };
  })();

  // ---------------------------------------------------------------- state
  let difficulty = store.get('difficulty', 'easy');
  let S = null; // current game state

  const boardEl = $('#board');

  function showScreen(id) {
    $$('.screen').forEach((s) => s.classList.toggle('active', s.id === id));
  }
  function openModal(id) { $('#' + id).classList.add('open'); }
  function closeModals() { $$('.modal').forEach((m) => m.classList.remove('open')); }

  // ---------------------------------------------------------------- menu
  const nameInput = $('#playerName');
  nameInput.value = String(store.get('name', '')).toUpperCase();
  nameInput.addEventListener('input', () => {
    const pos = nameInput.selectionStart;
    nameInput.value = nameInput.value.toUpperCase();
    nameInput.setSelectionRange(pos, pos);
  });

  function selectDiff(d) {
    difficulty = d;
    store.set('difficulty', d);
    $$('.diff').forEach((b) => b.setAttribute('aria-checked', String(b.dataset.diff === d)));
    const best = store.get('best_' + d, 0);
    $('#bestLine').textContent = best ? `Your best on ${d}: ${best.toLocaleString()} pts` : '';
  }
  $$('.diff').forEach((b) => b.addEventListener('click', () => { Sound.init(); Sound.flip(); selectDiff(b.dataset.diff); }));
  selectDiff(difficulty);

  // background music: song.mp3 on loop, follows the sound toggle
  const music = new Audio('song.mp3');
  music.loop = true;
  music.volume = 0.25;
  music.preload = 'auto';
  let musicOn = store.get('music', true); // music has its own mute, separate from sound effects
  function syncMusic() {
    if (musicOn && !document.hidden) music.play().catch(() => {}); // browsers allow play only after a tap/click
    else music.pause();
  }
  function updateMusicBtn() {
    const b = $('#musicBtn');
    b.textContent = musicOn ? '🎵' : '🔕';
    b.classList.toggle('off', !musicOn);
    b.setAttribute('aria-label', musicOn ? 'Mute music' : 'Play music');
  }
  $('#musicBtn').addEventListener('click', () => {
    musicOn = !musicOn; store.set('music', musicOn); updateMusicBtn(); syncMusic();
  });
  updateMusicBtn();
  ['pointerdown', 'keydown'].forEach((ev) => document.addEventListener(ev, function first() {
    document.removeEventListener(ev, first);
    if (music.paused) syncMusic();
  }));
  document.addEventListener('visibilitychange', () => { if (document.hidden) music.pause(); else syncMusic(); });

  function updateSoundBtn() { $('#soundBtn').textContent = Sound.on ? '🔊' : '🔇'; }
  $('#soundBtn').addEventListener('click', () => {
    Sound.on = !Sound.on; store.set('sound', Sound.on); updateSoundBtn(); Sound.init(); Sound.flip();
  });
  updateSoundBtn();

  $('#playBtn').addEventListener('click', () => {
    Sound.init();
    const name = nameInput.value.trim().replace(/\s+/g, ' ').toUpperCase();
    nameInput.value = name;
    if (!name) { toast('Enter your name first 🎅'); nameInput.focus(); return; }
    store.set('name', name);
    startGame(difficulty);
  });
  nameInput.addEventListener('keydown', (e) => { if (e.key === 'Enter') $('#playBtn').click(); });
  $('#boardBtn').addEventListener('click', () => showLeaderboard(difficulty));
  $('#howBtn').addEventListener('click', () => openModal('howModal'));
  $$('[data-close]').forEach((b) => b.addEventListener('click', closeModals));
  $$('.modal').forEach((m) => m.addEventListener('click', (e) => { if (e.target === m && m.id !== 'resultModal') closeModals(); }));

  // ---------------------------------------------------------------- game setup
  function buildDeck(cfg) {
    const picks = shuffle([...EMOJIS]).slice(0, cfg.normal);
    const deck = [];
    let id = 0;
    for (const e of picks) deck.push({ id: id++, face: e, kind: 'normal' }, { id: id++, face: e, kind: 'normal' });
    for (let i = 0; i < cfg.star; i++) deck.push({ id: id++, face: STAR, kind: 'star' }, { id: id++, face: STAR, kind: 'star' });
    for (let i = 0; i < cfg.snow; i++) deck.push({ id: id++, face: SNOW, kind: 'snow' }, { id: id++, face: SNOW, kind: 'snow' });
    for (let i = 0; i < cfg.coal; i++) deck.push({ id: id++, face: COAL, kind: 'coal' });
    return shuffle(deck);
  }

  function layoutBoard() {
    if (!S) return;
    const { cols, rows } = S.cfg;
    const landscape = innerWidth > innerHeight * 1.15;
    boardEl.style.setProperty('--cols', landscape ? Math.max(cols, rows) : Math.min(cols, rows));
    boardEl.style.setProperty('--rows', landscape ? Math.min(cols, rows) : Math.max(cols, rows));
    requestAnimationFrame(() => {
      const first = boardEl.querySelector('.card');
      if (first) boardEl.style.setProperty('--card-font', Math.round(first.clientWidth * 0.52) + 'px');
    });
  }
  addEventListener('resize', layoutBoard);
  addEventListener('orientationchange', () => setTimeout(layoutBoard, 200));

  function renderCard(c, i) {
    const el = document.createElement('button');
    el.className = 'card deal' + (c.kind === 'star' || c.kind === 'snow' ? ' special' : '') + (c.kind === 'coal' ? ' coal' : '');
    el.style.animationDelay = i * 30 + 'ms';
    el.dataset.id = c.id;
    el.setAttribute('aria-label', 'Hidden card');
    el.innerHTML = `<div class="inner"><div class="face back"></div><div class="face front"><span class="emoji">${c.face}</span></div></div>`;
    el.addEventListener('click', () => onCardClick(el));
    el.addEventListener('animationend', () => el.classList.remove('deal'), { once: true });
    c.el = el;
    return el;
  }

  async function startGame(diff) {
    stopTimer();
    closeModals();
    const cfg = LEVELS[diff];
    const deck = buildDeck(cfg);
    S = {
      diff, cfg, deck,
      byId: new Map(deck.map((c) => [c.id, c])),
      totalPairs: cfg.normal + cfg.star + cfg.snow,
      pairs: 0, moves: 0, combo: 0, maxCombo: 0,
      open: [], lock: true, started: false, over: false,
      bonus: 0, penalty: 0, snowflakes: 0, coalHits: 0,
      peeks: 1, token: null, t0: 0, lastTick: -1,
      runId: Math.random(),
    };
    const runId = S.runId;

    boardEl.innerHTML = '';
    boardEl.classList.remove('reveal');
    deck.forEach((c, i) => boardEl.appendChild(renderCard(c, i)));
    layoutBoard();
    updateHud();
    $('#time').textContent = cfg.limit;
    $('#timefill').style.width = '100%';
    $('#timefill').classList.remove('low');
    $('#peekBtn').disabled = true;
    $('#peekBtn .badge').textContent = S.peeks;
    showScreen('game');

    // deal, then preview
    await sleep(deck.length * 30 + 450);
    if (S?.runId !== runId) return;
    banner('Memorise!');
    Sound.magic();
    boardEl.classList.add('reveal');
    await sleep(cfg.preview);
    if (S?.runId !== runId) return;
    boardEl.classList.remove('reveal');
    await sleep(450);
    if (S?.runId !== runId) return;

    // register the game with the server (server measures the real time)
    try {
      const r = await api('start', { difficulty: diff });
      if (S?.runId !== runId) return;
      S.token = r.token;
    } catch (e) {
      S.token = null;
      toast('Offline mode — score won\'t be saved');
    }
    if (S?.runId !== runId) return;
    banner('Go!');
    S.lock = false;
    S.started = true;
    S.t0 = performance.now();
    $('#peekBtn').disabled = false;
    startTimer();
  }

  // ---------------------------------------------------------------- timer
  let timerId = null;
  function startTimer() { stopTimer(); timerId = setInterval(tick, 100); tick(); }
  function stopTimer() { if (timerId) clearInterval(timerId); timerId = null; }
  function elapsed() { return (performance.now() - S.t0) / 1000; }
  function timeLeft() { return S.cfg.limit + S.bonus - S.penalty - elapsed(); }
  function tick() {
    if (!S || S.over) return;
    const left = Math.max(0, timeLeft());
    const secs = Math.ceil(left);
    $('#time').textContent = secs;
    const fill = $('#timefill');
    fill.style.width = Math.min(100, (left / S.cfg.limit) * 100) + '%';
    fill.classList.toggle('low', left <= 10);
    if (left <= 10 && secs !== S.lastTick && secs > 0) { S.lastTick = secs; Sound.tick(); }
    if (left <= 0) loseGame();
  }

  function updateHud() {
    $('#moves').textContent = S.moves;
    $('#pairs').textContent = `${S.pairs}/${S.totalPairs}`;
    const cb = $('#combo');
    cb.textContent = '×' + S.combo;
    const stat = cb.parentElement;
    stat.classList.toggle('hot', S.combo >= 2);
    if (S.combo >= 2) { stat.classList.remove('hot'); void stat.offsetWidth; stat.classList.add('hot'); }
  }

  // ---------------------------------------------------------------- gameplay
  function flipUp(c) {
    c.el.classList.add('flipped');
    c.el.setAttribute('aria-label', c.kind === 'coal' ? 'Lump of coal' : 'Card ' + c.face);
  }
  function flipDown(c) {
    c.el.classList.remove('flipped', 'miss');
    c.el.setAttribute('aria-label', 'Hidden card');
  }

  function onCardClick(el) {
    if (!S || S.lock || S.over) return;
    const c = S.byId.get(+el.dataset.id);
    if (!c || c.matched || S.open.includes(c)) return;
    Sound.flip();
    flipUp(c);

    if (c.kind === 'coal') { hitCoal(c); return; }

    S.open.push(c);
    if (S.open.length < 2) return;

    S.moves++;
    const [a, b] = S.open;
    if (a.face === b.face) onMatch(a, b);
    else onMiss(a, b);
    updateHud();
  }

  function onMatch(a, b) {
    S.open = [];
    a.matched = b.matched = true;
    a.el.classList.add('matched'); b.el.classList.add('matched');
    setTimeout(() => { a.el.classList.add('done'); b.el.classList.add('done'); }, 900);
    S.pairs++;
    S.combo++;
    S.maxCombo = Math.max(S.maxCombo, S.combo);
    Sound.match(S.combo);
    vibrate(20);

    if (S.combo >= 2) {
      floatText(b.el, `🔥 ×${S.combo}`);
      if (S.combo >= 3) banner(PRAISE[Math.min(S.combo - 3, PRAISE.length - 1)] + ` ×${S.combo}`);
    } else floatText(b.el, '+100');

    if (a.kind === 'snow') {
      S.bonus += SNOW_BONUS;
      S.snowflakes++;
      banner('❄️ +10 seconds!');
      floatText(b.el, '+10s');
      Sound.magic();
    } else if (a.kind === 'star') {
      banner('⭐ Starlight!');
      Sound.magic();
      reveal(1500);
    }

    if (S.pairs === S.totalPairs) winGame();
  }

  function onMiss(a, b) {
    S.lock = true;
    S.combo = 0;
    Sound.miss();
    vibrate(40);
    setTimeout(() => { a.el.classList.add('miss'); b.el.classList.add('miss'); }, 380);
    const run = S.runId;
    setTimeout(() => {
      if (!S || S.over || S.runId !== run) return;
      flipDown(a); flipDown(b);
      S.open = [];
      S.lock = false;
    }, 950);
  }

  function hitCoal(c) {
    S.lock = true;
    S.combo = 0;
    S.penalty += COAL_PENALTY;
    S.coalHits++;
    updateHud();
    Sound.coal();
    vibrate([60, 40, 60]);
    floatText(c.el, `-${COAL_PENALTY}s`, true);
    banner('🪨 Coal! Shuffle!');
    setTimeout(() => c.el.classList.add('miss'), 300);
    const run = S.runId;
    const alive = () => S && !S.over && S.runId === run;
    setTimeout(async () => {
      if (!alive()) return;
      flipDown(c);
      S.open.forEach(flipDown);
      S.open = [];
      await sleep(450);
      if (!alive()) return;
      shuffleHidden();
      await sleep(500);
      if (alive()) S.lock = false;
    }, 900);
    tick();
  }

  /** Shuffle the positions of all unmatched cards with a FLIP animation. */
  function shuffleHidden() {
    const cards = [...boardEl.children];
    const hiddenSlots = cards.map((el, i) => ({ el, i })).filter(({ el }) => !el.classList.contains('matched'));
    const before = new Map(cards.map((el) => [el, el.getBoundingClientRect()]));
    const moved = shuffle(hiddenSlots.map((s) => s.el));
    const order = [...cards];
    hiddenSlots.forEach((slot, k) => { order[slot.i] = moved[k]; });
    order.forEach((el) => boardEl.appendChild(el));
    for (const el of moved) {
      const a = before.get(el), b = el.getBoundingClientRect();
      const dx = a.left - b.left, dy = a.top - b.top;
      if (!dx && !dy) continue;
      el.style.transition = 'none';
      el.style.transform = `translate(${dx}px, ${dy}px)`;
      requestAnimationFrame(() => requestAnimationFrame(() => {
        el.style.transition = 'transform .45s cubic-bezier(.3,.7,.3,1)';
        el.style.transform = '';
      }));
    }
  }

  async function reveal(ms) {
    const wasLocked = S.lock, run = S.runId;
    S.lock = true;
    boardEl.classList.add('reveal');
    await sleep(ms);
    if (!S || S.runId !== run) return;
    boardEl.classList.remove('reveal');
    await sleep(350);
    if (S && !S.over && S.runId === run && !wasLocked) S.lock = false;
  }

  $('#peekBtn').addEventListener('click', () => {
    if (!S || !S.started || S.over || S.lock || S.peeks <= 0) return;
    S.peeks--;
    $('#peekBtn .badge').textContent = S.peeks;
    $('#peekBtn').disabled = true;
    banner('🎅 Santa\'s peek!');
    Sound.magic();
    reveal(1200);
  });

  $('#quitBtn').addEventListener('click', () => {
    if (S && S.started && !S.over && !confirm('Leave this game? Progress will be lost.')) return;
    endRun();
    showScreen('menu');
  });

  function endRun() {
    if (S) { S.over = true; S.runId = null; }
    stopTimer();
  }

  // ---------------------------------------------------------------- results
  // mirror of the server formula (used only for offline play)
  function localScore() {
    const { cfg } = S;
    const pairs = S.totalPairs;
    const secs = elapsed();
    const base = pairs * 100;
    const timeBonus = Math.max(0, cfg.par - secs) * 10;
    const efficiency = Math.max(0, Math.ceil(pairs * 2.2) - S.moves) * 40;
    const combo = Math.max(0, S.maxCombo - 1) * 75;
    return Math.round((base + timeBonus + efficiency + combo) * cfg.mult);
  }

  function statsHtml(secs) {
    return `<div><small>Time</small><b>${secs.toFixed(1)}s</b></div>
            <div><small>Moves</small><b>${S.moves}</b></div>
            <div><small>Best combo</small><b>×${S.maxCombo}</b></div>`;
  }

  function countUp(el, to) {
    const start = performance.now(), dur = 1100;
    const step = (t) => {
      const p = Math.min(1, (t - start) / dur);
      el.textContent = Math.round(to * (1 - Math.pow(1 - p, 3))).toLocaleString();
      if (p < 1) requestAnimationFrame(step);
    };
    requestAnimationFrame(step);
  }

  async function winGame() {
    S.over = true;
    S.lock = true;
    stopTimer();
    const secs = elapsed();
    await sleep(700);
    Sound.win();
    Confetti.burst();
    vibrate([30, 50, 30, 50, 80]);

    $('#resultEmoji').textContent = ['🎉', '🎄', '🎅', '⭐'][(Math.random() * 4) | 0];
    $('#resultTitle').textContent = 'Merry Matching!';
    $('#resultStats').innerHTML = statsHtml(secs);
    $('#resultScore').textContent = '…';
    $('#resultMsg').textContent = 'Wrapping up your score…';
    openModal('resultModal');

    let score, msg;
    if (S.token) {
      try {
        const r = await api('submit', {
          token: S.token, name: store.get('name', 'Elf'), moves: S.moves, maxCombo: S.maxCombo, snowflakes: S.snowflakes,
        });
        score = r.score;
        if (r.improved === false) {
          msg = `Your best of ${(+r.best).toLocaleString()} still stands (#${r.rank} on the Nice List)`;
        } else {
          msg = r.rank === 1 ? '🥇 NEW #1 on the Nice List!' : r.rank <= 3 ? `🏅 You're #${r.rank} on the Nice List!` : `You're #${r.rank} on the Nice List`;
        }
      } catch (e) {
        score = localScore();
        msg = 'Not saved: ' + e.message;
      }
    } else {
      score = localScore();
      msg = 'Offline — score not saved to the leaderboard';
    }
    const bestKey = 'best_' + S.diff;
    if (score > store.get(bestKey, 0)) { store.set(bestKey, score); msg += ' · New personal best!'; }
    countUp($('#resultScore'), score);
    $('#resultMsg').textContent = msg;
    selectDiff(S.diff);
  }

  function loseGame() {
    if (S.over) return;
    S.over = true;
    S.lock = true;
    stopTimer();
    $('#time').textContent = 0;
    Sound.lose();
    vibrate(200);
    boardEl.classList.add('reveal');
    setTimeout(() => {
      $('#resultEmoji').textContent = '⏰';
      $('#resultTitle').textContent = "Time's up!";
      $('#resultScore').textContent = `${S.pairs}/${S.totalPairs}`;
      $('#resultStats').innerHTML = statsHtml(elapsed());
      $('#resultMsg').textContent = 'The elves believe in you — try again!';
      openModal('resultModal');
    }, 1200);
  }

  $('#againBtn').addEventListener('click', () => { Sound.init(); startGame(S ? S.diff : difficulty); });
  $('#menuBtn').addEventListener('click', () => { endRun(); closeModals(); showScreen('menu'); });
  $('#resultBoardBtn').addEventListener('click', () => showLeaderboard(S ? S.diff : difficulty));

  // ---------------------------------------------------------------- leaderboard
  let lbDiff = 'easy', lbPeriod = 'all';
  function setTabs() {
    $$('#lbDiff button').forEach((b) => b.classList.toggle('active', b.dataset.diff === lbDiff));
    $$('#lbPeriod button').forEach((b) => b.classList.toggle('active', b.dataset.period === lbPeriod));
  }
  $$('#lbDiff button').forEach((b) => b.addEventListener('click', () => { lbDiff = b.dataset.diff; loadBoard(); }));
  $$('#lbPeriod button').forEach((b) => b.addEventListener('click', () => { lbPeriod = b.dataset.period; loadBoard(); }));

  function showLeaderboard(diff) {
    lbDiff = diff;
    closeModals();
    openModal('boardModal');
    loadBoard();
  }

  async function loadBoard() {
    setTabs();
    const list = $('#lbList');
    list.innerHTML = '<li class="lb-empty">Checking the list twice… 📜</li>';
    const reqDiff = lbDiff, reqPeriod = lbPeriod;
    try {
      const { rows } = await api('leaderboard', null, `&difficulty=${reqDiff}&period=${reqPeriod}`);
      if (reqDiff !== lbDiff || reqPeriod !== lbPeriod) return;
      if (!rows.length) { list.innerHTML = '<li class="lb-empty">No scores yet — be the first! 🎁</li>'; return; }
      const me = (store.get('name', '') || '').toLowerCase();
      const medal = ['🥇', '🥈', '🥉'];
      list.innerHTML = rows.map((r, i) => `
        <li class="${r.name.toLowerCase() === me ? 'me' : ''}">
          <span class="rank">${medal[i] || i + 1}</span>
          <span class="who"><b>${esc(r.name)}</b><small>${(+r.seconds).toFixed(1)}s · ${r.moves} moves · ×${r.max_combo} combo</small></span>
          <span class="pts">${(+r.score).toLocaleString()}</span>
        </li>`).join('');
    } catch (e) {
      list.innerHTML = `<li class="lb-empty">Couldn't reach the North Pole 🛷<br><small>${esc(e.message)}</small></li>`;
    }
  }
})();
