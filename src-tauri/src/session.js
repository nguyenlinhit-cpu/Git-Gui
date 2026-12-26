(() => {
    const origin = '__DESKTOP_ORIGIN__';
    if (location.origin !== origin) return;

    const fetchPage = window.fetch.bind(window);
    window.fetch = (input, options) => {
        const request = new Request(input, options);
        const url = new URL(request.url);
        if (url.origin !== origin || !url.pathname.startsWith('/api/')) {
            return fetchPage(request);
        }

        request.headers.set('X-Git-Gui-Desktop', '__DESKTOP_TOKEN__');
        return fetchPage(new Request(request, { redirect: 'error' }));
    };
})();
