import {
    confirmAppointment,
    createHold,
    createIdempotencyKey,
    getAvailability,
    releaseHold,
    requestOtp,
    verifyOtp,
} from './api.js';
import { friendlyError, SLOT_CONFLICT_CODES, validationMessages } from './errors.js';
import { readConfig } from './config.js';
import {
    formatCountdown,
    formatDateLong,
    formatDateTime,
    formatMoney,
    formatTime,
    samePhone,
    secondsUntil,
} from './format.js';
import {
    clearCustomerSession,
    getBookingSessionId,
    readCustomerSession,
    saveCustomerSession,
} from './storage.js';

export default function bookingApp() {
    const config = readConfig();
    const remembered = readCustomerSession();
    let availabilityRequest = 0;

    return {
        config,
        step: 1,
        services: config.services ?? [],
        barbers: config.barbers ?? [],
        selectedServiceIds: [],
        selectedBarberId: null,
        date: config.today ?? '',
        slots: [],
        availabilityLoading: false,
        availabilityError: '',
        availabilityLoaded: false,
        selectedSlot: null,
        hold: null,
        holdSeconds: 0,
        holdTimer: null,
        holdExpired: false,
        holdBarberId: null,
        sessionId: getBookingSessionId(),
        form: {
            name: remembered?.customer?.name ?? '',
            phone: remembered?.customer?.phone ?? '',
            consent: false,
            whatsapp_opt_in: false,
        },
        remembered,
        otp: {
            requested: false,
            code: '',
            expiresAt: null,
            debugCode: '',
            sending: false,
            verifying: false,
        },
        errorMessage: '',
        errorCode: '',
        fieldErrors: {},
        submitting: false,
        confirming: false,
        idempotencyKey: '',
        confirmation: null,
        confirmationBarberName: '',

        formatMoney,
        formatTime,
        formatDateLong,
        formatDateTime,
        formatCountdown,

        init() {
            const saved = readCustomerSession();
            this.remembered = saved;

            if (saved?.customer) {
                if (this.form.name === '') {
                    this.form.name = saved.customer.name ?? '';
                }

                if (this.form.phone === '') {
                    this.form.phone = saved.customer.phone ?? '';
                }
            }
        },

        destroy() {
            this.stopHoldCountdown();
        },

        get selectedServices() {
            return this.services.filter((service) => this.selectedServiceIds.includes(service.id));
        },

        get serviceIds() {
            return this.selectedServices.map((service) => service.id);
        },

        get selectedTotal() {
            return this.selectedServices.reduce(
                (total, service) => total + Number.parseFloat(String(service.price ?? '0')),
                0,
            );
        },

        get canUseRemembered() {
            return Boolean(
                this.remembered?.token
                && !this.otp.requested
                && samePhone(this.form.phone, this.remembered.customer?.phone ?? ''),
            );
        },

        scrollTop() {
            window.scrollTo(0, 0);
        },

        clearError() {
            this.errorMessage = '';
            this.errorCode = '';
        },

        isServiceSelected(id) {
            return this.selectedServiceIds.includes(id);
        },

        toggleService(id) {
            this.fieldErrors = { ...this.fieldErrors, services: '' };

            if (this.selectedServiceIds.includes(id)) {
                this.selectedServiceIds = this.selectedServiceIds.filter((item) => item !== id);
            } else {
                this.selectedServiceIds = [...this.selectedServiceIds, id];
            }
        },

        continueToBarber() {
            if (this.selectedServiceIds.length === 0) {
                this.fieldErrors = { ...this.fieldErrors, services: 'Selecciona al menos un servicio.' };

                return;
            }

            this.fieldErrors = {};
            this.clearError();
            this.step = 2;
            this.scrollTop();
        },

        isBarberSelected(id) {
            return id === null ? this.selectedBarberId === null : this.selectedBarberId === id;
        },

        chooseBarber(id) {
            this.selectedBarberId = id;
        },

        continueToSchedule() {
            this.clearError();
            this.availabilityError = '';
            this.step = 3;
            this.scrollTop();
            this.loadAvailability();
        },

        previousStep() {
            this.clearError();
            this.availabilityError = '';

            if (this.step === 2) {
                this.step = 1;
            } else if (this.step === 3) {
                this.step = 2;
            }

            this.scrollTop();
        },

        async loadAvailability() {
            if (!this.date) {
                this.availabilityError = 'Elige una fecha para consultar los horarios.';

                return;
            }

            const request = ++availabilityRequest;
            this.availabilityLoading = true;
            this.availabilityError = '';
            this.availabilityLoaded = false;
            this.slots = [];

            try {
                const payload = await getAvailability(
                    this.serviceIds,
                    this.selectedBarberId,
                    this.date,
                );

                if (request !== availabilityRequest) {
                    return;
                }

                const data = payload?.data ?? {};
                const requestedBarber = this.selectedBarberId;
                const rawSlots = Array.isArray(data.slots) ? data.slots : [];

                this.slots = requestedBarber === null
                    ? rawSlots
                    : rawSlots.filter((slot) => Array.isArray(slot.barber_ids)
                        && slot.barber_ids.includes(Number(requestedBarber)));
                this.availabilityLoaded = true;
            } catch (error) {
                if (request !== availabilityRequest) {
                    return;
                }

                this.slots = [];
                this.availabilityError = friendlyError(error);
                this.availabilityLoaded = true;
            } finally {
                if (request === availabilityRequest) {
                    this.availabilityLoading = false;
                }
            }
        },

        slotTime(slot) {
            return formatTime(slot.start, this.config.timezone);
        },

        slotBarberHint(slot) {
            const ids = Array.isArray(slot.barber_ids) ? slot.barber_ids : [];

            if (ids.length === 0) {
                return '';
            }

            if (ids.length > 1) {
                return `${ids.length} disponibles`;
            }

            return this.barberName(ids[0]);
        },

        barberName(id) {
            if (id === null || id === undefined || id === '') {
                return 'Primer disponible';
            }

            const barber = this.barbers.find((item) => Number(item.id) === Number(id));

            return barber ? barber.name : `Barbero #${id}`;
        },

        holdBarberName() {
            return this.barberName(this.hold?.barber_id ?? this.holdBarberId);
        },

        selectedDateTimeLabel() {
            const time = this.selectedSlot
                ? this.slotTime(this.selectedSlot)
                : formatTime(this.hold?.start, this.config.timezone);

            return `${formatDateLong(this.date)}${time ? ` · ${time}` : ''}`;
        },

        async chooseSlot(slot) {
            this.clearError();
            this.availabilityError = '';

            if (this.submitting) {
                return;
            }

            const barberId = this.selectedBarberId !== null
                ? Number(this.selectedBarberId)
                : Number(slot.barber_ids?.[0] ?? 0);

            if (!Number.isInteger(barberId) || barberId <= 0) {
                this.availabilityError = 'No hay barbero disponible para esta franja. Prueba otro horario.';

                return;
            }

            this.submitting = true;

            try {
                if (this.hold?.id) {
                    try {
                        await releaseHold(this.hold.id, this.sessionId);
                    } catch {
                        // Un hold vencido o ya reemplazado no impide reservar.
                    }
                }

                const payload = await createHold({
                    serviceIds: this.serviceIds,
                    barberId,
                    start: slot.start,
                    sessionId: this.sessionId,
                });
                const hold = payload?.data;

                if (!hold || !hold.id) {
                    throw new Error('No pudimos bloquear la franja. Intenta de nuevo.');
                }

                this.hold = hold;
                this.selectedSlot = slot;
                this.holdBarberId = Number(hold.barber_id ?? barberId);
                this.holdExpired = false;
                this.idempotencyKey = '';
                this.otp.requested = false;
                this.otp.code = '';
                this.otp.debugCode = '';
                this.otp.expiresAt = null;
                this.startHoldCountdown();
                this.step = 4;
                this.scrollTop();
            } catch (error) {
                this.availabilityError = friendlyError(error);

                if (SLOT_CONFLICT_CODES.has(error?.code)) {
                    await this.loadAvailability();
                }
            } finally {
                this.submitting = false;
            }
        },

        startHoldCountdown() {
            this.stopHoldCountdown();
            this.holdSeconds = secondsUntil(this.hold?.expires_at);

            if (!this.hold?.expires_at) {
                return;
            }

            this.holdTimer = window.setInterval(() => {
                this.holdSeconds = secondsUntil(this.hold?.expires_at);

                if (this.holdSeconds <= 0) {
                    this.stopHoldCountdown();
                    this.holdExpired = true;
                    this.errorCode = 'HOLD_EXPIRED';
                    this.errorMessage = friendlyError({ code: 'HOLD_EXPIRED' });
                    this.otp.requested = false;
                    this.otp.code = '';
                    this.step = 4;
                }
            }, 1000);
        },

        stopHoldCountdown() {
            if (this.holdTimer !== null) {
                window.clearInterval(this.holdTimer);
                this.holdTimer = null;
            }
        },

        async releaseCurrentHold() {
            if (this.hold?.id) {
                try {
                    await releaseHold(this.hold.id, this.sessionId);
                } catch {
                    // El hold expira por TTL si ya no existe.
                }
            }

            this.stopHoldCountdown();
            this.hold = null;
            this.selectedSlot = null;
            this.holdExpired = false;
        },

        async goBackToSchedule() {
            await this.releaseCurrentHold();
            this.clearError();
            this.availabilityError = '';
            this.idempotencyKey = '';
            this.otp.requested = false;
            this.otp.code = '';
            this.otp.debugCode = '';
            this.step = 3;
            this.scrollTop();
            await this.loadAvailability();
        },

        handleDataSubmit() {
            const fieldErrors = {};
            const name = this.form.name.trim();
            const phone = this.form.phone.trim();

            if (name === '') {
                fieldErrors.name = 'Ingresa tu nombre.';
            } else if (name.length > 100) {
                fieldErrors.name = 'El nombre no puede superar 100 caracteres.';
            }

            if (phone === '') {
                fieldErrors.phone = 'Ingresa tu número de celular.';
            } else if (phone.length > 20) {
                fieldErrors.phone = 'El teléfono no puede superar 20 caracteres.';
            }

            if (!this.form.consent) {
                fieldErrors.consent = 'Autoriza el tratamiento de tus datos para continuar.';
            }

            this.fieldErrors = fieldErrors;

            if (Object.keys(fieldErrors).length > 0) {
                return;
            }

            this.clearError();
            this.confirmOrRequestOtp();
        },

        async confirmOrRequestOtp() {
            if (this.holdExpired) {
                this.errorCode = 'HOLD_EXPIRED';
                this.errorMessage = friendlyError({ code: 'HOLD_EXPIRED' });

                return;
            }

            if (this.canUseRemembered) {
                await this.confirmBooking(this.remembered.token);

                return;
            }

            await this.sendOtp();
        },

        async sendOtp() {
            if (this.otp.sending) {
                return;
            }

            this.otp.sending = true;
            this.errorMessage = '';
            this.errorCode = '';

            try {
                const payload = await requestOtp({
                    name: this.form.name.trim(),
                    phone: this.form.phone.trim(),
                    consent: true,
                    whatsapp_opt_in: Boolean(this.form.whatsapp_opt_in),
                    device_name: 'FadeSpace Web',
                });
                const data = payload?.data ?? {};

                this.otp.requested = true;
                this.otp.code = '';
                this.otp.expiresAt = data.expires_at ?? null;
                this.otp.debugCode = data.debug_code ?? '';
                this.step = 5;
                this.scrollTop();
            } catch (error) {
                if (error?.code === 'CONSENT_REQUIRED') {
                    this.fieldErrors = { ...this.fieldErrors, consent: friendlyError(error) };
                }

                this.errorCode = error?.code ?? '';
                this.errorMessage = friendlyError(error);

                if (error?.code === 'VALIDATION_ERROR') {
                    this.fieldErrors = { ...this.fieldErrors, ...validationMessages(error) };
                }
            } finally {
                this.otp.sending = false;
            }
        },

        otpExpiresLabel() {
            return this.otp.expiresAt ? formatTime(this.otp.expiresAt, this.config.timezone) : '';
        },

        editData() {
            this.otp.requested = false;
            this.otp.code = '';
            this.errorMessage = '';
            this.errorCode = '';
            this.step = 4;
            this.scrollTop();
        },

        resendOtp() {
            return this.sendOtp();
        },

        async verifyOtpAndBook() {
            if (this.otp.verifying || this.confirming) {
                return;
            }

            const code = this.otp.code.trim();

            if (!/^\d{6}$/.test(code)) {
                this.errorMessage = 'Ingresa el código de 6 dígitos.';
                this.errorCode = 'VALIDATION_ERROR';

                return;
            }

            if (this.holdExpired || !this.hold?.id) {
                this.handleBookingError({ status: 409, code: 'HOLD_EXPIRED', message: '' });

                return;
            }

            this.otp.verifying = true;
            this.errorMessage = '';
            this.errorCode = '';

            try {
                const payload = await verifyOtp({
                    phone: this.form.phone.trim(),
                    code,
                    device_name: 'FadeSpace Web',
                });
                const saved = saveCustomerSession({
                    token: payload?.access_token,
                    expires_at: payload?.expires_at,
                    customer: payload?.customer,
                });
                this.remembered = saved;
                await this.confirmBooking(saved.token);
            } catch (error) {
                this.handleBookingError(error);
            } finally {
                this.otp.verifying = false;
            }
        },

        async confirmBooking(token) {
            if (this.confirming) {
                return;
            }

            if (!this.hold?.id) {
                this.handleBookingError({ status: 409, code: 'HOLD_EXPIRED', message: '' });

                return;
            }

            if (this.holdExpired) {
                this.handleBookingError({ status: 409, code: 'HOLD_EXPIRED', message: '' });

                return;
            }

            this.confirming = true;
            this.errorMessage = '';
            this.errorCode = '';
            this.fieldErrors = {};

            if (this.idempotencyKey === '') {
                this.idempotencyKey = createIdempotencyKey();
            }

            try {
                const payload = await confirmAppointment({
                    barberId: this.hold.barber_id ?? this.holdBarberId,
                    serviceIds: this.serviceIds,
                    start: this.hold.start,
                    holdId: this.hold.id,
                }, token, this.idempotencyKey);
                const appointment = payload?.data;

                if (!appointment || !appointment.id) {
                    throw new Error('No pudimos confirmar la cita. Intenta de nuevo.');
                }

                this.stopHoldCountdown();
                this.confirmation = appointment;
                this.confirmationBarberName = this.barberName(
                    appointment.barber_id ?? this.hold.barber_id ?? this.holdBarberId,
                );
                this.hold = null;
                this.holdExpired = false;
                this.otp.requested = false;
                this.otp.code = '';
                this.otp.debugCode = '';
                this.idempotencyKey = '';
                this.step = 6;
                this.scrollTop();
            } catch (error) {
                this.handleBookingError(error);
            } finally {
                this.confirming = false;
            }
        },

        handleBookingError(error) {
            const code = typeof error?.code === 'string' ? error.code : '';
            this.errorCode = code;

            const unauthorized = error?.status === 401
                || error?.status === 403
                || code === 'UNAUTHENTICATED'
                || code === 'INSUFFICIENT_ABILITY';

            if (unauthorized) {
                clearCustomerSession();
                this.remembered = null;
                this.otp.requested = false;
                this.otp.code = '';
                this.idempotencyKey = '';
                this.errorMessage = code === 'INSUFFICIENT_ABILITY'
                    ? 'La credencial guardada ya no es válida. Solicita un nuevo código.'
                    : 'Tu sesión guardada venció. Solicita un código para confirmar tu cita.';
                this.step = 4;

                return;
            }

            if (SLOT_CONFLICT_CODES.has(code)) {
                this.errorMessage = friendlyError(error);
                this.stopHoldCountdown();
                this.holdExpired = code === 'HOLD_EXPIRED';
                this.hold = null;
                this.idempotencyKey = '';
                this.otp.requested = false;
                this.otp.code = '';
                this.step = 4;

                return;
            }

            this.errorMessage = friendlyError(error);

            if (code === 'VALIDATION_ERROR') {
                const messages = validationMessages(error);

                if (Object.keys(messages).length > 0) {
                    this.fieldErrors = { ...this.fieldErrors, ...messages };
                }
            }
        },

        confirmationDateTime() {
            if (!this.confirmation) {
                return '';
            }

            return `${formatDateLong(this.confirmation.scheduled_date)} · ${formatTime(this.confirmation.start, this.config.timezone)}`;
        },

        confirmationServicesLabel() {
            const services = Array.isArray(this.confirmation?.services) ? this.confirmation.services : [];

            return services.map((service) => service.service_name).join(', ');
        },

        bookAnother() {
            this.stopHoldCountdown();
            const saved = readCustomerSession();
            this.remembered = saved;
            this.step = 1;
            this.selectedServiceIds = [];
            this.selectedBarberId = null;
            this.date = this.config.today ?? '';
            this.slots = [];
            this.availabilityLoaded = false;
            this.availabilityError = '';
            this.selectedSlot = null;
            this.hold = null;
            this.holdExpired = false;
            this.holdBarberId = null;
            this.otp = {
                requested: false,
                code: '',
                expiresAt: null,
                debugCode: '',
                sending: false,
                verifying: false,
            };
            this.errorMessage = '';
            this.errorCode = '';
            this.fieldErrors = {};
            this.idempotencyKey = '';
            this.confirmation = null;
            this.confirmationBarberName = '';
            this.form = {
                name: saved?.customer?.name ?? '',
                phone: saved?.customer?.phone ?? '',
                consent: false,
                whatsapp_opt_in: false,
            };
            this.scrollTop();
        },
    };
}
