(() => {
    const origin = '__DESKTOP_ORIGIN__';
    if (location.origin !== origin) return;

    const fetchPage = window.fetch.bind(window);
    window.fetch = (input, options) => {
        const rawUrl = input instanceof Request ? input.url : String(input);
        const url = new URL(rawUrl, location.href);
        if (url.origin !== origin || !url.pathname.startsWith('/api/')) {
            return fetchPage(input, options);
        }

        const headers = new Headers(input instanceof Request ? input.headers : undefined);
        if (options && options.headers) {
            new Headers(options.headers).forEach((value, key) => headers.set(key, value));
        }
        headers.set('X-Git-Gui-Desktop', '__DESKTOP_TOKEN__');

        if (input instanceof Request) {
            return fetchPage(new Request(input, { ...options, headers, redirect: 'error' }));
        }
        return fetchPage(input, { ...options, headers, redirect: 'error' });
    };
})();
