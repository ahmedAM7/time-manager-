const API_URL = process.env.REACT_APP_API_URL || 'http://localhost:8000';

function csrfToken() {
    const cookie = document.cookie.split('; ').find((item) => item.startsWith('XSRF-TOKEN='));
    return cookie ? decodeURIComponent(cookie.substring('XSRF-TOKEN='.length)) : '';
}

export async function request(path, options = {}) {
    const response = await fetch(`${API_URL}${path}`, {
        credentials: 'include',
        ...options,
        headers: {
            Accept: 'application/json',
            ...(options.body ? { 'Content-Type': 'application/json' } : {}),
            ...(csrfToken() ? { 'X-XSRF-TOKEN': csrfToken() } : {}),
            ...options.headers,
        },
    });

    if (!response.ok) {
        const data = await response.json().catch(() => ({}));
        const error = new Error(data.message || 'Could not connect to the server.');
        error.status = response.status;
        error.fields = data.errors || {};
        throw error;
    }

    return response.status === 204 ? null : response.json();
}

export async function login(username, password) {
    // This endpoint sets cookies and has no JSON response.
    const response = await fetch(`${API_URL}/sanctum/csrf-cookie`, { credentials: 'include' });
    if (!response.ok) throw new Error('Could not initialize your session.');
    return request('/api/session/login', { method: 'POST', body: JSON.stringify({ username, password }) });
}
