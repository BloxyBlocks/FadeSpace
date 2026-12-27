<?php

declare(strict_types=1);

use App\Application\Billing\Events\TransactionRegistered as TransactionRegisteredEvent;
use App\Application\Queue\Events\QueueUpdated as QueueUpdatedEvent;
use App\Application\Queue\Events\WalkInQueued as WalkInQueuedEvent;
use App\Domain\Scheduling\AppointmentStatus;
use App\Domain\Shared\TenantId;
use App\Infrastructure\Persistence\Eloquent\Models\Appointment;
use App\Infrastructure\Persistence\Eloquent\Models\Customer;
use App\Infrastructure\Realtime\Broadcasts\AppointmentCancelled as AppointmentCancelledBroadcast;
use App\Infrastructure\Realtime\Broadcasts\AppointmentConfirmed as AppointmentConfirmedBroadcast;
use App\Infrastructure\Realtime\Broadcasts\AppointmentRescheduled as AppointmentRescheduledBroadcast;
use App\Infrastructure\Realtime\Broadcasts\AppointmentStatusChanged as AppointmentStatusChangedBroadcast;
use App\Infrastructure\Realtime\Broadcasts\ChairBlocked as ChairBlockedBroadcast;
use App\Infrastructure\Realtime\Broadcasts\QueueUpdated as QueueUpdatedBroadcast;
use App\Infrastructure\Realtime\Broadcasts\TransactionRegistered as TransactionRegisteredBroadcast;
use App\Infrastructure\Realtime\Broadcasts\WalkInQueued as WalkInQueuedBroadcast;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Tests\Support\RecordingBroadcaster;

/**
 * Entrega de broadcasts versionados desde eventos de dominio (T-203, T-206).
 */
beforeEach(function (): void {
    $this->recorder = useRecordingBroadcasts();
    $this->clock = freezeClock();

    $this->tenant = createBookingTenant('realtime-eventos.fadespace.test');

    $this->admin = createTenantUser($this->tenant, [
        'name' => 'Admin Eventos',
        'phone' => '+573000000901',
        'email' => 'admin@realtime-eventos.test',
        'role' => 'admin',
        'commission_type' => null,
        'commission_rate' => null,
    ]);

    $this->barber = createBookingBarber($this->tenant, [
        'name' => 'Barbero Eventos',
        'phone' => '+573000000902',
    ]);

    $this->service = createBookingService($this->tenant);
    scheduleBarber($this->tenant, $this->barber, 1, '09:00', '12:00');
    config(['booking.otp.debug' => true]);

    $this->adminToken = $this->loginAsStaff($this->tenant->domain, '+573000000901');

    $this->makeAppointment = function (Customer $customer, array $overrides = []): Appointment {
        setTenantContext($this->tenant);

        return Appointment::factory()->create(array_merge([
            'barber_id' => $this->barber->id,
            'customer_id' => $customer->id,
            'status' => AppointmentStatus::Confirmed->value,
            'scheduled_date' => '2026-12-07',
            'scheduled_start' => '2026-12-07 14:00:00',
            'scheduled_end' => '2026-12-07 14:30:00',
            'total_price' => '25000.00',
        ], $overrides));
    };

    $this->customerLogin = function (string $phone = '+573006660901', string $name = 'Juan Pérez'): string {
        $code = (string) $this->withTenantHost($this->tenant->domain)
            ->postJson('/api/v1/public/otp/request', [
                'name' => $name,
                'phone' => $phone,
                'consent' => true,
            ])
            ->assertStatus(202)
            ->json('data.debug_code');

        return (string) $this->withTenantHost($this->tenant->domain)
            ->postJson('/api/v1/public/otp/verify', [
                'phone' => $phone,
                'code' => $code,
                'device_name' => 'phpunit',
            ])
            ->assertCreated()
            ->json('access_token');
    };
});

/**
 * @return array{event: string, channels: list<string>, payload: array<string, mixed>}
 */
function onlyBroadcast(RecordingBroadcaster $recorder): array
{
    expect($recorder->recorded)->toHaveCount(1);

    return $recorder->recorded[0];
}

