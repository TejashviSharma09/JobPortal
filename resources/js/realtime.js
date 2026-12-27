import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

// Build-time public configuration only. Never expose the Reverb secret.
const key = import.meta.env.VITE_REVERB_APP_KEY;
const nodes = document.querySelectorAll('[data-realtime], [data-presence]');

if (key && nodes.length) {
    window.Pusher = Pusher;
    const scheme = import.meta.env.VITE_REVERB_SCHEME || window.location.protocol.slice(0, -1);
    const port = Number(import.meta.env.VITE_REVERB_PORT || (scheme === 'https' ? 443 : 8080));
    const echo = new Echo({
        broadcaster: 'reverb',
        key,
        wsHost: import.meta.env.VITE_REVERB_HOST || window.location.hostname,
        wsPort: port,
        wssPort: port,
        forceTLS: scheme === 'https',
        enabledTransports: ['ws', 'wss'],
        authEndpoint: '/broadcasting/auth',
        auth: { headers: {
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
            'X-Requested-With': 'XMLHttpRequest',
            'Accept': 'application/json',
        } },
    });

    let reloadTimer;
    for (const node of nodes) {
        const scope = node.dataset.realtime;
        const recipient = node.dataset.recipient;
        const refresh = () => {
            if (node.dataset.autoRefresh === 'true') {
                clearTimeout(reloadTimer);
                reloadTimer = setTimeout(() => window.location.reload(), 500);
            } else {
                node.hidden = false;
            }
        };
        if (scope === 'catalogue') echo.channel('catalogue').listen('.recruitment.refresh', refresh);
        if (scope === 'applications' && recipient) echo.private(`users.${recipient}.applications`).listen('.recruitment.refresh', refresh);
        if (scope === 'recruitment' && recipient) echo.private(`companies.${recipient}.recruitment`).listen('.recruitment.refresh', refresh);
        if (node.dataset.presence) {
            const members = new Set();
            const render = () => {
                node.hidden = false;
                const template = members.size === 1 ? node.dataset.presenceOne : node.dataset.presenceMany;
                const number = new Intl.NumberFormat(document.documentElement.lang === 'hi' ? 'hi-IN' : 'en-US').format(members.size);
                node.textContent = (template || ':count').replace(':count', number);
            };
            echo.join(`companies.${node.dataset.presence}.presence`)
                .here(users => { members.clear(); users.forEach(user => members.add(user.id)); render(); })
                .joining(user => { members.add(user.id); render(); })
                .leaving(user => { members.delete(user.id); render(); })
                .error(() => { node.hidden = true; });
        }
    }
    window.addEventListener('pagehide', () => echo.disconnect(), { once: true });
}
