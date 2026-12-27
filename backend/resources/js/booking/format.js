export function formatMoney(value, currency = 'COP') {
    const amount = Number.parseFloat(String(value ?? '0'));

    if (!Number.isFinite(amount)) {
        return '$ 0';
    }

    const fractionDigits = currency === 'COP' ? 0 : 2;

    try {
        return new Intl.NumberFormat('es-CO', {
            style: 'currency',
            currency,
            minimumFractionDigits: fractionDigits,
            maximumFractionDigits: fractionDigits,
        }).format(amount);
    } catch {
        return `$ ${amount.toLocaleString('es-CO')}`;
    }
}

export function formatTime(iso, timeZone) {
    if (!iso) {
        return '';
    }

    const date = new Date(iso);

    if (Number.isNaN(date.getTime())) {
        return '';
    }

    try {
        return new Intl.DateTimeFormat('es-CO', {
            timeZone,
            hour: '2-digit',
            minute: '2-digit',
            hourCycle: 'h23',
        }).format(date);
    } catch {
        return date.toISOString();
    }
}

export function formatDateLong(dateString) {
    if (!dateString || !/^\d{4}-\d{2}-\d{2}$/.test(dateString)) {
        return dateString ?? '';
    }

    const [year, month, day] = dateString.split('-').map(Number);
    const date = new Date(Date.UTC(year, month - 1, day, 12, 0, 0));

    try {
        return new Intl.DateTimeFormat('es-CO', {
            timeZone: 'UTC',
            weekday: 'long',
            day: 'numeric',
            month: 'long',
            year: 'numeric',
        }).format(date);
    } catch {
        return dateString;
    }
}

export function formatDateTime(iso, timeZone, dateString = null) {
    if (!iso) {
        return '';
    }

    const date = new Date(iso);

    if (Number.isNaN(date.getTime())) {
        return iso;
    }

    const fallbackDate = dateString ? formatDateLong(dateString) : '';

    try {
        return new Intl.DateTimeFormat('es-CO', {
            timeZone,
            weekday: 'long',
            day: 'numeric',
            month: 'long',
            year: 'numeric',
            hour: '2-digit',
            minute: '2-digit',
            hourCycle: 'h23',
        }).format(date);
    } catch {
        return fallbackDate !== '' ? `${fallbackDate} ${formatTime(iso, timeZone)}` : iso;
    }
}

export function formatCountdown(totalSeconds) {
    const safeSeconds = Math.max(0, Math.floor(Number(totalSeconds) || 0));
    const minutes = Math.floor(safeSeconds / 60);
    const seconds = safeSeconds % 60;

    return `${String(minutes).padStart(2, '0')}:${String(seconds).padStart(2, '0')}`;
}

export function secondsUntil(iso) {
    if (!iso) {
        return 0;
    }

    const deadline = Date.parse(iso);

    if (Number.isNaN(deadline)) {
        return 0;
    }

    return Math.max(0, Math.floor((deadline - Date.now()) / 1000));
}

export function normalizePhone(value) {
    let cleaned = String(value ?? '').replace(/[\s().-]+/g, '');

    if (cleaned === '') {
        return '';
    }

    if (cleaned[0] !== '+' && /^3\d{9}$/.test(cleaned)) {
        cleaned = `+57${cleaned}`;
    }

    return cleaned;
}

export function samePhone(first, second) {
    const normalizedFirst = normalizePhone(first);
    const normalizedSecond = normalizePhone(second);

    return normalizedFirst !== '' && normalizedFirst === normalizedSecond;
}
