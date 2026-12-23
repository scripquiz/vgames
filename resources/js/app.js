// Live countdowns: <span data-countdown="ISO-8601 time">fallback text</span>
// shows the time remaining as "Nd Nh" for a day or more, then h:mm:ss. The
// server-rendered fallback stays in place when JavaScript is off.
// At zero, data-countdown-reload reloads the page, and an ancestor's
// data-countdown-done text replaces that ancestor's content.
const countdowns = [...document.querySelectorAll('[data-countdown]')]
    .map((el) => {
        const target = Date.parse(el.dataset.countdown);

        // Only a countdown still running at load acts at zero, so a fast device clock can't cause a reload loop.
        return { el, target, running: target > Date.now() };
    })
    .filter(({ target }) => !Number.isNaN(target));

const pad = (n) => String(n).padStart(2, '0');

function format(ms) {
    const total = Math.max(0, Math.floor(ms / 1000));
    const days = Math.floor(total / 86400);
    const hours = Math.floor((total % 86400) / 3600);
    const clock = `${hours}:${pad(Math.floor((total % 3600) / 60))}:${pad(total % 60)}`;

    return days > 0 ? `${days}d ${hours}h` : clock;
}

function finish(el) {
    if (el.hasAttribute('data-countdown-reload')) {
        window.location.reload();
        return;
    }

    const holder = el.closest('[data-countdown-done]');
    if (holder) {
        holder.textContent = holder.dataset.countdownDone;
    }
}

function tick() {
    const now = Date.now();

    for (const countdown of countdowns) {
        const { el, target } = countdown;
        el.textContent = format(target - now);
        el.title = new Date(target).toLocaleString();

        if (countdown.running && target <= now) {
            countdown.running = false;
            finish(el);
        }
    }
}

if (countdowns.length > 0) {
    tick();
    setInterval(tick, 1000);
}

// Phone menu: the header links live in a right-side panel that the hamburger button slides in.
const menuButton = document.querySelector('[data-menu-button]');

if (menuButton) {
    const menu = document.getElementById(menuButton.getAttribute('aria-controls'));
    const backdrop = document.querySelector('[data-menu-backdrop]');
    const closeButton = menu.querySelector('[data-menu-close]');

    const setMenu = (open) => {
        menu.toggleAttribute('data-open', open);
        backdrop.toggleAttribute('data-open', open);
        menuButton.setAttribute('aria-expanded', String(open));
        document.body.style.overflow = open ? 'hidden' : '';

        if (open) {
            closeButton.focus();
        } else {
            menuButton.focus({ preventScroll: true });
        }
    };

    menuButton.addEventListener('click', () => setMenu(true));
    closeButton.addEventListener('click', () => setMenu(false));
    backdrop.addEventListener('click', () => setMenu(false));
    menu.addEventListener('click', (event) => {
        if (event.target.closest('a')) {
            setMenu(false);
        }
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && menu.hasAttribute('data-open')) {
            setMenu(false);
        }
    });
}

// Light and dark mode: the head script picks the theme before the page is painted; this button switches and saves it.
const themeToggle = document.querySelector('[data-theme-toggle]');

if (themeToggle) {
    const deviceTheme = window.matchMedia('(prefers-color-scheme: dark)');

    const savedTheme = () => {
        try {
            return localStorage.getItem('vgames-theme');
        } catch {
            return null;
        }
    };

    const showTheme = (isDark) => {
        document.documentElement.dataset.theme = isDark ? 'dark' : 'light';
        document.querySelector('meta[name="theme-color"]').content = isDark ? '#101614' : '#f8f7f4';
        themeToggle.setAttribute('aria-label', isDark ? 'Switch to light mode' : 'Switch to dark mode');
    };

    showTheme(document.documentElement.dataset.theme === 'dark');

    themeToggle.addEventListener('click', () => {
        const isDark = document.documentElement.dataset.theme !== 'dark';

        showTheme(isDark);

        try {
            localStorage.setItem('vgames-theme', isDark ? 'dark' : 'light');
        } catch {
            // Storage is blocked: the choice lasts until the next page.
        }
    });

    // Until the player chooses, follow the device.
    deviceTheme.addEventListener('change', (event) => {
        if (! savedTheme()) {
            showTheme(event.matches);
        }
    });
}

// Beta ribbon: the info button opens a dialog with a short note and the feedback form.
const betaDialog = document.querySelector('[data-beta-dialog]');

