<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Application\Catalog\CreateServiceInput;
use App\Application\Catalog\ManageService;
use App\Application\Catalog\UpdateServiceInput;
use App\Domain\Shared\DomainException;
use App\Livewire\Concerns\InteractsWithDashboard;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Catálogo de servicios del tenant (RF-05, T-151).
 */
#[Layout('components.layouts.app')]
#[Title('Servicios')]
final class Services extends Component
{
    use InteractsWithDashboard;

    public bool $showForm = false;

    public string $name = '';

    public string $price = '';

    public int|string $durationMinutes = 30;

    public int|string $bufferMinutes = 0;

    public ?int $editingId = null;

    public string $editName = '';

    public string $editPrice = '';

    public int|string $editDurationMinutes = 30;

    public int|string $editBufferMinutes = 0;

    public string $errorMessage = '';

    public string $statusMessage = '';

    public function openCreate(): void
    {
        $this->resetFeedback();
        $this->showForm = true;
        $this->name = '';
        $this->price = '';
        $this->durationMinutes = 30;
        $this->bufferMinutes = 0;
        $this->resetValidation();
    }

    public function closeCreate(): void
    {
        $this->showForm = false;
    }

    public function create(ManageService $services): void
    {
        $this->resetFeedback();
        $this->validate([
            'name' => ['required', 'string', 'max:100'],
            'price' => ['required', 'regex:/^\d{1,8}([.,]\d{1,2})?$/'],
            'durationMinutes' => ['required', 'integer', 'min:1', 'max:480'],
            'bufferMinutes' => ['required', 'integer', 'min:0', 'max:120'],
        ]);

        try {
            $service = $services->create($this->tenantId(), new CreateServiceInput(
                name: trim($this->name),
                price: $this->price,
                durationMinutes: (int) $this->durationMinutes,
                bufferMinutes: (int) $this->bufferMinutes,
            ));
        } catch (DomainException $exception) {
            $this->errorMessage = $exception->getMessage();

            return;
        }

        $this->showForm = false;
        $this->statusMessage = sprintf('Servicio %s creado.', $service->name);
    }

    public function edit(int $serviceId, ManageService $services): void
    {
        $this->resetFeedback();

        try {
            $service = $services->find($this->tenantId(), $serviceId);
        } catch (DomainException $exception) {
            $this->errorMessage = $exception->getMessage();

            return;
        }

        $this->editingId = $service->id;
        $this->editName = $service->name;
        $this->editPrice = $service->price;
        $this->editDurationMinutes = $service->durationMinutes;
        $this->editBufferMinutes = $service->bufferMinutes;
    }

    public function update(ManageService $services): void
    {
        $this->resetFeedback();
        $this->validate([
            'editingId' => ['required', 'integer'],
            'editName' => ['required', 'string', 'max:100'],
            'editPrice' => ['required', 'regex:/^\d{1,8}([.,]\d{1,2})?$/'],
            'editDurationMinutes' => ['required', 'integer', 'min:1', 'max:480'],
            'editBufferMinutes' => ['required', 'integer', 'min:0', 'max:120'],
        ]);

        try {
            $service = $services->update($this->tenantId(), (int) $this->editingId, new UpdateServiceInput(
                name: trim($this->editName),
                price: $this->editPrice,
                durationMinutes: (int) $this->editDurationMinutes,
                bufferMinutes: (int) $this->editBufferMinutes,
            ));
        } catch (DomainException $exception) {
            $this->errorMessage = $exception->getMessage();

            return;
        }

        $this->editingId = null;
        $this->statusMessage = sprintf('Servicio %s actualizado.', $service->name);
    }

    public function cancelEdit(): void
    {
        $this->editingId = null;
    }

    public function toggleActive(int $serviceId, ManageService $services): void
    {
        $this->resetFeedback();

        try {
            $service = $services->find($this->tenantId(), $serviceId);
            $service = $service->isActive
                ? $services->deactivate($this->tenantId(), $service->id)
                : $services->activate($this->tenantId(), $service->id);
        } catch (DomainException $exception) {
            $this->errorMessage = $exception->getMessage();

            return;
        }

        $this->statusMessage = $service->isActive
            ? sprintf('Servicio %s activado.', $service->name)
            : sprintf('Servicio %s desactivado.', $service->name);
    }

    public function render(ManageService $services): View
    {
        return view('livewire.admin.services', [
            'serviceList' => $services->list($this->tenantId(), true),
        ]);
    }

    private function resetFeedback(): void
    {
        $this->errorMessage = '';
        $this->statusMessage = '';
    }
}
