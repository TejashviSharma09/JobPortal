for (const section of document.querySelectorAll('[data-load-applications]')) {
    const list = section.querySelector('[data-application-list]');
    const next = section.querySelector('[data-load-more]');
    const message = section.querySelector('[data-load-message]');
    if (!next) continue;
    let busy = false;
    const seen = new Set([...list.querySelectorAll('[data-application-id]')].map(node => node.dataset.applicationId));
    next.addEventListener('click', async event => {
        if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        if (busy) return;
        busy = true;
        next.setAttribute('aria-disabled', 'true');
        section.setAttribute('aria-busy', 'true');
        message.textContent = '';
        try {
            const url = new URL(next.href, location.href);
            if (url.origin !== location.origin) throw new Error('unexpected url');
            const response = await fetch(url, {headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'}, credentials: 'same-origin', cache: 'no-store'});
            if (!response.ok || response.redirected) throw new Error('request failed');
            const data = await response.json();
            const template = document.createElement('template');
            template.innerHTML = data.html; // trusted, escaped Blade HTML from same authorized endpoint
            for (const row of template.content.querySelectorAll('[data-application-id]')) {
                if (seen.has(row.dataset.applicationId)) continue;
                seen.add(row.dataset.applicationId);
                list.append(row);
                if (row.querySelector('[form="bulk-application-status"]')) {
                    const panel = document.querySelector('[data-bulk-panel]');
                    if (panel) panel.hidden = false;
                }
            }
            if (data.next) {
                const url = new URL(data.next, location.href);
                if (url.origin !== location.origin) throw new Error('unexpected url');
                next.href = url;
            } else {
                next.remove();
            }
        } catch {
            message.textContent = section.dataset.error;
        } finally {
            busy = false;
            next.removeAttribute('aria-disabled');
            section.removeAttribute('aria-busy');
        }
    });
}