if (betaDialog) {
    const openButton = document.querySelector('[data-beta-open]');
    const form = betaDialog.querySelector('[data-beta-form]');
    const status = betaDialog.querySelector('[data-beta-status]');

    openButton.addEventListener('click', () => {
        betaDialog.showModal();
        openButton.setAttribute('aria-expanded', 'true');
    });
    betaDialog.addEventListener('close', () => openButton.setAttribute('aria-expanded', 'false'));
    betaDialog.querySelector('[data-beta-close]').addEventListener('click', () => betaDialog.close());

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const submit = form.querySelector('[type="submit"]');
        const body = Object.fromEntries(new FormData(form));
        body.page_url = location.href;
        submit.disabled = true;
        status.className = 'text-sm text-slate-600';
        status.textContent = 'Sending…';

        try {
            const res = await fetch(form.action, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
                },
                body: JSON.stringify(body),
            });

            if (res.ok) {
                form.reset();
                status.className = 'text-sm text-emerald-700';
                status.textContent = 'Thanks! We read every note.';
            } else {
                const data = await res.json().catch(() => ({}));
                status.className = 'text-sm text-red-700';
                status.textContent = res.status === 429
                    ? 'You have sent a few already. Please try again later.'
                    : (Object.values(data.errors ?? {})[0]?.[0] ?? 'Could not send. Please try again.');
            }
        } catch {
            status.className = 'text-sm text-red-700';
            status.textContent = 'Could not send. Please try again.';
        } finally {
            submit.disabled = false;
        }
    });
}

// Game loader: <divdata-game-mount data-slug data-mode data-seed data-config data-start-url data-submit-url>.
// Each game lives in resources/games/<slug>/index.js and exports init(el, ctx) / destroy().
// Live play (mode 'ranked') starts a server session first, so it waits for a click. Practice starts at once.
const gameModules = import.meta.glob('../games/*/index.js');
const mount = document.querySelector('[data-game-mount]');

