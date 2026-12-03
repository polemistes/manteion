import { echo, echoIsConfigured } from '@laravel/echo-vue';

/** A Wayfinder route definition (or anything shaped like one). */
export type Endpoint = {
    url: string;
    method: 'get' | 'head' | 'post' | 'put' | 'patch' | 'delete' | 'options';
};

/** A JSON request that did not succeed; `status` is 0 when the network failed. */
export class RequestError extends Error {
    constructor(
        public readonly status: number,
        message: string,
    ) {
        super(message);
        this.name = 'RequestError';
    }
}

/** The session's CSRF token as Laravel hands it out (the XSRF-TOKEN cookie). */
export function xsrfToken(): string | null {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]*)/);

    return match ? decodeURIComponent(match[1]) : null;
}

/** This tab's Reverb socket id, once connected. */
export function socketId(): string | null {
    if (!echoIsConfigured()) {
        return null;
    }

    try {
        return echo().socketId() || null;
    } catch {
        return null;
    }
}

const changeListeners = new Set<() => void>();

/**
 * Calls `listener` whenever a request through requestJson may have changed
 * something on the server (anything but a GET: when it is sent, and when its
 * answer is here), so what was read ahead of it can be dropped (lib/quickTabs.ts). Returns a
 * function that stops it.
 */
export function onServerChange(listener: () => void): () => void {
    changeListeners.add(listener);

    return () => {
        changeListeners.delete(listener);
    };
}

/**
 * Calls one of the app's JSON endpoints as the signed-in page: the CSRF
 * token from the XSRF-TOKEN cookie, `Accept: application/json` (so Laravel
 * answers with JSON and status codes instead of redirects), and the Echo
 * socket id so a `->toOthers()` broadcast skips this tab. `keepalive` lets
 * the request outlive the page (presence when the tab closes). A `body`
 * goes as JSON, unless it is a FormData (a file upload), which goes as it
 * is.
 *
 * Resolves with the decoded JSON body, or null when there is none (204, or
 * a non-JSON answer); rejects with a RequestError otherwise.
 */
export async function requestJson<T>(
    endpoint: Endpoint,
    body?: unknown,
    options: { keepalive?: boolean; signal?: AbortSignal } = {},
): Promise<T | null> {
    const headers: Record<string, string> = {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
    };
    const xsrf = xsrfToken();
    const socket = socketId();

    if (xsrf) {
        headers['X-XSRF-TOKEN'] = xsrf;
    }

    if (socket) {
        headers['X-Socket-ID'] = socket;
    }

    const isForm = body instanceof FormData;

    if (body !== undefined && !isForm) {
        headers['Content-Type'] = 'application/json';
    }

    const method = endpoint.method.toUpperCase();
    const changes = method !== 'GET' && method !== 'HEAD';
    const tellOfChange = (): void => {
        if (changes) {
            changeListeners.forEach((listener) => listener());
        }
    };
    let response: Response;

    // Told twice: what is read from now on may be from before the change,
    // and so may what is read until the answer is here.
    tellOfChange();

    try {
        response = await fetch(endpoint.url, {
            method,
            headers,
            body:
                body === undefined || isForm
                    ? (body as FormData | undefined)
                    : JSON.stringify(body),
            credentials: 'same-origin',
            keepalive: options.keepalive,
            signal: options.signal,
        });
    } catch (error) {
        throw new RequestError(
            0,
            `${method} ${endpoint.url} failed: ${String(error)}`,
        );
    }

    tellOfChange();

    if (!response.ok) {
        throw new RequestError(
            response.status,
            `${method} ${endpoint.url} answered ${response.status}`,
        );
    }

    if (
        response.status === 204 ||
        !response.headers.get('Content-Type')?.includes('json')
    ) {
        return null;
    }

    try {
        return (await response.json()) as T;
    } catch {
        throw new RequestError(
            response.status,
            `${method} ${endpoint.url} answered invalid JSON`,
        );
    }
}
