/**
 * Centralized API Fetch utility with CSRF token and 401 auto-handling.
 */
export async function apiFetch(url, options = {}) {
    const defaultHeaders = {
        'Accept': 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
    };

    const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
    if (token) {
        defaultHeaders['X-CSRF-TOKEN'] = token;
    }

    const isFormData = typeof FormData !== 'undefined' && options.body instanceof FormData;
    if (!isFormData && options.body && typeof options.body === 'string') {
        defaultHeaders['Content-Type'] = 'application/json';
    }

    const mergedHeaders = {
        ...defaultHeaders,
        ...(options.headers || {}),
    };

    const response = await fetch(url, {
        ...options,
        headers: mergedHeaders,
    });

    if (response.status === 401) {
        // If unauthenticated on protected routes, redirect to login
        if (window.location.pathname !== '/' && window.location.pathname !== '/login') {
            window.location.href = '/';
        }
    }

    return response;
}

export default apiFetch;
