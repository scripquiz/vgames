// Live countdowns: <span data-countdown="ISO-8601 time">fallback text</span>
// shows the time remaining as h:mm:ss (or "Nd h:mm:ss"). The server-rendered
// fallback stays in place when JavaScript is off.
const countdowns = [...document.querySelectorAll('[data-countdown]')]
    .map((el) => ({ el, target: Date.parse(el.dataset.countdown) }))
    .filter(({ target }) => !Number.isNaN(target));

const pad = (n) => String(n).padStart(2, '0');

function format(ms) {
    const total = Math.max(0, Math.floor(ms / 1000));
    const days = Math.floor(total / 86400);
    const hours = Math.floor((total % 86400) / 3600);
    const clock = `${hours}:${pad(Math.floor((total % 3600) / 60))}:${pad(total % 60)}`;

    return days > 0 ? `${days}d ${clock}` : clock;
}

function tick() {
    const now = Date.now();

    for (const { el, target } of countdowns) {
        el.textContent = format(target - now);
        el.title = new Date(target).toLocaleString();
    }
}

if (countdowns.length > 0) {
    tick();
    setInterval(tick, 1000);
}

// Game loader: <div data-game-mount data-slug data-mode data-seed data-config data-start-url data-submit-url>.
// Each game lives in resources/games/<slug>/index.js and exports init(el, ctx) / destroy().
// Ranked and guest play start a server session first (that uses an attempt), so it waits for a click.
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

    function note(text, tone = 'info') {
        const p = document.createElement('p');
        p.className = `mt-3 rounded-md px-3 py-2 text-center text-sm ${
            tone === 'error' ? 'bg-rose-50 text-rose-800' : tone === 'success' ? 'bg-emerald-50 text-emerald-800' : 'bg-slate-100 text-slate-700'
        }`;
        p.textContent = text;
        mount.appendChild(p);
        return p;
    }

    function setAttemptsLeft(n) {
        const span = document.querySelector('[data-attempts-left] span.font-semibold');
        if (span && Number.isInteger(n)) span.textContent = n;
    }

    const startErrors = {
        403: 'Please verify your email address to play ranked rounds.',
        404: 'This round has ended.',
        419: 'Your session expired. Please reload the page.',
        429: 'No attempts left for this round.',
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

        const play = (ctx) => {
            mount.className = 'rounded-lg border border-slate-200 bg-white p-4 shadow-sm';
            mount.replaceChildren();
            game.init(mount, ctx);
        };

        const practice = (message) => {
            // The page's seed keeps practice on the same puzzle as the round; the game shuffles the layout itself.
            play({ seed: mount.dataset.seed || '', mode: 'practice', config, onFinish: () => {} });
            if (message) note(`${message} Playing in practice mode — scores are not saved.`, 'error');
        };

        const mode = mount.dataset.mode;
        if (mode !== 'ranked' && mode !== 'guest') {
            practice();
            return;
        }

        mount.replaceChildren();
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'rounded-md bg-indigo-600 px-5 py-2.5 text-base font-semibold text-white shadow hover:bg-indigo-500 disabled:opacity-50';
        button.textContent = mode === 'ranked' ? 'Start ranked attempt' : 'Start';
        mount.appendChild(button);

        button.addEventListener('click', async () => {
            button.disabled = true;
            let start;
            try {
                start = await postJson(mount.dataset.startUrl, { game: mount.dataset.slug });
            } catch {
                start = { status: 0, ok: false, data: {} };
            }

            if (!start.ok) {
                practice(startErrors[start.status] ?? 'Could not start a scored game.');
                return;
            }

            const session = start.data;
            setAttemptsLeft(session.attempts_left);

            play({
                seed: session.seed,
                layoutSeed: session.layout_seed,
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
                    if (r.status === 'under_review') {
                        note(`Score ${r.score} saved — it is under review.`);
                    } else if (r.ranked && r.rank) {
                        note(`Score ${r.score} saved. Current rank: #${r.rank}.`, 'success');
                    } else {
                        note(`Score ${r.score} saved.`, 'success');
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
