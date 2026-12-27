@extends('booking.layout')

@section('title', 'Reservar cita')

@section('content')
<div x-data="bookingApp">
    <div class="hero">
        <p class="eyebrow">Agenda en línea</p>
        <h1>Reserva tu cita en {{ $context['business_name'] }}</h1>
        <p>Elige tus servicios, barbero y horario. Confirmamos al instante.</p>
    </div>

    <noscript>
        <div class="alert alert-info" role="status">
            <strong>Activa JavaScript</strong>
            Necesitas habilitar JavaScript en tu navegador para completar la reserva en línea.
        </div>
    </noscript>

    <ol class="steps" aria-label="Pasos de la reserva">
        <li :aria-current="step === 1 ? 'step' : null" :class="{ 'is-done': step > 1 }"><span>1</span>Servicios</li>
        <li :aria-current="step === 2 ? 'step' : null" :class="{ 'is-done': step > 2 }"><span>2</span>Barbero</li>
        <li :aria-current="step === 3 ? 'step' : null" :class="{ 'is-done': step > 3 }"><span>3</span>Horario</li>
        <li :aria-current="step === 4 ? 'step' : null" :class="{ 'is-done': step > 4 }"><span>4</span>Datos</li>
        <li :aria-current="step === 5 ? 'step' : null" :class="{ 'is-done': step > 5 }"><span>5</span>Código</li>
        <li :aria-current="step === 6 ? 'step' : null" :class="{ 'is-done': step > 6 }"><span>6</span>Listo</li>
    </ol>

    {{-- Paso 1: servicios --}}
    <section class="card" x-show="step === 1" aria-labelledby="step-services-title">
        <h2 id="step-services-title">¿Qué servicio necesitas?</h2>
        <p class="card-subtitle">Puedes elegir uno o varios servicios.</p>

        <div class="options" role="group" aria-label="Servicios disponibles">
            @forelse ($context['services'] as $service)
                <button
                    type="button"
                    class="option"
                    data-testid="service-{{ $service['id'] }}"
                    :class="{ 'is-selected': isServiceSelected({{ $service['id'] }}) }"
                    :aria-pressed="isServiceSelected({{ $service['id'] }}) ? 'true' : 'false'"
                    @click="toggleService({{ $service['id'] }})"
                >
                    <span>
                        <span class="option-title">{{ $service['name'] }}</span>
                        <span class="option-meta">{{ $service['duration_minutes'] }} min · {{ $service['price_label'] }}</span>
                    </span>
                    <span class="option-side" aria-hidden="true"><span class="option-check">✓</span></span>
                </button>
            @empty
                <p class="muted">Esta barbería aún no tiene servicios disponibles en línea.</p>
            @endforelse
        </div>

        <p class="field-error" x-show="fieldErrors.services" x-text="fieldErrors.services" role="alert"></p>

        <div class="summary" x-show="selectedServices.length > 0" x-cloak>
            <div class="summary-row"><span>Servicios seleccionados</span><span x-text="selectedServices.length"></span></div>
            <div class="summary-row total"><span>Total</span><span x-text="formatMoney(selectedTotal, config.currency)"></span></div>
        </div>

        <div class="actions">
            <button type="button" class="btn btn-primary" @click="continueToBarber()" :disabled="services.length === 0" data-testid="continue-services">Continuar</button>
        </div>
    </section>

    {{-- Paso 2: barbero --}}
    <section class="card" x-show="step === 2" style="display: none" aria-labelledby="step-barber-title">
        <h2 id="step-barber-title">¿Con quién quieres tu cita?</h2>
        <p class="card-subtitle">Elige un barbero o deja que asignemos al primero disponible.</p>

        <div class="options" role="group" aria-label="Barberos disponibles">
            <button
                type="button"
                class="option"
                data-testid="barber-auto"
                :class="{ 'is-selected': isBarberSelected(null) }"
                :aria-pressed="isBarberSelected(null) ? 'true' : 'false'"
                @click="chooseBarber(null)"
            >
                <span>
                    <span class="option-title">Primer disponible</span>
                    <span class="option-meta">Te asignamos el barbero con disponibilidad a la hora que elijas.</span>
                </span>
                <span class="option-side" aria-hidden="true"><span class="option-check">✓</span></span>
            </button>
            @foreach ($context['barbers'] as $barber)
                <button
                    type="button"
                    class="option"
                    data-testid="barber-{{ $barber['id'] }}"
                    :class="{ 'is-selected': isBarberSelected({{ $barber['id'] }}) }"
                    :aria-pressed="isBarberSelected({{ $barber['id'] }}) ? 'true' : 'false'"
                    @click="chooseBarber({{ $barber['id'] }})"
                >
                    <span>
                        <span class="option-title">{{ $barber['name'] }}</span>
                    </span>
                    <span class="option-side" aria-hidden="true"><span class="option-check">✓</span></span>
                </button>
            @endforeach
        </div>

        <div class="actions between">
            <button type="button" class="btn btn-ghost" @click="previousStep()">Volver</button>
            <button type="button" class="btn btn-primary" @click="continueToSchedule()" data-testid="continue-barber">Ver horarios</button>
        </div>
    </section>

    {{-- Paso 3: fecha y franja --}}
    <section class="card" x-show="step === 3" style="display: none" aria-labelledby="step-schedule-title">
        <h2 id="step-schedule-title">Elige fecha y hora</h2>
        <p class="card-subtitle" x-text="selectedServices.map((service) => service.name).join(', ') + ' · ' + formatMoney(selectedTotal, config.currency)"></p>

        <label class="field" for="booking-date">
            <span>Fecha</span>
            <input
                id="booking-date"
                type="date"
                x-model="date"
                :min="config.today"
                :max="config.max_date"
                @change="availabilityLoaded = false; slots = []"
                data-testid="booking-date"
            >
        </label>

        <div class="actions" style="margin-top:0">
            <button type="button" class="btn btn-ghost" @click="loadAvailability()" :disabled="availabilityLoading" data-testid="load-slots">
                <span x-text="availabilityLoading ? 'Buscando horarios…' : 'Ver horarios'"></span>
            </button>
        </div>

        <p class="field-error" x-show="availabilityError" x-text="availabilityError" role="alert"></p>
        <p class="muted small" x-show="availabilityLoading" role="status">Buscando horarios disponibles…</p>

        <template x-if="availabilityLoaded && !availabilityLoading">
            <div>
                <div class="slots" x-show="slots.length > 0" role="group" aria-label="Franjas disponibles">
                    <template x-for="(slot, index) in slots" :key="slot.start">
                        <button
                            type="button"
                            class="slot"
                            :data-testid="`slot-${index}`"
                            @click="chooseSlot(slot)"
                            :disabled="submitting"
                            :aria-label="`Elegir ${slotTime(slot)} ${slotBarberHint(slot)}`"
                        >
                            <span x-text="slotTime(slot)"></span>
                            <small x-text="slotBarberHint(slot)"></small>
                        </button>
                    </template>
                </div>
                <p class="muted" x-show="slots.length === 0" data-testid="no-slots">No hay horarios disponibles para esta fecha. Prueba con otro día.</p>
            </div>
        </template>

        <p class="field-hint">Barbero: <strong x-text="barberName(selectedBarberId)"></strong></p>

        <div class="actions between">
            <button type="button" class="btn btn-ghost" @click="previousStep()">Volver</button>
        </div>
    </section>

    {{-- Paso 4: datos --}}
    <section class="card" x-show="step === 4" style="display: none" aria-labelledby="step-data-title">
        <h2 id="step-data-title">Tus datos</h2>
        <p class="card-subtitle">Revisa tu reserva y déjanos tus datos de contacto.</p>

        <div class="countdown" x-show="hold && !holdExpired" :class="{ 'is-low': holdSeconds <= 30 }" role="timer" aria-label="Tiempo restante de la reserva temporal">
            <span>Franja reservada por <strong x-text="formatCountdown(holdSeconds)"></strong></span>
            <span class="small">Se libera al terminar</span>
        </div>

        <div class="alert alert-error" x-show="errorMessage" role="alert" x-text="errorMessage" data-testid="booking-error"></div>

        <div class="summary" x-show="hold">
            <div class="summary-row"><span>Servicios</span><span x-text="selectedServices.map((service) => service.name).join(', ')"></span></div>
            <div class="summary-row"><span>Barbero</span><span x-text="holdBarberName()"></span></div>
            <div class="summary-row"><span>Fecha y hora</span><span x-text="selectedDateTimeLabel()"></span></div>
            <div class="summary-row total"><span>Total</span><span x-text="formatMoney(selectedTotal, config.currency)"></span></div>
        </div>

        <div class="alert alert-info" x-show="canUseRemembered" x-cloak>
            Ya reservaste desde este dispositivo. Confirmaremos tu cita sin pedir código.
        </div>

        <div class="actions" x-show="!hold || holdExpired" style="display: none">
            <button type="button" class="btn btn-primary" @click="goBackToSchedule()" data-testid="choose-other-slot">Elegir otra franja</button>
        </div>

        <form @submit.prevent="handleDataSubmit()" novalidate x-show="hold && !holdExpired">
            <label class="field" for="customer-name">
                <span>Nombre completo</span>
                <input id="customer-name" type="text" name="name" x-model="form.name" autocomplete="name" maxlength="100" required :aria-invalid="fieldErrors.name ? 'true' : 'false'" aria-describedby="customer-name-error" data-testid="customer-name">
                <p class="field-error" id="customer-name-error" x-show="fieldErrors.name" x-text="fieldErrors.name" role="alert"></p>
            </label>

            <label class="field" for="customer-phone">
                <span>Celular</span>
                <input id="customer-phone" type="tel" name="phone" x-model="form.phone" autocomplete="tel" inputmode="tel" maxlength="20" placeholder="3001234567" required :aria-invalid="fieldErrors.phone ? 'true' : 'false'" aria-describedby="customer-phone-error" data-testid="customer-phone">
                <p class="field-error" id="customer-phone-error" x-show="fieldErrors.phone" x-text="fieldErrors.phone" role="alert"></p>
            </label>

            <label class="check" for="customer-consent">
                <input id="customer-consent" type="checkbox" x-model="form.consent" required data-testid="customer-consent">
                <span>Autorizo el tratamiento de mis datos personales (Ley 1581 de 2012) para gestionar mi cita.</span>
            </label>
            <p class="field-error" x-show="fieldErrors.consent" x-text="fieldErrors.consent" role="alert"></p>

            <label class="check" for="customer-whatsapp">
                <input id="customer-whatsapp" type="checkbox" x-model="form.whatsapp_opt_in" data-testid="customer-whatsapp">
                <span>Quiero recibir recordatorios y promociones por WhatsApp (opcional).</span>
            </label>

            <div class="actions between">
                <button type="button" class="btn btn-ghost" @click="goBackToSchedule()">Cambiar horario</button>
                <button type="submit" class="btn btn-primary" :disabled="confirming || otp.sending" data-testid="confirm-data">
                    <span x-text="confirming ? 'Confirmando…' : (otp.sending ? 'Enviando código…' : (canUseRemembered ? 'Confirmar cita' : 'Continuar con código'))"></span>
                </button>
            </div>
        </form>
    </section>

    {{-- Paso 5: OTP --}}
    <section class="card" x-show="step === 5" style="display: none" aria-labelledby="step-otp-title">
        <h2 id="step-otp-title">Confirma tu teléfono</h2>
        <p class="card-subtitle">Enviamos un código de 6 dígitos a <strong x-text="form.phone"></strong>.</p>

        <div class="alert alert-info" x-show="otp.debugCode" x-cloak data-testid="otp-debug">
            Código de prueba: <strong x-text="otp.debugCode"></strong>
        </div>

        <div class="alert alert-error" x-show="errorMessage" role="alert" x-text="errorMessage" data-testid="otp-error"></div>

        <label class="field" for="otp-code">
            <span>Código de verificación</span>
            <input id="otp-code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="6" pattern="[0-9]{6}" x-model="otp.code" @keydown.enter.prevent="verifyOtpAndBook()" data-testid="otp-input">
            <p class="field-hint" x-show="otpExpiresLabel()">El código vence a las <span x-text="otpExpiresLabel()"></span>.</p>
        </label>

        <div class="actions">
            <button type="button" class="btn btn-primary" @click="verifyOtpAndBook()" :disabled="otp.verifying || confirming" data-testid="verify-otp">
                <span x-text="otp.verifying || confirming ? 'Verificando…' : 'Verificar y reservar'"></span>
            </button>
            <button type="button" class="btn btn-ghost" @click="resendOtp()" :disabled="otp.sending">
                <span x-text="otp.sending ? 'Enviando…' : 'Reenviar código'"></span>
            </button>
        </div>

        <button type="button" class="btn-link" @click="editData()">Cambiar mis datos</button>
    </section>

    {{-- Paso 6: confirmación --}}
    <section class="card" x-show="step === 6" style="display: none" aria-labelledby="step-confirm-title" data-testid="booking-confirmation">
        <div class="alert alert-success" role="status">
            <strong>¡Cita confirmada!</strong>
            Te esperamos en {{ $context['business_name'] }}.
        </div>
        <h2 id="step-confirm-title">Tu cita está reservada</h2>
        <p class="card-subtitle">Guarda tu referencia:</p>
        <p class="reference" data-testid="booking-reference" x-text="confirmation?.booking_reference"></p>

        <div class="summary">
            <div class="summary-row"><span>Fecha y hora</span><span x-text="confirmationDateTime()"></span></div>
            <div class="summary-row"><span>Barbero</span><span x-text="confirmationBarberName"></span></div>
            <div class="summary-row"><span>Servicios</span><span x-text="confirmationServicesLabel()"></span></div>
            <div class="summary-row total"><span>Total</span><span x-text="confirmation ? formatMoney(confirmation.total_price, config.currency) : ''"></span></div>
        </div>

        <div class="actions">
            <a class="btn btn-primary" href="{{ route('booking.appointments') }}" data-testid="go-my-appointment">Ver mi cita</a>
            <button type="button" class="btn btn-ghost" @click="bookAnother()" data-testid="book-another">Reservar otra cita</button>
        </div>
    </section>
</div>
@endsection
