<?php

declare(strict_types=1);

use App\Domain\Scheduling\AppointmentStateMachine;
use App\Domain\Scheduling\AppointmentStatus;
use App\Domain\Shared\DomainException;

it('permite las transiciones del ciclo de vida de la cita', function (): void {
    $machine = new AppointmentStateMachine();

    expect($machine->canTransition(AppointmentStatus::Pending, AppointmentStatus::Confirmed))->toBeTrue()
        ->and($machine->canTransition(AppointmentStatus::Confirmed, AppointmentStatus::InChair))->toBeTrue()
        ->and($machine->canTransition(AppointmentStatus::InChair, AppointmentStatus::Completed))->toBeTrue()
        ->and($machine->canTransition(AppointmentStatus::Confirmed, AppointmentStatus::Cancelled))->toBeTrue()
        ->and($machine->canTransition(AppointmentStatus::Confirmed, AppointmentStatus::NoShow))->toBeTrue();
});

it('rechaza transiciones inválidas con 409', function (): void {
    $machine = new AppointmentStateMachine();

    expect($machine->canTransition(AppointmentStatus::Completed, AppointmentStatus::InChair))->toBeFalse();

    try {
        $machine->assertTransition(AppointmentStatus::Cancelled, AppointmentStatus::Confirmed);
        $this->fail('Se esperaba una excepción de dominio.');
    } catch (DomainException $exception) {
        expect($exception->errorCode())->toBe('INVALID_STATUS_TRANSITION')
            ->and($exception->httpStatus())->toBe(409);
    }
});
