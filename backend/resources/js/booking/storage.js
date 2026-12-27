const SESSION_KEY = 'fadespace.customer.session.v1';
const BOOKING_SESSION_KEY = 'fadespace.booking.session.v1';

let memoryBookingSessionId = null;

export function readCustomerSession() {
    try {
        const raw = window.localStorage.getItem(SESSION_KEY);

        if (!raw) {
            return null;
        }

        const parsed = JSON.parse(raw);

        if (!parsed || typeof parsed.token !== 'string' || parsed.token === '') {
            return null;
        }

        if (parsed.expires_at && Date.parse(parsed.expires_at) <= Date.now()) {
            clearCustomerSession();

            return null;
        }

        return parsed;
    } catch {
        return null;
    }
}

export function saveCustomerSession({ token, expires_at, customer }) {
    const session = {
        token: String(token),
        token_type: 'Bearer',
        expires_at: expires_at ?? null,
        customer: customer ?? null,
    };

    try {
        window.localStorage.setItem(SESSION_KEY, JSON.stringify(session));
    } catch {
        // Almacenamiento bloqueado (modo privado): la sesión dura lo que la página.
    }

    return session;
}

export function clearCustomerSession() {
    try {
        window.localStorage.removeItem(SESSION_KEY);
    } catch {
        // Sin acceso a localStorage no hay nada que limpiar.
    }
}

function randomHex(bytesLength) {
    const cryptoApi = globalThis.crypto;

    if (cryptoApi && typeof cryptoApi.getRandomValues === 'function') {
        const bytes = new Uint8Array(bytesLength);
        cryptoApi.getRandomValues(bytes);

        return Array.from(bytes, (byte) => byte.toString(16).padStart(2, '0')).join('');
    }

    let output = '';

    while (output.length < bytesLength * 2) {
        output += Math.random().toString(16).slice(2);
    }

    return output.slice(0, bytesLength * 2);
}

export function getBookingSessionId() {
    if (memoryBookingSessionId) {
        return memoryBookingSessionId;
    }

    let existing = null;

    try {
        existing = window.sessionStorage.getItem(BOOKING_SESSION_KEY);
    } catch {
        existing = null;
    }

    if (existing && existing.length >= 16 && existing.length <= 64) {
        memoryBookingSessionId = existing;

        return existing;
    }

    memoryBookingSessionId = randomHex(16);

    try {
        window.sessionStorage.setItem(BOOKING_SESSION_KEY, memoryBookingSessionId);
    } catch {
        // Sin sessionStorage el id vive solo en memoria.
    }

    return memoryBookingSessionId;
}
