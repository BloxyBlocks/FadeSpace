<?php

declare(strict_types=1);

namespace App\Application\Catalog;

use App\Application\Catalog\Ports\ScheduleStore;
use App\Application\Identity\Ports\StaffStore;
use App\Application\Identity\StaffRecord;
use App\Application\Shared\AuditRecorder;
use App\Application\Shared\TransactionManager;
use App\Application\Tenancy\Ports\TenantStore;
use App\Application\Tenancy\TenantRecord;
use App\Domain\Catalog\ScheduleWindow;
use App\Domain\Identity\Exceptions\StaffNotFound;
use App\Domain\Shared\DomainException;
use App\Domain\Shared\TenantId;
use App\Domain\Tenancy\Exceptions\TenantNotFound;
use App\Domain\Tenancy\TenantSettings;

/**
 * Horario semanal de cada barbero (RF-07, RN-09, RN-10).
 */
final readonly class ManageSchedule
{
    public function __construct(
        private StaffStore $staff,
        private TenantStore $tenants,
        private ScheduleStore $schedules,
        private TransactionManager $transactions,
        private AuditRecorder $audit,
    ) {
    }

    /**
     * @return list<BarberScheduleRecord>
     */
    public function list(TenantId $tenantId, int $barberId): array
    {
        $this->requireBarber($barberId);

        return $this->schedules->listForBarber($barberId);
    }

    /**
     * @param  list<ScheduleWindow>  $windows
     * @return list<BarberScheduleRecord>
     */
    public function replace(TenantId $tenantId, int $barberId, array $windows): array
    {
        $barber = $this->requireBarber($barberId);
        $tenant = $this->requireTenant($tenantId);

        $this->assertWithinBusinessHours($tenant->settings, $windows);
        $this->assertNoOverlaps($windows);

        $records = $this->transactions->transactional(
            fn (): array => $this->schedules->replaceForBarber($barberId, $windows),
        );

        $this->audit->record(
            $tenantId,
            'schedule.updated',
            entityType: 'user',
            entityId: $barber->id,
            after: ['schedules' => array_map(
                static fn (ScheduleWindow $window): array => $window->toArray(),
                $windows,
            )],
        );

        return $records;
    }

    public function clear(TenantId $tenantId, int $barberId): void
    {
        $barber = $this->requireBarber($barberId);

        $this->transactions->transactional(function () use ($barberId): void {
            $this->schedules->clearForBarber($barberId);
        });

        $this->audit->record(
            $tenantId,
            'schedule.cleared',
            entityType: 'user',
            entityId: $barber->id,
        );
    }

    private function requireBarber(int $barberId): StaffRecord
    {
        $barber = $this->staff->findById($barberId);

        if ($barber === null || ! $barber->isBarber()) {
            throw new StaffNotFound();
        }

        return $barber;
    }

    private function requireTenant(TenantId $tenantId): TenantRecord
    {
        $tenant = $this->tenants->findById($tenantId);

        if ($tenant === null) {
            throw TenantNotFound::forId($tenantId->value());
        }

        return $tenant;
    }

    /**
     * @param  list<ScheduleWindow>  $windows
     */
    private function assertWithinBusinessHours(TenantSettings $settings, array $windows): void
    {
        foreach ($windows as $window) {
            $day = $settings->businessDay($window->weekday);

            if (! $day->contains($window->startsAt, $window->endsAt)) {
                throw new DomainException(
                    'SCHEDULE_OUTSIDE_BUSINESS_HOURS',
                    sprintf(
                        'El horario del día %d (%s–%s) debe estar dentro del horario de atención (%s–%s).',
                        $window->weekday,
                        $window->startsAt,
                        $window->endsAt,
                        $day->isOpen ? $day->opensAt : 'cerrado',
                        $day->isOpen ? $day->closesAt : 'cerrado',
                    ),
                );
            }
        }
    }

    /**
     * @param  list<ScheduleWindow>  $windows
     */
    private function assertNoOverlaps(array $windows): void
    {
        $count = count($windows);

        for ($i = 0; $i < $count; $i++) {
            for ($j = $i + 1; $j < $count; $j++) {
                if ($windows[$i]->overlaps($windows[$j])) {
                    throw new DomainException(
                        'SCHEDULE_OVERLAP',
                        'Las franjas del horario no pueden traslaparse en el mismo día.',
                    );
                }
            }
        }
    }
}