it('emite AppointmentConfirmed con sobre versionado y datos minimizados al confirmar', function (): void {
    $hold = $this->withTenantHost($this->tenant->domain)->postJson('/api/v1/public/holds', [
        'service_ids' => [$this->service->id],
        'barber_id' => $this->barber->id,
        'start' => '2026-12-07T09:00:00-05:00',
        'session_id' => str_repeat('a', 32),
    ])->assertCreated();

    $token = ($this->customerLogin)('+573006660902', 'Juan Pérez');

    $response = $this->withTenantHost($this->tenant->domain)
        ->withToken($token)
        ->withHeaders(['Idempotency-Key' => 'realtime-confirm-1'])
        ->postJson('/api/v1/public/appointments', [
            'barber_id' => $this->barber->id,
            'service_ids' => [$this->service->id],
            'start' => '2026-12-07T09:00:00-05:00',
            'hold_id' => $hold->json('data.id'),
        ])
        ->assertCreated();

    $delivery = onlyBroadcast($this->recorder);
    $payload = $delivery['payload'];

    expect($delivery['event'])->toBe('AppointmentConfirmed')
        ->and($delivery['channels'])->toBe([
            'private-tenant.'.$this->tenant->id.'.admin',
            'private-tenant.'.$this->tenant->id.'.barber.'.$this->barber->id,
        ])
        ->and($payload['version'])->toBe(1)
        ->and($payload['tenant_id'])->toBe($this->tenant->id)
        ->and($payload['emitted_at'])->toMatch('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{3}Z$/')
        ->and($payload['data']['appointment_id'])->toBe($response->json('data.id'))
        ->and($payload['data']['status'])->toBe('confirmed')
        ->and($payload['data']['barber_id'])->toBe($this->barber->id)
        ->and($payload['data']['scheduled_date'])->toBe('2026-12-07')
        ->and($payload['data']['start'])->toBe('2026-12-07T14:00:00.000Z')
        ->and($payload['data']['end'])->toBe('2026-12-07T14:30:00.000Z')
        ->and($payload['data']['total_price'])->toBe('25000.00')
        ->and($payload['data']['is_walk_in'])->toBeFalse()
        ->and($payload['data']['customer_display_name'])->toBe('Juan P.')
        ->and($payload['data']['service_names'])->toBe(['Corte clásico']);

    expect($payload['data'])->not->toHaveKey('customer_phone')
        ->and($payload['data'])->not->toHaveKey('customer_name')
        ->and($payload['data'])->not->toHaveKey('customer_id')
        ->and((string) json_encode($payload))->not->toContain('+573006660902');
});

it('emite AppointmentCancelled al cancelar y nunca expone el teléfono', function (): void {
    [$customer, $token] = createCustomerToken($this->tenant, [
        'name' => 'Ana Gómez',
        'phone' => '+573006660903',
        'opt_in_at' => now(),
    ]);
    $appointment = ($this->makeAppointment)($customer);

    $this->withTenantHost($this->tenant->domain)
        ->withToken($token)
        ->postJson('/api/v1/public/customer/appointments/'.$appointment->id.'/cancel', [
            'reason' => 'Imprevisto familiar',
        ])
        ->assertOk();

    $delivery = onlyBroadcast($this->recorder);
    $payload = $delivery['payload'];

    expect($delivery['event'])->toBe('AppointmentCancelled')
        ->and($delivery['channels'])->toBe([
            'private-tenant.'.$this->tenant->id.'.admin',
            'private-tenant.'.$this->tenant->id.'.barber.'.$this->barber->id,
        ])
        ->and($payload['data']['status'])->toBe('cancelled')
        ->and($payload['data']['cancelled_by'])->toBe('customer')
        ->and($payload['data']['cancel_reason'])->toBe('Imprevisto familiar')
        ->and($payload['data']['customer_display_name'])->toBe('Ana G.')
        ->and((string) json_encode($payload))->not->toContain('+573006660903');

    $this->withTenantHost($this->tenant->domain)
        ->withToken($token)
        ->postJson('/api/v1/public/customer/appointments/'.$appointment->id.'/cancel')
        ->assertStatus(409);

    expect($this->recorder->recorded)->toHaveCount(1);
});

it('emite AppointmentRescheduled al reprogramar una cita', function (): void {
    [$customer, $token] = createCustomerToken($this->tenant, [
        'name' => 'Ana Gómez',
        'phone' => '+573006660904',
        'opt_in_at' => now(),
    ]);
    $appointment = ($this->makeAppointment)($customer);

    $this->withTenantHost($this->tenant->domain)
        ->withToken($token)
        ->postJson('/api/v1/public/customer/appointments/'.$appointment->id.'/reschedule', [
            'start' => '2026-12-07T09:30:00-05:00',
        ])
        ->assertOk();

    $delivery = onlyBroadcast($this->recorder);
    $payload = $delivery['payload'];

    expect($delivery['event'])->toBe('AppointmentRescheduled')
        ->and($delivery['channels'])->toBe([
            'private-tenant.'.$this->tenant->id.'.admin',
            'private-tenant.'.$this->tenant->id.'.barber.'.$this->barber->id,
        ])
        ->and($payload['data']['rescheduled'])->toBeTrue()
        ->and($payload['data']['start'])->toBe('2026-12-07T14:30:00.000Z')
        ->and($payload['data']['end'])->toBe('2026-12-07T15:00:00.000Z');
});

