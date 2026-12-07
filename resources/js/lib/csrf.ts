/**
 * Inertia login rotates the session; resolve the cookie for each request.
 */
export function csrfHeaders(): Record<string, string> {
    const cookie = document.cookie
        .split('; ')
        .find((value) => value.startsWith('XSRF-TOKEN='));
    if (cookie) {
        return {
            'X-XSRF-TOKEN': decodeURIComponent(
                cookie.slice('XSRF-TOKEN='.length),
            ),
        };
    }
    const token = document.querySelector<HTMLMetaElement>(
        'meta[name="csrf-token"]',
    )?.content;
    return token ? { 'X-CSRF-TOKEN': token } : {};
}
