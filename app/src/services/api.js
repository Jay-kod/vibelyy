import { Capacitor } from '@capacitor/core';

// Default to the local Laravel server; VITE_API_BASE_URL overrides this for other environments.
const defaultBaseUrl = Capacitor.getPlatform() === 'android'
  ? 'http://10.0.2.2:8001/api/v1'
  : 'http://127.0.0.1:8001/api/v1';

export const API_BASE_URL = import.meta.env.VITE_API_BASE_URL || defaultBaseUrl;

export class ApiError extends Error {
  constructor(message, status = 0, errors = {}, code = null, kycStatus = null, serverMessage = null) {
    super(message);
    this.name = 'ApiError';
    this.status = status;
    this.errors = errors;
    this.code = code;
    this.kycStatus = kycStatus;
    this.serverMessage = serverMessage;
  }
}

export async function request(endpoint, options = {}) {
  const apiBaseUrl = API_BASE_URL.startsWith('/')
    ? `${globalThis.location?.origin || ''}${API_BASE_URL}`
    : API_BASE_URL;
  const url = `${apiBaseUrl}${endpoint.startsWith('/') ? endpoint : `/${endpoint}`}`;
  const method = String(options.method || 'GET').toUpperCase();
  let requestTarget = '[invalid API URL]';
  try {
    const parsedUrl = new URL(url);
    requestTarget = `${parsedUrl.origin}${parsedUrl.pathname}`;
  } catch {
    // Keep malformed API configuration from hiding the original fetch error.
  }
  const token = localStorage.getItem('pikit_token') || sessionStorage.getItem('pikit_token');

  const headers = {
    'Accept': 'application/json',
    ...(token ? { 'Authorization': `Bearer ${token}` } : {}),
    ...(options.headers || {}),
  };
  if (!(typeof FormData !== 'undefined' && options.body instanceof FormData) && !headers['Content-Type']) {
    headers['Content-Type'] = 'application/json';
  }

  try {
    const response = await fetch(url, {
      ...options,
      headers,
    });

    const data = await response.json().catch(() => null);

    if (!response.ok) {
      const errors = data?.errors && typeof data.errors === 'object' ? data.errors : {};
      const fieldMessages = Object.entries(errors).flatMap(([field, messages]) => {
        const values = Array.isArray(messages) ? messages : [messages];
        return values
          .filter((message) => typeof message === 'string' && message.trim())
          .map((message) => `${field}: ${message}`);
      });
      const serverMessage = data?.message || response.statusText || 'The server rejected the request.';
      const details = fieldMessages.length ? ` ${fieldMessages.join(' ')}` : '';
      const errorMessage = `${method} ${requestTarget} returned HTTP ${response.status}: ${serverMessage}${details}`;

      if (import.meta.env.DEV) {
        console.warn('[Pikit API] HTTP error', {
          method,
          target: requestTarget,
          status: response.status,
          validationFields: Object.keys(errors),
        });
      }

      throw new ApiError(
        errorMessage,
        response.status,
        errors,
        data?.code || null,
        data?.kyc_status || null,
        serverMessage,
      );
    }

    return data;
  } catch (err) {
    if (err instanceof ApiError) {
      throw err;
    }

    const errorName = err instanceof Error ? err.name : 'UnknownError';
    const browserMessage = err instanceof Error && err.message ? err.message : 'Unknown browser error';
    const errorMessage = `${method} ${requestTarget} failed before an HTTP response was received. Browser error: ${errorName}: ${browserMessage}. The API may be unreachable, or the browser may have blocked the request because of CORS or mixed-content rules. Check the API server and browser console.`;

    if (import.meta.env.DEV) {
      console.warn('[Pikit API] Request failed before HTTP response', {
        method,
        target: requestTarget,
        errorName,
      });
    }

    throw new ApiError(errorMessage, 0);
  }
}

export const api = {
  get: (endpoint, options) => request(endpoint, { ...options, method: 'GET' }),
  post: (endpoint, body, options) => request(endpoint, { ...options, method: 'POST', body: JSON.stringify(body) }),
  patch: (endpoint, body, options) => request(endpoint, { ...options, method: 'PATCH', body: JSON.stringify(body) }),
  put: (endpoint, body, options) => request(endpoint, { ...options, method: 'PUT', body: JSON.stringify(body) }),
  delete: (endpoint, options) => request(endpoint, { ...options, method: 'DELETE' }),
  upload: (endpoint, body, options) => request(endpoint, { ...options, method: 'POST', body }),
};