it('emite AppointmentStatusChanged a dashboard, barbero, fila y disponibilidad al marcar no_show', function (): void {
    [$customer] = createCustomerToken($this->tenant, [
        'name' => 'Ana Gómez',
        'phone' => '+573006660905',
        'opt_in_at' => now(),
    ]);
    $appointment = ($this->makeAppointment)($customer);

    $this->clock->set(new DateTimeImmutable('2026-12-07T15:00:00+00:00'));

    $this->withTenantHost($this->tenant->domain)
        ->withToken($this->adminToken)
        ->postJson('/api/v1/admin/appointments/'.$appointment->id.'/no-show')
        ->assertOk();

    $delivery = onlyBroadcast($this->recorder);

    expect($delivery['event'])->toBe('AppointmentStatusChanged')
        ->and($delivery['channels'])->toBe([
            'private-tenant.'.$this->tenant->id.'.admin',
            'private-tenant.'.$this->tenant->id.'.barber.'.$this->barber->id,
            'private-tenant.'.$this->tenant->id.'.queue',
            'private-tenant.'.$this->tenant->id.'.availability.'.$this->barber->id,
        ])
        ->and($delivery['payload']['data']['status'])->toBe('no_show')
        ->and($delivery['payload']['data']['customer_display_name'])->toBe('Ana G.');
});

it('emite ChairBlocked al crear y eliminar un bloqueo de silla', function (): void {
    $created = $this->withTenantHost($this->tenant->domain)
        ->withToken($this->adminToken)
        ->postJson('/api/v1/admin/barbers/'.$this->barber->id.'/time-blocks', [
            'starts_at' => '2026-12-10T10:00:00-05:00',
            'ends_at' => '2026-12-10T11:00:00-05:00',
            'reason' => 'lunch',
        ])
        ->assertCreated();

    $blockId = (int) $created->json('data.id');

    $this->withTenantHost($this->tenant->domain)
        ->withToken($this->adminToken)
        ->deleteJson('/api/v1/admin/barbers/'.$this->barber->id.'/time-blocks/'.$blockId)
        ->assertNoContent();

    expect($this->recorder->recorded)->toHaveCount(2);

    $createdDelivery = $this->recorder->recorded[0];
    $deletedDelivery = $this->recorder->recorded[1];

    expect($createdDelivery['event'])->toBe('ChairBlocked')
        ->and($createdDelivery['channels'])->toBe([
            'private-tenant.'.$this->tenant->id.'.admin',
            'private-tenant.'.$this->tenant->id.'.queue',
            'private-tenant.'.$this->tenant->id.'.availability.'.$this->barber->id,
        ])
        ->and($createdDelivery['payload']['data'])->toMatchArray([
            'action' => 'created',
            'barber_id' => $this->barber->id,
            'block_id' => $blockId,
            'starts_at' => '2026-12-10T15:00:00.000Z',
            'ends_at' => '2026-12-10T16:00:00.000Z',
            'reason' => 'lunch',
        ])
        ->and($deletedDelivery['event'])->toBe('ChairBlocked')
        ->and($deletedDelivery['payload']['data']['action'])->toBe('deleted')
        ->and($deletedDelivery['payload']['data']['block_id'])->toBe($blockId);
});

it('emite WalkInQueued minimizando el nombre del cliente', function (): void {
    event(new WalkInQueuedEvent(
        TenantId::fromString($this->tenant->id),
        appointmentId: 501,
        barberId: $this->barber->id,
        queuePosition: 2,
        customerDisplayName: 'Luis Martínez',
        estimatedStart: '2026-12-07T15:10:00.000Z',
        status: 'confirmed',
    ));

    $delivery = onlyBroadcast($this->recorder);

    expect($delivery['event'])->toBe('WalkInQueued')
        ->and($delivery['channels'])->toBe([
            'private-tenant.'.$this->tenant->id.'.admin',
            'private-tenant.'.$this->tenant->id.'.barber.'.$this->barber->id,
            'private-tenant.'.$this->tenant->id.'.queue',
            'private-tenant.'.$this->tenant->id.'.availability.'.$this->barber->id,
        ])
        ->and($delivery['payload']['data'])->toMatchArray([
            'appointment_id' => 501,
            'barber_id' => $this->barber->id,
            'queue_position' => 2,
            'customer_display_name' => 'Luis M.',
            'estimated_start' => '2026-12-07T15:10:00.000Z',
            'status' => 'confirmed',
        ])
        ->and((string) json_encode($delivery['payload']))->not->toContain('Martínez');
});

