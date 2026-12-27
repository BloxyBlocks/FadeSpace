<?php

declare(strict_types=1);

use App\Domain\Tenancy\Exceptions\PlanLimitReached;
use App\Domain\Tenancy\Plan;
use App\Domain\Tenancy\PlanGate;

it('permite un solo barbero activo en free_chair', function (): void {
    $gate = new PlanGate();

    $gate->assertCanActivateBarber(Plan::FreeChair, 0);

    expect(fn () => $gate->assertCanActivateBarber(Plan::FreeChair, 1))
        ->toThrow(PlanLimitReached::class);
});

it('no limita barberos en pro_barbershop ni enterprise', function (): void {
    $gate = new PlanGate();

    expect(Plan::ProBarbershop->maxActiveBarbers())->toBeNull()
        ->and(Plan::Enterprise->maxActiveBarbers())->toBeNull();

    $gate->assertCanActivateBarber(Plan::ProBarbershop, 25);
    $gate->assertCanActivateBarber(Plan::Enterprise, 500);
});

it('expone el código PLAN_LIMIT_REACHED con estado 409', function (): void {
    try {
        (new PlanGate())->assertCanActivateBarber(Plan::FreeChair, 1);
    } catch (PlanLimitReached $exception) {
        expect($exception->errorCode())->toBe('PLAN_LIMIT_REACHED')
            ->and($exception->httpStatus())->toBe(409);

        return;
    }

    $this->fail('Se esperaba PlanLimitReached.');
});
