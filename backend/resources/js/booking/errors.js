const DOMAIN_MESSAGES = {
    SLOT_TAKEN: 'Esa franja ya no está disponible. Elige otro horario.',
    SLOT_HELD: 'Otra persona está reservando esa franja. Elige otro horario.',
    HOLD_EXPIRED: 'La reserva temporal venció. Elige la franja de nuevo; conservamos tus datos.',
    HOLD_MISMATCH: 'La reserva temporal no coincide con la franja. Elige la franja de nuevo.',
    HOLD_NOT_FOUND: 'La reserva temporal ya no existe. Elige la franja de nuevo.',
    OTP_INVALID: 'El código es incorrecto. Revísalo e intenta de nuevo.',
    OTP_EXPIRED: 'El código venció. Solicita uno nuevo.',
    OTP_LOCKED: 'Se agotaron los intentos para este código. Solicita uno nuevo.',
    OTP_RATE_LIMITED: 'Alcanzaste el límite de códigos para este teléfono. Intenta más tarde.',
    RATE_LIMITED: 'Demasiados intentos. Espera un momento antes de reintentar.',
    CANCELLATION_WINDOW_CLOSED: 'La ventana para cancelar o reprogramar ya cerró. Contacta a la barbería.',
    SERVICE_NOT_FOUND: 'Uno de los servicios ya no está disponible. Vuelve a elegir.',
    INVALID_STATUS_TRANSITION: 'Esta cita ya no se puede modificar.',
    APPOINTMENT_NOT_FOUND: 'No encontramos la cita.',
    INVALID_PHONE: 'Ingresa un teléfono válido, por ejemplo 3001234567.',
    CONSENT_REQUIRED: 'Debes autorizar el tratamiento de tus datos para continuar.',
    VALIDATION_ERROR: 'Revisa los datos ingresados e intenta de nuevo.',
    UNAUTHENTICATED: 'Tu sesión venció. Verifica tu teléfono de nuevo.',
    IDEMPOTENCY_KEY_REQUIRED: 'No pudimos identificar el intento de reserva. Intenta de nuevo.',
    TENANT_NOT_FOUND: 'La barbería no existe o no está disponible.',
    TENANT_SUSPENDED: 'La barbería no está recibiendo reservas en este momento.',
    CUSTOMER_ANONYMIZED: 'La cuenta del cliente fue anonimizada.',
};

export const SLOT_CONFLICT_CODES = new Set([
    'SLOT_TAKEN',
    'SLOT_HELD',
    'HOLD_EXPIRED',
    'HOLD_MISMATCH',
    'HOLD_NOT_FOUND',
]);

export function friendlyError(error) {
    if (error && typeof error.code === 'string' && DOMAIN_MESSAGES[error.code]) {
        return DOMAIN_MESSAGES[error.code];
    }

    if (error && typeof error.message === 'string' && error.message !== '') {
        return error.message;
    }

    return 'Ocurrió un error inesperado. Intenta de nuevo.';
}

export function validationMessages(error) {
    const details = error && typeof error.details === 'object' && error.details !== null ? error.details : {};
    const messages = {};

    for (const [key, value] of Object.entries(details)) {
        const field = key.split('.')[0];
        const message = Array.isArray(value) && value.length > 0
            ? String(value[0])
            : typeof value === 'string'
                ? value
                : '';

        if (field && message !== '') {
            messages[field] = message;
        }
    }

    return messages;
}