it('emite QueueUpdated solo a fila o también al barbero según el evento', function (): void {
    $entries = [
        [
            'position' => 1,
            'appointment_id' => 601,
            'barber_id' => $this->barber->id,
            'customer_display_name' => 'María Fernanda López',
            'status' => 'in_chair',
            'estimated_start' => '2026-12-07T14:00:00.000Z',
        ],
    ];

    event(new QueueUpdatedEvent(
        TenantId::fromString($this->tenant->id),
        '2026-12-07',
        $entries,
        $this->barber->id,
    ));

    event(new QueueUpdatedEvent(
        TenantId::fromString($this->tenant->id),
        '2026-12-07',
        $entries,
    ));

    expect($this->recorder->recorded)->toHaveCount(2);

    $withBarber = $this->recorder->recorded[0];
    $queueOnly = $this->recorder->recorded[1];

    expect($withBarber['event'])->toBe('QueueUpdated')
        ->and($withBarber['channels'])->toBe([
            'private-tenant.'.$this->tenant->id.'.queue',
            'private-tenant.'.$this->tenant->id.'.barber.'.$this->barber->id,
        ])
        ->and($withBarber['payload']['data']['date'])->toBe('2026-12-07')
        ->and($withBarber['payload']['data']['entries'][0]['customer_display_name'])->toBe('María L.')
        ->and((string) json_encode($withBarber['payload']))->not->toContain('Fernanda')
        ->and($queueOnly['channels'])->toBe([
            'private-tenant.'.$this->tenant->id.'.queue',
        ])
        ->and($queueOnly['payload']['data']['barber_id'])->toBeNull();
});

it('emite TransactionRegistered a dashboard y barbero', function (): void {
    event(new TransactionRegisteredEvent(
        tenantId: TenantId::fromString($this->tenant->id),
        transactionId: 77,
        barberId: $this->barber->id,
        amount: '25000.00',
        kind: 'payment',
        paymentMethod: 'cash',
        registeredAt: '2026-12-07T15:05:00.000Z',
        appointmentId: 88,
    ));

    $delivery = onlyBroadcast($this->recorder);

    expect($delivery['event'])->toBe('TransactionRegistered')
        ->and($delivery['channels'])->toBe([
            'private-tenant.'.$this->tenant->id.'.admin',
            'private-tenant.'.$this->tenant->id.'.barber.'.$this->barber->id,
        ])
        ->and($delivery['payload']['data'])->toMatchArray([
            'transaction_id' => 77,
            'appointment_id' => 88,
            'barber_id' => $this->barber->id,
            'amount' => '25000.00',
            'kind' => 'payment',
            'payment_method' => 'cash',
            'registered_at' => '2026-12-07T15:05:00.000Z',
        ]);
});

it('marca los ocho broadcasts como síncronos y afterCommit', function (): void {
    $broadcasts = [
        AppointmentConfirmedBroadcast::class,
        AppointmentCancelledBroadcast::class,
        AppointmentRescheduledBroadcast::class,
        AppointmentStatusChangedBroadcast::class,
        WalkInQueuedBroadcast::class,
        QueueUpdatedBroadcast::class,
        ChairBlockedBroadcast::class,
        TransactionRegisteredBroadcast::class,
    ];

    foreach ($broadcasts as $broadcast) {
        expect(array_keys(class_implements($broadcast) ?: []))->toContain(
            ShouldBroadcastNow::class,
            ShouldDispatchAfterCommit::class,
        );
    }
});

it('no emite broadcasts cuando la operación de negocio falla', function (): void {
    $response = $this->withTenantHost($this->tenant->domain)
        ->withHeaders(['Idempotency-Key' => 'realtime-failed'])
        ->postJson('/api/v1/public/appointments', [
            'barber_id' => $this->barber->id,
            'service_ids' => [$this->service->id],
            'start' => '2026-12-07T09:00:00-05:00',
        ]);

    $response->assertUnauthorized();

    expect($this->recorder->recorded)->toBe([]);
});
