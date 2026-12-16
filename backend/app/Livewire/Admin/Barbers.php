<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Application\Identity\CreateBarberInput;
use App\Application\Identity\ManageBarber;
use App\Application\Identity\UpdateBarberInput;
use App\Domain\Identity\CommissionType;
use App\Domain\Shared\DomainException;
use App\Domain\Shared\PhoneNumber;
use App\Livewire\Concerns\InteractsWithDashboard;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Gestión de barberos del tenant (RF-04, T-151).
 */
#[Layout('components.layouts.app')]
#[Title('Barberos')]
final class Barbers extends Component
{
    use InteractsWithDashboard;

    public bool $showForm = false;

    public string $name = '';

    public string $phone = '';

    public string $email = '';

    public string $password = '';

    public string $commissionType = 'percentage';

    public string $commissionRate = '40.00';

    public ?int $editingId = null;

    public string $editName = '';

    public string $editEmail = '';

    public string $editCommissionType = 'percentage';

    public string $editCommissionRate = '40.00';

    public string $errorMessage = '';

    public string $statusMessage = '';

    public function openCreate(): void
    {
        $this->resetFeedback();
        $this->showForm = true;
        $this->name = '';
        $this->phone = '';
        $this->email = '';
        $this->password = '';
        $this->commissionType = 'percentage';
        $this->commissionRate = '40.00';
        $this->resetValidation();
    }

    public function closeCreate(): void
    {
        $this->showForm = false;
    }

    public function create(ManageBarber $barbers): void
    {
        $this->resetFeedback();
        $this->validate([
            'name' => ['required', 'string', 'max:100'],
            'phone' => ['required', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:120'],
            'password' => ['required', 'string', 'min:12'],
            'commissionType' => ['required', 'in:percentage,fixed_service,chair_rental'],
            'commissionRate' => ['required', 'regex:/^\d{1,6}([.,]\d{1,2})?$/'],
        ]);

        try {
            $barber = $barbers->create($this->tenantId(), new CreateBarberInput(
                name: trim($this->name),
                phone: PhoneNumber::fromString($this->phone),
                email: $this->email === '' ? null : trim($this->email),
                password: $this->password,
                commissionType: CommissionType::from($this->commissionType),
                commissionRate: $this->commissionRate,
            ));
        } catch (DomainException $exception) {
            $this->errorMessage = $exception->getMessage();

            return;
        }

        $this->showForm = false;
        $this->statusMessage = sprintf('Barbero %s creado.', $barber->name);
    }

    public function edit(int $barberId, ManageBarber $barbers): void
    {
        $this->resetFeedback();

        try {
            $barber = $barbers->find($this->tenantId(), $barberId);
        } catch (DomainException $exception) {
            $this->errorMessage = $exception->getMessage();

            return;
        }

        $this->editingId = $barber->id;
        $this->editName = $barber->name;
        $this->editEmail = $barber->email ?? '';
        $this->editCommissionType = $barber->commissionType === null
            ? 'percentage'
            : $barber->commissionType->value;
        $this->editCommissionRate = $barber->commissionRate ?? '0.00';
    }

    public function update(ManageBarber $barbers): void
    {
        $this->resetFeedback();
        $this->validate([
            'editingId' => ['required', 'integer'],
            'editName' => ['required', 'string', 'max:100'],
            'editEmail' => ['nullable', 'email', 'max:120'],
            'editCommissionType' => ['required', 'in:percentage,fixed_service,chair_rental'],
            'editCommissionRate' => ['required', 'regex:/^\d{1,6}([.,]\d{1,2})?$/'],
        ]);

        try {
            $barber = $barbers->update($this->tenantId(), (int) $this->editingId, new UpdateBarberInput(
                name: trim($this->editName),
                email: $this->editEmail === '' ? null : trim($this->editEmail),
                commissionType: CommissionType::from($this->editCommissionType),
                commissionRate: $this->editCommissionRate,
            ));
        } catch (DomainException $exception) {
            $this->errorMessage = $exception->getMessage();

            return;
        }

        $this->editingId = null;
        $this->statusMessage = sprintf('Barbero %s actualizado.', $barber->name);
    }

    public function cancelEdit(): void
    {
        $this->editingId = null;
    }

    public function toggleActive(int $barberId, ManageBarber $barbers): void
    {
        $this->resetFeedback();

        try {
            $barber = $barbers->find($this->tenantId(), $barberId);
            $barber = $barber->isActive
                ? $barbers->deactivate($this->tenantId(), $barber->id)
                : $barbers->activate($this->tenantId(), $barber->id);
        } catch (DomainException $exception) {
            $this->errorMessage = $exception->getMessage();

            return;
        }

        $this->statusMessage = $barber->isActive
            ? sprintf('Barbero %s activado.', $barber->name)
            : sprintf('Barbero %s desactivado.', $barber->name);
    }

    public function render(ManageBarber $barbers): View
    {
        return view('livewire.admin.barbers', [
            'barberList' => $barbers->list($this->tenantId(), true),
            'commissionTypes' => CommissionType::cases(),
        ]);
    }

    private function resetFeedback(): void
    {
        $this->errorMessage = '';
        $this->statusMessage = '';
    }
}
