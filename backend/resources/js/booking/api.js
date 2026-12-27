const PUBLIC_API = '/api/v1/public';

export class ApiError extends Error {
    constructor(status, code, message, details = {}) {
        super(message);
        this.name = 'ApiError';
        this.status = status;
        this.code = code;
        this.details = details;
    }
}

function defaultMessage(status) {
    if (status === 429) {
        return 'Demasiados intentos. Espera un momento antes de reintentar.';
    }

    if (status >= 500) {
        return 'La barbería está teniendo un problema. Intenta de nuevo en unos segundos.';
    }

    return 'No pudimos completar la operación. Intenta de nuevo.';
}

async function request(path, { method = 'GET', body, token, idempotencyKey, query } = {}) {
    let url = `${PUBLIC_API}${path}`;

    if (query) {
        const queryString = query.toString();

        if (queryString !== '') {
            url += `?${queryString}`;
        }
    }

    const headers = { Accept: 'application/json' };

    if (body !== undefined) {
        headers['Content-Type'] = 'application/json';
    }

    if (token) {
        headers.Authorization = `Bearer ${token}`;
    }

    if (idempotencyKey) {
        headers['Idempotency-Key'] = idempotencyKey;
    }

    let response;

    try {
        response = await fetch(url, {
            method,
            headers,
            body: body !== undefined ? JSON.stringify(body) : undefined,
            credentials: 'same-origin',
        });
    } catch {
        throw new ApiError(
            0,
            'NETWORK_ERROR',
            'No pudimos conectar con la barbería. Revisa tu conexión e intenta de nuevo.',
        );
    }

    let payload = null;
    const text = await response.text();

    if (text !== '') {
        try {
            payload = JSON.parse(text);
        } catch {
            payload = null;
        }
    }

    if (!response.ok) {
        const code = payload && typeof payload.code === 'string' ? payload.code : `HTTP_${response.status}`;
        const message = payload && typeof payload.message === 'string' && payload.message !== ''
            ? payload.message
            : defaultMessage(response.status);
        const details = payload && typeof payload.details === 'object' && payload.details !== null
            ? payload.details
            : {};

        throw new ApiError(response.status, code, message, details);
    }

    return payload;
}

export function createIdempotencyKey() {
    const cryptoApi = globalThis.crypto;

    if (cryptoApi && typeof cryptoApi.getRandomValues === 'function') {
        const bytes = new Uint8Array(16);
        cryptoApi.getRandomValues(bytes);

        return `bk_${Array.from(bytes, (byte) => byte.toString(16).padStart(2, '0')).join('')}`;
    }

    return `bk_${Math.random().toString(16).slice(2)}${Date.now().toString(16)}`;
}

export function getAvailability(serviceIds, barberId, date) {
    const query = new URLSearchParams();

    serviceIds.forEach((id) => query.append('service_ids[]', String(id)));

    if (barberId !== null && barberId !== undefined && barberId !== '') {
        query.set('barber_id', String(barberId));
    }

    query.set('date', date);

    return request('/availability', { query });
}

export function createHold({ serviceIds, barberId, start, sessionId }) {
    return request('/holds', {
        method: 'POST',
        body: {
            service_ids: serviceIds,
            barber_id: barberId,
            start,
            session_id: sessionId,
        },
    });
}

export function releaseHold(holdId, sessionId) {
    const query = new URLSearchParams({ session_id: sessionId });

    return request(`/holds/${encodeURIComponent(holdId)}`, { method: 'DELETE', query });
}

export function requestOtp(payload) {
    return request('/otp/request', { method: 'POST', body: payload });
}

export function verifyOtp(payload) {
    return request('/otp/verify', { method: 'POST', body: payload });
}

export function confirmAppointment(payload, token, idempotencyKey) {
    return request('/appointments', {
        method: 'POST',
        token,
        idempotencyKey,
        body: {
            barber_id: payload.barberId,
            service_ids: payload.serviceIds,
            start: payload.start,
            hold_id: payload.holdId,
        },
    });
}

export function listAppointments(token) {
    return request('/customer/appointments', { token });
}

export function cancelAppointment(id, token, reason) {
    const body = reason ? { reason } : {};

    return request(`/customer/appointments/${encodeURIComponent(String(id))}/cancel`, {
        method: 'POST',
        token,
        body,
    });
}

export function rescheduleAppointment(id, token, start) {
    return request(`/customer/appointments/${encodeURIComponent(String(id))}/reschedule`, {
        method: 'POST',
        token,
        body: { start },
    });
}