if (mount) {
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content ?? '';

    async function postJson(url, body) {
        const res = await fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify(body),
        });
        let data = {};
        try {
            data = await res.json();
        } catch {
            // Empty or non-JSON body.
        }
        return { status: res.status, ok: res.ok, data };
    }

    // The game's game-over card, once there is one.
    const resultSlot = () => mount.querySelector('[data-result-slot]') ?? mount;

    function note(text, tone = 'info') {
        const p = document.createElement('p');
        p.className = `mt-3 rounded-md px-3 py-2 text-center text-sm ${
            tone === 'error' ? 'bg-rose-50 text-rose-800' : tone === 'success' ? 'bg-emerald-50 text-emerald-800' : 'bg-slate-100 text-slate-700'
        }`;
        p.textContent = text;
        resultSlot().appendChild(p);
        return p;
    }

    function setAttemptsLeft(n) {
        const span = document.querySelector('[data-attempts-left] span.font-semibold');
        if (span && Number.isInteger(n)) span.textContent = n;
    }

    const startErrors = {
        403: 'Please verify your email address to play Live rounds.',
        404: 'This round has ended.',
        419: 'Your session expired. Please reload the page.',
        429: 'Too many tries. Please wait a minute and reload the page.',
    };

    async function boot() {
        const loader = gameModules[`../games/${mount.dataset.slug}/index.js`];
        if (!loader) {
            mount.textContent = 'This game is not available yet.';
            return;
        }

        let game;
        try {
            game = await loader();
        } catch {
            mount.textContent = 'The game failed to load. Please reload the page.';
            return;
        }

        let config = {};
        try {
            config = JSON.parse(mount.dataset.config || '{}') ?? {};
        } catch {
            // Keep the defaults.
        }

        // Unlimited practice: a reload starts a fresh game.
        function offerReplay() {
            const again = document.createElement('button');
            again.type = 'button';
            again.className = 'mx-auto mt-3 block rounded-md bg-[#777] px-5 py-2.5 text-base font-semibold text-white shadow hover:bg-[#666] disabled:opacity-50';
            again.textContent = 'Play Again';
            again.addEventListener('click', () => window.location.reload());
            resultSlot().appendChild(again);
        }

        // After a Live attempt: straight on to practice.
        function offerPractice() {
            const link = document.createElement('a');
            link.href = `${window.location.pathname}?mode=practice`;
            link.className = 'mx-auto mt-3 block w-fit rounded-md bg-blue-700 px-5 py-2.5 text-base font-semibold text-white shadow hover:bg-blue-800';
            link.textContent = 'Practise now';
            resultSlot().appendChild(link);
        }

        const play = (ctx) => {
            mount.className = 'rounded-lg border border-slate-200 bg-white p-4 shadow-sm';
            mount.replaceChildren();
            game.init(mount, {
                ...ctx,
                onFinish: async (result) => {
                    // Wait for the score to be saved, so a replay can't cut the request off.
                    const saved = await ctx.onFinish(result);
                    if (ctx.mode === 'ranked') {
                        if (practiceOpen) offerPractice();
                    }
                    else offerReplay();
                    return saved;
                },
            });
        };

        // A Live attempt that can't start falls back here, so the page has to stop looking Live.
        const showPracticeMode = () => {
            mount.dataset.mode = 'practice';
            const banner = document.querySelector('[data-mode-banner]');
            if (banner) banner.dataset.mode = 'practice';
            document.querySelector('[data-live-only]')?.remove();
        };

        const practice = (message) => {
            showPracticeMode();
            // The page's seed is a practice puzzle, never the round's; the game shuffles the layout itself.
            play({ seed: mount.dataset.seed || '', mode: 'practice', config, onFinish: () => {} });
            if (message) note(`${message} Playing in practice mode — scores are not saved.`, 'error');
        };

        const practiceOpen = mount.dataset.practice !== '0';

        // Practice is hidden for this game: a Live attempt that can't start ends here, not in practice.
        const liveUnavailable = (message) => {
            document.querySelector('[data-mode-banner]')?.remove();
            document.querySelector('[data-live-only]')?.remove();
            mount.className = 'card p-6 text-center text-sm text-slate-700';
            mount.textContent = message;
        };

        const mode = mount.dataset.mode;
        if (mode !== 'ranked') {
            practice();
            return;
        }

        mount.replaceChildren();
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'mx-auto block rounded-md bg-emerald-700 px-5 py-2.5 text-base font-semibold text-white shadow hover:bg-emerald-600 disabled:opacity-50';
        button.textContent = 'Start Now';
        mount.appendChild(button);
        button.addEventListener('click', async () => {
            button.disabled = true;
            // A stray tap on a tab would abandon the attempt.
            document.querySelector('[data-mode-tabs]')?.remove();
            let start;
            try {
                start = await postJson(mount.dataset.startUrl, { game: mount.dataset.slug });
            } catch {
                start = { status: 0, ok: false, data: {} };
            }

            if (!start.ok && !practiceOpen) {
                liveUnavailable(start.data.attempts_left === 0
                    ? 'You have already participated. The leaderboard will be available after the round ends.'
                    : startErrors[start.status] ?? 'Could not start a scored game.');
                return;
            }

            if (!start.ok) {
                // 429 is either the per-minute rate limit or a player with no attempts left.
                practice(start.data.attempts_left === 0
                    ? 'No attempts left for this round.'
                    : startErrors[start.status] ?? 'Could not start a scored game.');
                return;
            }

            const session = start.data;
            setAttemptsLeft(session.attempts_left);

            play({
                seed: session.seed,
                layoutSeed: session.layout_seed,
                puzzleId: session.puzzle_id,
                // Quiz games trade the token for their questions (play.questions); the server never sends answers.
                token: session.token,
                questionsUrl: mount.dataset.questionsUrl ?? '',
                // Word games send each guess to the server to be checked (play.guess).
                guessUrl: mount.dataset.guessUrl ?? '',
                mode: session.mode,
                config: { ...config, ...(session.config ?? {}) },
                onFinish: async ({ score, durationMs, moves }) => {
                    const status = note('Saving your score…');
                    let res;
                    try {
                        res = await postJson(mount.dataset.submitUrl, {
                            token: session.token,
                            score,
                            duration_ms: durationMs,
                            moves,
                        });
                    } catch {
                        res = { status: 0, ok: false, data: {} };
                    }

                    if (!res.ok) {
                        status.remove();
                        note(
                            res.status === 410 ? 'The round closed before your score arrived.'
                                : res.status === 409 ? 'This attempt was already submitted.'
                                    : 'Your score could not be saved.',
                            'error',
                        );
                        return;
                    }

                    const r = res.data;
                    status.remove();
                    // A game that draws its own score card (data-own-result) gets the response instead of a note.
                    if (resultSlot().hasAttribute('data-own-result')) return r;
                    if (r.status === 'under_review') {
                        note(`Score ${r.score} saved — it is under review.`);
                    } else {
                        // No rank here: it can still change before the leaderboard is published.
                        note(`Score ${r.score} saved. Leaderboard will be published after the round ends.`, 'success');
                    }
                },
            });
        });
    }

    boot();
}

// Offline support: the service worker lives at the site root so it can see every page.
if ('serviceWorker' in navigator && window.isSecureContext) {
    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/sw.js').catch(() => {});
    });
}

// Announcement banner: a closable one stays hidden once closed, until its content changes (the key changes).
document.querySelectorAll('[data-announcement]').forEach((banner) => {
    const closeButton = banner.querySelector('[data-announcement-close]');

    if (!closeButton) {
        return;
    }

    const storageKey = `announcement-closed:${banner.dataset.key}`;

    try {
        if (localStorage.getItem(storageKey)) {
            banner.remove();
            return;
        }
    } catch (e) {
        // Storage unavailable: just show it.
    }

    closeButton.addEventListener('click', () => {
        banner.remove();

        try {
            localStorage.setItem(storageKey, '1');
        } catch (e) {
            // Ignore.
        }
    });
});
