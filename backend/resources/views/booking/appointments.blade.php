@extends('booking.layout')

@section('title', 'Mi cita')

@section('content')
<div x-data="myAppointmentsApp">
    <div class="hero">
        <p class="eyebrow">Tu agenda</p>
        <h1>Mi cita</h1>
        <p>Consulta, reprograma o cancela tus próximas citas en {{ $context['business_name'] }}.</p>
    </div>

    <noscript>
        <div class="alert alert-info" role="status">
            <strong>Activa JavaScript</strong>
            Necesitas habilitar JavaScript en tu navegador para consultar y gestionar tus citas.
        </div>
    </noscript>

    {{-- Verificación por teléfono (solo si no hay dispositivo recordado) --}}
    <section class="card" x-show="!session" x-cloak aria-labelledby="auth-title">
        <h2 id="auth-title">Verifica tu teléfono</h2>
        <p class="card-subtitle">Te enviaremos un código de 6 dígitos para ver tus citas.</p>

        <div class="alert alert-error" x-show="authError" role="alert" x-text="authError" data-testid="auth-error"></div>

        <form @submit.prevent="sendAuthOtp()" novalidate x-show="!auth.requested">
            <label class="field" for="auth-name">
                <span>Nombre completo</span>
                <input id="auth-name" type="text" name="name" x-model="auth.name" autocomplete="name" maxlength="100" required :aria-invalid="authFieldErrors.name ? 'true' : 'false'" data-testid="auth-name">
                <p class="field-error" x-show="authFieldErrors.name" x-text="authFieldErrors.name" role="alert"></p>
            </label>

            <label class="field" for="auth-phone">
                <span>Celular</span>
                <input id="auth-phone" type="tel" name="phone" x-model="auth.phone" autocomplete="tel" inputmode="tel" maxlength="20" placeholder="3001234567" required :aria-invalid="authFieldErrors.phone ? 'true' : 'false'" data-testid="auth-phone">
                <p class="field-error" x-show="authFieldErrors.phone" x-text="authFieldErrors.phone" role="alert"></p>
            </label>

            <label class="check" for="auth-consent">
                <input id="auth-consent" type="checkbox" x-model="auth.consent" required data-testid="auth-consent">
                <span>Autorizo el tratamiento de mis datos personales (Ley 1581 de 2012) para gestionar mis citas.</span>
            </label>
            <p class="field-error" x-show="authFieldErrors.consent" x-text="authFieldErrors.consent" role="alert"></p>

            <label class="check" for="auth-whatsapp">
                <input id="auth-whatsapp" type="checkbox" x-model="auth.whatsapp_opt_in">
                <span>Quiero recibir recordatorios y promociones por WhatsApp (opcional).</span>
            </label>

            <div class="actions">
                <button type="submit" class="btn btn-primary" :disabled="auth.sending" data-testid="auth-send-otp">
                    <span x-text="auth.sending ? 'Enviando código…' : 'Enviar código'"></span>
                </button>
            </div>
        </form>

        <div x-show="auth.requested" x-cloak>
            <div class="alert alert-info" x-show="auth.debugCode" data-testid="auth-debug">
                Código de prueba: <strong x-text="auth.debugCode"></strong>
            </div>

            <label class="field" for="auth-code">
                <span>Código de verificación</span>
                <input id="auth-code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="6" pattern="[0-9]{6}" x-model="auth.code" @keydown.enter.prevent="verifyAuthOtp()" data-testid="auth-code">
                <p class="field-hint" x-show="otpExpiresLabel()">El código vence a las <span x-text="otpExpiresLabel()"></span>.</p>
            </label>

            <div class="actions">
                <button type="button" class="btn btn-primary" @click="verifyAuthOtp()" :disabled="auth.verifying" data-testid="auth-verify-otp">
                    <span x-text="auth.verifying ? 'Verificando…' : 'Verificar'"></span>
                </button>
                <button type="button" class="btn btn-ghost" @click="resendAuthOtp()" :disabled="auth.sending">
                    <span x-text="auth.sending ? 'Enviando…' : 'Reenviar código'"></span>
                </button>
            </div>
            <button type="button" class="btn-link" @click="editAuthPhone()">Cambiar mi teléfono</button>
        </div>
    </section>

    {{-- Citas del dispositivo recordado --}}
    <div x-show="session" x-cloak>
        <div class="actions between" style="margin-top:0;margin-bottom:14px">
            <span class="muted small" x-show="session?.customer?.name" x-text="'Hola, ' + (session?.customer?.name ?? '')"></span>
            <span style="display:flex;gap:8px;flex-wrap:wrap">
                <a class="btn btn-primary" href="{{ route('booking.show') }}" data-testid="new-booking">Reservar cita</a>
                <button type="button" class="btn btn-ghost" @click="logout()" data-testid="logout">Cerrar sesión</button>
            </span>
        </div>

        <div class="alert alert-success" x-show="successMessage" role="status" x-text="successMessage" data-testid="appointments-success"></div>
        <div class="alert alert-error" x-show="errorMessage" role="alert" x-text="errorMessage" data-testid="appointments-error"></div>

        <section class="card" aria-labelledby="appointments-title">
            <h2 id="appointments-title">Tus citas</h2>
            <p class="card-subtitle">Próximas y pasadas.</p>

            <p class="muted" x-show="loading" role="status" data-testid="appointments-loading">Cargando tus citas…</p>

            <div class="empty" x-show="!loading && appointments.length === 0" data-testid="appointments-empty">
                <p>No tienes citas registradas todavía.</p>
                <a class="btn btn-primary" href="{{ route('booking.show') }}">Reservar mi primera cita</a>
            </div>

            <div x-show="!loading && appointments.length > 0">
                <template x-for="appointment in appointments" :key="appointment.id">
                    <article class="appointment" :data-testid="`appointment-${appointment.id}`">
                        <div class="appointment-head">
                            <div>
                                <h3 x-text="dateTimeLabel(appointment)"></h3>
                                <p class="small muted" style="margin:2px 0 0">Ref. <strong x-text="appointment.booking_reference"></strong></p>
                            </div>
                            <span class="pill" :class="`status-${appointment.status}`" x-text="statusLabel(appointment.status)"></span>
                        </div>

                        <ul class="appointment-meta">
                            <li><strong>Servicios:</strong> <span x-text="servicesLabel(appointment)"></span></li>
                            <li><strong>Barbero:</strong> <span x-text="barberName(appointment.barber_id)"></span></li>
                            <li><strong>Total:</strong> <span x-text="formatMoney(appointment.total_price, config.currency)"></span></li>
                        </ul>

                        <div class="actions" x-show="canModify(appointment)">
                            <button type="button" class="btn btn-ghost" @click="openReschedule(appointment)" :data-testid="`reschedule-${appointment.id}`">Reprogramar</button>
                            <button type="button" class="btn btn-danger" @click="openCancel(appointment)" :data-testid="`cancel-${appointment.id}`">Cancelar cita</button>
                        </div>

                        <div class="inline-panel" x-show="reschedule.appointmentId === appointment.id" x-cloak :data-testid="`reschedule-panel-${appointment.id}`">
                            <h4 class="field-label" style="margin-top:0">Reprogramar cita</h4>
                            <label class="field">
                                <span>Nueva fecha</span>
                                <input type="date" x-model="reschedule.date" :min="config.today" :max="config.max_date" @change="loadRescheduleSlots(appointment)" :data-testid="`reschedule-date-${appointment.id}`">
                            </label>

                            <p class="muted small" x-show="reschedule.loading" role="status">Buscando horarios…</p>
                            <p class="field-error" x-show="reschedule.error" role="alert" x-text="reschedule.error"></p>

                            <div class="slots" x-show="reschedule.loaded && reschedule.slots.length > 0">
                                <template x-for="(slot, index) in reschedule.slots" :key="slot.start">
                                    <button type="button" class="slot" @click="confirmReschedule(appointment, slot)" :disabled="reschedule.busy" :data-testid="`reschedule-slot-${appointment.id}-${index}`">
                                        <span x-text="slotTime(slot)"></span>
                                    </button>
                                </template>
                            </div>
                            <p class="muted small" x-show="reschedule.loaded && reschedule.slots.length === 0 && !reschedule.error">No hay horarios disponibles para esa fecha.</p>

                            <div class="actions">
                                <button type="button" class="btn btn-ghost" @click="loadRescheduleSlots(appointment)" :disabled="reschedule.loading">Ver horarios</button>
                                <button type="button" class="btn btn-ghost" @click="closeReschedule()">Cerrar</button>
                            </div>
                        </div>

                        <div class="inline-panel" x-show="cancel.appointmentId === appointment.id" x-cloak :data-testid="`cancel-panel-${appointment.id}`">
                            <h4 class="field-label" style="margin-top:0">Cancelar cita</h4>
                            <p class="small muted">La franja se liberará para otros clientes.</p>
                            <label class="field">
                                <span>Motivo (opcional)</span>
                                <textarea x-model="cancel.reason" maxlength="255" :data-testid="`cancel-reason-${appointment.id}`"></textarea>
                            </label>
                            <p class="field-error" x-show="cancel.error" role="alert" x-text="cancel.error"></p>
                            <div class="actions">
                                <button type="button" class="btn btn-danger" @click="confirmCancel(appointment)" :disabled="cancel.busy" :data-testid="`confirm-cancel-${appointment.id}`">
                                    <span x-text="cancel.busy ? 'Cancelando…' : 'Confirmar cancelación'"></span>
                                </button>
                                <button type="button" class="btn btn-ghost" @click="closeCancel()">Volver</button>
                            </div>
                        </div>
                    </article>
                </template>
            </div>
        </section>
    </div>
</div>
@endsection
