<?php

declare(strict_types=1);

use App\Application\Booking\AppointmentRecord;
use App\Domain\Scheduling\AppointmentSource;
use App\Domain\Scheduling\AppointmentStatus;
use App\Domain\Shared\TenantId;
use App\Infrastructure\Realtime\Broadcasts\AppointmentConfirmed;
use App\Infrastructure\Realtime\RealtimeBroadcaster;
use Illuminate\Support\Facades\Log;

/**
 * Degradación segura cuando Reverb/Redis no responden (RNF-15, T-208).
 *
 * Un fallo del broadcast nunca revierte ni bloquea la operación de negocio:
 * la cita queda confirmada en base de datos, el lock de MySQL sigue
 * protegiendo la franja y el cliente puede resincronizarse por snapshot.
 */
it('confirma la cita y la persiste aunque el broadcast falle', function (): void {
    $log = Log::spy();

    freezeClock();
    $recorder = useRecordingBroadcasts(fail: true);

    $tenant = createBookingTenant('realtime-degradado.fadespace.test');
    $barber = createBookingBarber($tenant, [
        'name' => 'Barbero Degradado',
        'phone' => '+573000000981',
    ]);
    $service = createBookingService($tenant);
    scheduleBarber($tenant, $barber, 1, '09:00', '12:00');

    [, $token] = createCustomerToken($tenant, [
        'name' => 'Cliente Degradado',
        'phone' => '+573006660981',
        'opt_in_at' => now(),
    ]);

    $response = $this->withTenantHost($tenant->domain)
        ->withToken($token)
        ->withHeaders(['Idempotency-Key' => 'realtime-resilience-1'])
        ->postJson('/api/v1/public/appointments', [
            'barber_id' => $barber->id,
            'service_ids' => [$service->id],
            'start' => '2026-12-07T09:00:00-05:00',
        ])
        ->assertCreated()
        ->assertJsonPath('data.status', 'confirmed');

    $appointmentId = (int) $response->json('data.id');

    $this->assertDatabaseHas('appointments', [
        'id' => $appointmentId,
        'tenant_id' => $tenant->id,
        'status' => 'confirmed',
    ]);
    $this->assertDatabaseHas('audit_logs', [
        'tenant_id' => $tenant->id,
        'action' => 'appointment.confirmed',
        'entity_id' => (string) $appointmentId,
    ]);

    expect($recorder->recorded)->toBe([]);

    $log->shouldHaveReceived('warning')->withArgs(
        static function (string $message, array $context): bool {
            return $message === 'realtime.broadcast_failed'
                && ($context['event'] ?? null) === AppointmentConfirmed::class
                && ($context['exception'] ?? null) === RuntimeException::class;
        },
    )->once();

    // La franja sigue protegida: un segundo intento no puede reservarla.
    $this->withTenantHost($tenant->domain)
        ->withToken($token)
        ->withHeaders(['Idempotency-Key' => 'realtime-resilience-second'])
        ->postJson('/api/v1/public/appointments', [
            'barber_id' => $barber->id,
            'service_ids' => [$service->id],
            'start' => '2026-12-07T09:00:00-05:00',
        ])
        ->assertStatus(409)
        ->assertJsonPath('code', 'SLOT_TAKEN');

    $this->assertDatabaseCount('appointments', 1);

    // El snapshot de fila sigue disponible para el sondeo de respaldo (15 s).
    $this->withTenantHost($tenant->domain)
        ->withToken($token)
        ->getJson('/api/v1/realtime/snapshots/queue?date=2026-12-07')
        ->assertOk()
        ->assertJsonCount(1, 'data.entries')
        ->assertJsonPath('data.entries.0.appointment_id', $appointmentId);
});

it('el broadcaster devuelve falso y registra el fallo sin relanzar la excepción', function (): void {
    $log = Log::spy();

    $recorder = useRecordingBroadcasts(fail: true);
    $tenant = createTenant(['domain' => 'realtime-broadcaster.fadespace.test']);

    $record = new AppointmentRecord(
        id: 10,
        tenantId: TenantId::fromString($tenant->id),
        bookingReference: 'ABCD1234',
        barberId: 20,
        customerId: 30,
        status: AppointmentStatus::Confirmed,
        scheduledDate: '2026-12-07',
        start: new DateTimeImmutable('2026-12-07T14:00:00+00:00'),
        end: new DateTimeImmutable('2026-12-07T14:30:00+00:00'),
        bufferMinutes: 0,
        totalPrice: '25000.00',
        source: AppointmentSource::Web,
        isWalkIn: false,
        cancelledAt: null,
        cancelledBy: null,
        cancelReason: null,
        customerName: 'Cliente Prueba',
    );

    $broadcaster = app(RealtimeBroadcaster::class);

    $result = $broadcaster->send(new AppointmentConfirmed($record));

    expect($result)->toBeFalse()
        ->and($recorder->recorded)->toBe([]);

    $log->shouldHaveReceived('warning')->once();

    $recorder->fail = false;

    expect($broadcaster->send(new AppointmentConfirmed($record)))->toBeTrue()
        ->and($recorder->recorded)->toHaveCount(1);
});
