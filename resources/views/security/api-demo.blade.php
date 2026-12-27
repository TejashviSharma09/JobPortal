<x-layout>
    <x-card class="space-y-4">
        <h1 class="text-2xl font-bold">{{ __('First-party API demonstration') }}</h1>
        <p>{{ __('This page uses your existing session cookie, not a bearer token.') }}</p>
        <button type="button" id="api-demo-run" class="rounded bg-indigo-600 text-white px-4 py-2">{{ __('Test API session') }}</button>
        <pre id="api-demo-result" class="whitespace-pre-wrap break-all rounded bg-slate-100 p-3" aria-live="polite"></pre>
    </x-card>
    <script>
        document.getElementById('api-demo-run').addEventListener('click', async () => {
            const result = document.getElementById('api-demo-result');
            try {
                const options = {credentials: 'same-origin', headers: {Accept: 'application/json'}, referrerPolicy: 'same-origin'};
                await fetch(@json(route('sanctum.csrf-cookie', [], false)), options);
                const cookie = document.cookie.split('; ').find(value => value.startsWith('XSRF-TOKEN='));
                if (!cookie) throw new Error('CSRF cookie missing');
                const profile = await fetch(@json(route('api.v1.me', [], false)), options);
                const check = await fetch(@json(route('api.v1.session.check', [], false)), {
                    ...options, method: 'POST',
                    headers: {...options.headers, 'X-XSRF-TOKEN': decodeURIComponent(cookie.slice('XSRF-TOKEN='.length))}
                });
                result.textContent = JSON.stringify({profile: await profile.json(), session: await check.json()}, null, 2);
            } catch {
                result.textContent = 'API request failed.';
            }
        });
    </script>
</x-layout>
