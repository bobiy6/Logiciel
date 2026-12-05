/** Appels JSON (recherche, création rapide) avec le jeton CSRF de Laravel. */
function xsrf() {
    const m = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/);
    return m ? decodeURIComponent(m[1]) : '';
}

export async function api(url, { method = 'GET', body } = {}) {
    const res = await fetch(url, {
        method,
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': xsrf() },
        body: body ? JSON.stringify(body) : undefined,
        credentials: 'same-origin',
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok) {
        const err = new Error(data.message || 'Erreur');
        err.errors = Object.fromEntries(Object.entries(data.errors ?? {}).map(([k, v]) => [k, Array.isArray(v) ? v[0] : v]));
        throw err;
    }
    return data;
}
