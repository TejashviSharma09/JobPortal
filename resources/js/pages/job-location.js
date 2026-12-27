for (const widget of document.querySelectorAll('[data-job-map]')) {
    const frame = widget.querySelector('[data-map-frame]');
    const hint = widget.querySelector('[data-map-hint]');
    const buttons = [...widget.querySelectorAll('[data-map-mode]')];
    function load(mode, params, active) {
        const url = new URL('https://www.google.com/maps/embed/v1/' + mode);
        url.searchParams.set('key', widget.dataset.key);
        for (const [key, value] of Object.entries(params)) url.searchParams.set(key, value);
        frame.src = url.href;
        frame.hidden = false;
        hint.hidden = true;
        buttons.forEach(button => button.setAttribute('aria-pressed', String(button === active)));
    }
    for (const button of buttons) {
        button.addEventListener('click', () => {
            const location = widget.dataset.location;
            const mode = button.dataset.mapMode;
            if (mode === 'place') load('place', {q: location}, button);
            else load('search', {q: (mode === 'transit' ? 'public transport stations near ' : 'cafés near ') + location}, button);
        });
    }
    widget.querySelector('[data-directions]').addEventListener('submit', event => {
        event.preventDefault();
        const form = new FormData(event.currentTarget);
        const origin = String(form.get('origin')).trim();
        const mode = form.get('mode');
        if (!origin || !['driving', 'walking', 'transit'].includes(mode)) return;
        load('directions', {origin, destination: widget.dataset.location, mode}, null);
    });
}
