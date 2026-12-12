/**
 * Client for the JSON API in public/api/.
 */
import {state} from './state.js';

/**
 * POST JSON (data), POST raw bytes (rawBody) or GET (neither).
 * Resolves with the response object; rejects with a readable Error.
 */
export async function apiRequest(endpoint, data = null, rawBody = null) {
    const options = {
        method: data || rawBody ? 'POST' : 'GET',
        headers: {'X-CSRF-TOKEN': state.csrf},
    };
    // Name shown in History (typed by the user, kept in this browser). Encoded: headers are ASCII-only.
    if (state.userName) options.headers['X-User-Name'] = encodeURIComponent(state.userName);
    if (rawBody) {
        options.headers['Content-Type'] = 'application/octet-stream';
        options.body = rawBody;
    } else if (data) {
        options.headers['Content-Type'] = 'application/json';
        options.body = JSON.stringify(data);
    }

    let response;
    try {
        response = await fetch('api/' + endpoint, options);
    } catch {
        throw new NetworkError('Could not reach the server. Is it still running?');
    }

    const text = await response.text();
    let result;
    try {
        result = JSON.parse(text);
    } catch {
        // A PHP fatal error or misconfigured server returned HTML instead of JSON.
        throw new Error(`Server returned an invalid response (HTTP ${response.status}). Check the PHP error log.`);
    }
    if (!response.ok || !result.success) {
        throw new Error(result.message || 'Request failed.');
    }
    return result;
}

export class NetworkError extends Error {}

/** Retry fn() on network errors only (e.g. a dropped connection during a long upload). */
export async function withRetry(fn, attempts = 3) {
    for (let attempt = 1; ; attempt++) {
        try {
            return await fn();
        } catch (error) {
            if (attempt >= attempts || !(error instanceof NetworkError)) throw error;
            await new Promise(resolve => setTimeout(resolve, 800 * attempt));
        }
    }
}
