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

// Offline support: the service worker lives at the site root so it can see every page.
if ('serviceWorker' in navigator && window.isSecureContext) {
    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/sw.js').catch(() => {});
    });
}
