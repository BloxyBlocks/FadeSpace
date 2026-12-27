import {
    cancelAppointment,
    getAvailability,
    listAppointments,
    requestOtp,
    rescheduleAppointment,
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
} from './format.js';
import {
    clearCustomerSession,
    readCustomerSession,
    saveCustomerSession,
} from './storage.js';

const STATUS_LABELS = {
    pending: 'Pendiente',
    confirmed: 'Confirmada',
    in_chair: 'En silla',
    completed: 'Completada',
    cancelled: 'Cancelada',
    no_show: 'No asistió',
};

export default function myAppointmentsApp() {
    const config = readConfig();
    const session = readCustomerSession();
    let rescheduleRequest = 0;

    return {
        config,
        session,
        loading: false,
        errorMessage: '',
        successMessage: '',
        appointments: [],
        auth: {
            name: '',
            phone: '',
            consent: false,
            whatsapp_opt_in: false,
            requested: false,
            debugCode: '',
            expiresAt: null,
            code: '',
            sending: false,
            verifying: false,
        },
        authError: '',
        authFieldErrors: {},
        reschedule: {
            appointmentId: null,
            date: config.today ?? '',
            slots: [],
            loading: false,
            loaded: false,
            busy: false,
            error: '',
        },
        cancel: {
            appointmentId: null,
            reason: '',
            busy: false,
            error: '',
        },

        formatMoney,
        formatTime,
        formatDateLong,
        formatDateTime,
        formatCountdown,

        init() {
            if (this.session?.token) {
                this.loadAppointments();
            }
        },

        async loadAppointments() {
            if (!this.session?.token) {
                return;
            }

            this.loading = true;
            this.errorMessage = '';

            try {
                const payload = await listAppointments(this.session.token);
                this.appointments = Array.isArray(payload?.data) ? payload.data : [];
            } catch (error) {
                if (error?.status === 401 || error?.status === 403) {
                    this.handleUnauthorized('Tu sesión venció. Verifica tu teléfono para ver tus citas.');
                } else {
                    this.errorMessage = friendlyError(error);
                }
            } finally {
                this.loading = false;
            }
        },

        handleUnauthorized(message = 'Tu sesión venció. Verifica tu teléfono de nuevo.') {
            clearCustomerSession();
            rescheduleRequest++;
            this.session = null;
            this.appointments = [];
            this.loading = false;
            this.reschedule.appointmentId = null;
            this.cancel.appointmentId = null;
            this.authError = message;
        },

        clearAuthError() {
            this.authError = '';
            this.authFieldErrors = {};
        },

        sendAuthOtp() {
            if (this.auth.sending) {
                return Promise.resolve();
            }

            const fieldErrors = {};
            const name = this.auth.name.trim();
            const phone = this.auth.phone.trim();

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

            if (!this.auth.consent) {
                fieldErrors.consent = 'Autoriza el tratamiento de tus datos para continuar.';
            }

            this.authFieldErrors = fieldErrors;

            if (Object.keys(fieldErrors).length > 0) {
                return Promise.resolve();
            }

            this.auth.sending = true;
            this.authError = '';

            return requestOtp({
                name,
                phone,
                consent: true,
                whatsapp_opt_in: Boolean(this.auth.whatsapp_opt_in),
                device_name: 'FadeSpace Web',
            }).then((payload) => {
                const data = payload?.data ?? {};

                this.auth.requested = true;
                this.auth.code = '';
                this.auth.expiresAt = data.expires_at ?? null;
                this.auth.debugCode = data.debug_code ?? '';
            }).catch((error) => {
                this.authError = friendlyError(error);

                if (error?.code === 'VALIDATION_ERROR') {
                    this.authFieldErrors = validationMessages(error);
                }
            }).finally(() => {
                this.auth.sending = false;
            });
        },

        resendAuthOtp() {
            return this.sendAuthOtp();
        },

        editAuthPhone() {
            this.auth.requested = false;
            this.auth.code = '';
            this.auth.debugCode = '';
            this.authError = '';
        },

        async verifyAuthOtp() {
            if (this.auth.verifying) {
                return;
            }

            const code = this.auth.code.trim();

            if (!/^\d{6}$/.test(code)) {
                this.authError = 'Ingresa el código de 6 dígitos.';

                return;
            }

            this.auth.verifying = true;
            this.authError = '';

            try {
                const payload = await verifyOtp({
                    phone: this.auth.phone.trim(),
                    code,
                    device_name: 'FadeSpace Web',
                });
                const saved = saveCustomerSession({
                    token: payload?.access_token,
                    expires_at: payload?.expires_at,
                    customer: payload?.customer,
                });

                this.session = saved;
                this.auth.requested = false;
                this.auth.code = '';
                this.auth.debugCode = '';
                this.authError = '';
                this.successMessage = 'Teléfono verificado. Ya puedes gestionar tus citas.';
                await this.loadAppointments();
            } catch (error) {
                this.authError = friendlyError(error);
            } finally {
                this.auth.verifying = false;
            }
        },

        otpExpiresLabel() {
            return this.auth.expiresAt ? formatTime(this.auth.expiresAt, this.config.timezone) : '';
        },

        logout() {
            clearCustomerSession();
            rescheduleRequest++;
            this.session = null;
            this.appointments = [];
            this.errorMessage = '';
            this.successMessage = '';
            this.authError = '';
            this.authFieldErrors = {};
            this.reschedule.appointmentId = null;
            this.cancel.appointmentId = null;
        },

        statusLabel(status) {
            return STATUS_LABELS[status] ?? status;
        },

        servicesLabel(appointment) {
            const services = Array.isArray(appointment.services) ? appointment.services : [];

            return services.map((service) => service.service_name).join(', ');
        },

        dateTimeLabel(appointment) {
            return `${formatDateLong(appointment.scheduled_date)} · ${formatTime(appointment.start, this.config.timezone)}`;
        },

        barberName(id) {
            if (id === null || id === undefined || id === '') {
                return 'Barbero';
            }

            const barber = (this.config.barbers ?? []).find((item) => Number(item.id) === Number(id));

            return barber ? barber.name : `Barbero #${id}`;
        },

        canModify(appointment) {
            return appointment.status === 'pending' || appointment.status === 'confirmed';
        },

        replaceAppointment(updated) {
            if (!updated || !updated.id) {
                return;
            }

            const exists = this.appointments.some((appointment) => appointment.id === updated.id);
            const merged = exists
                ? this.appointments.map((appointment) => (appointment.id === updated.id ? updated : appointment))
                : [...this.appointments, updated];

            this.appointments = merged.sort((first, second) => Date.parse(second.start) - Date.parse(first.start));
        },

        openReschedule(appointment) {
            this.cancel.appointmentId = null;
            this.cancel.error = '';
            this.successMessage = '';
            this.reschedule = {
                appointmentId: appointment.id,
                date: this.config.today ?? '',
                slots: [],
                loading: false,
                loaded: false,
                busy: false,
                error: '',
            };

            return this.loadRescheduleSlots(appointment);
        },

        async loadRescheduleSlots(appointment) {
            if (!this.session?.token) {
                this.handleUnauthorized();

                return;
            }

            if (!this.reschedule.date) {
                this.reschedule.error = 'Elige una fecha para consultar los horarios.';

                return;
            }

            const serviceIds = (Array.isArray(appointment.services) ? appointment.services : [])
                .map((service) => Number(service.service_id))
                .filter((id) => Number.isInteger(id) && id > 0);

            if (serviceIds.length === 0) {
                this.reschedule.error = 'No pudimos cargar los servicios de esta cita.';

                return;
            }

            const request = ++rescheduleRequest;
            this.reschedule.loading = true;
            this.reschedule.error = '';
            this.reschedule.slots = [];
            this.reschedule.loaded = false;

            try {
                const payload = await getAvailability(
                    serviceIds,
                    appointment.barber_id,
                    this.reschedule.date,
                );

                if (request !== rescheduleRequest) {
                    return;
                }

                this.reschedule.slots = Array.isArray(payload?.data?.slots) ? payload.data.slots : [];
                this.reschedule.loaded = true;
            } catch (error) {
                if (request !== rescheduleRequest) {
                    return;
                }

                if (error?.status === 401 || error?.status === 403) {
                    this.handleUnauthorized();

                    return;
                }

                this.reschedule.error = friendlyError(error);
                this.reschedule.loaded = true;
            } finally {
                if (request === rescheduleRequest) {
                    this.reschedule.loading = false;
                }
            }
        },

        slotTime(slot) {
            return formatTime(slot.start, this.config.timezone);
        },

        async confirmReschedule(appointment, slot) {
            if (this.reschedule.busy) {
                return;
            }

            if (!this.session?.token) {
                this.handleUnauthorized();

                return;
            }

            this.reschedule.busy = true;
            this.reschedule.error = '';

            try {
                const payload = await rescheduleAppointment(appointment.id, this.session.token, slot.start);

                this.replaceAppointment(payload?.data);
                this.successMessage = 'Tu cita fue reprogramada.';
                this.reschedule.appointmentId = null;
            } catch (error) {
                if (error?.status === 401 || error?.status === 403) {
                    this.handleUnauthorized();

                    return;
                }

                const message = friendlyError(error);

                if (SLOT_CONFLICT_CODES.has(error?.code)) {
                    await this.loadRescheduleSlots(appointment);
                    this.reschedule.error = message;
                } else {
                    this.reschedule.error = message;
                }
            } finally {
                this.reschedule.busy = false;
            }
        },

        closeReschedule() {
            rescheduleRequest++;
            this.reschedule.appointmentId = null;
            this.reschedule.error = '';
            this.reschedule.slots = [];
            this.reschedule.loaded = false;
        },

        openCancel(appointment) {
            this.reschedule.appointmentId = null;
            this.successMessage = '';
            this.cancel = {
                appointmentId: appointment.id,
                reason: '',
                busy: false,
                error: '',
            };
        },

        async confirmCancel(appointment) {
            if (this.cancel.busy) {
                return;
            }

            if (!this.session?.token) {
                this.handleUnauthorized();

                return;
            }

            this.cancel.busy = true;
            this.cancel.error = '';

            try {
                const payload = await cancelAppointment(
                    appointment.id,
                    this.session.token,
                    this.cancel.reason.trim(),
                );

                this.replaceAppointment(payload?.data);
                this.successMessage = 'Tu cita fue cancelada.';
                this.cancel.appointmentId = null;
                this.cancel.reason = '';
            } catch (error) {
                if (error?.status === 401 || error?.status === 403) {
                    this.handleUnauthorized();

                    return;
                }

                this.cancel.error = friendlyError(error);
            } finally {
                this.cancel.busy = false;
            }
        },

        closeCancel() {
            this.cancel.appointmentId = null;
            this.cancel.reason = '';
            this.cancel.error = '';
        },
    };
}
