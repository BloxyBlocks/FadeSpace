<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <p class="text-sm text-slate-500">Catálogo de servicios</p>
            <h2 class="text-xl font-semibold text-slate-900">{{ count($serviceList) }} servicios</h2>
        </div>
        <button type="button" wire:click="openCreate" class="rounded-xl bg-slate-900 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-slate-800">+ Nuevo servicio</button>
    </div>

    @if ($statusMessage !== '')
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800">{{ $statusMessage }}</div>
    @endif

    @if ($errorMessage !== '')
        <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-medium text-rose-800">{{ $errorMessage }}</div>
    @endif

    @if ($showForm)
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <div class="flex items-center justify-between">
                <h3 class="text-sm font-semibold text-slate-900">Nuevo servicio</h3>
                <button type="button" wire:click="closeCreate" class="text-sm font-medium text-slate-500 hover:text-slate-700">Cerrar</button>
            </div>

            <div class="mt-4 grid gap-4 md:grid-cols-2">
                <div class="md:col-span-2">
                    <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Nombre</label>
                    <input type="text" wire:model="name" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-orange-500 focus:ring-2 focus:ring-orange-500/30">
                    @error('name') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Precio (COP)</label>
                    <input type="text" wire:model="price" placeholder="25000" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm shadow-sm">
                    @error('price') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Duración (min)</label>
                        <input type="number" min="1" wire:model="durationMinutes" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm shadow-sm">
                        @error('durationMinutes') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Buffer (min)</label>
                        <input type="number" min="0" wire:model="bufferMinutes" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm shadow-sm">
                        @error('bufferMinutes') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>
                </div>
            </div>

            <div class="mt-4 flex justify-end gap-2">
                <button type="button" wire:click="closeCreate" class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-medium text-slate-600 hover:bg-slate-50">Cancelar</button>
                <button type="button" wire:click="create" wire:loading.attr="disabled" wire:target="create" class="rounded-xl bg-orange-500 px-4 py-2 text-sm font-semibold text-slate-900 shadow-sm hover:bg-orange-400 disabled:opacity-60">Guardar servicio</button>
            </div>
        </div>
    @endif

    <div class="space-y-3">
        @forelse ($serviceList as $service)
            <div class="rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-4">
                    <div class="min-w-0">
                        <div class="flex items-center gap-2">
                            <p class="truncate text-sm font-semibold text-slate-900">{{ $service->name }}</p>
                            <span class="rounded-full px-2 py-0.5 text-xs font-semibold {{ $service->isActive ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-200 text-slate-600' }}">
                                {{ $service->isActive ? 'Activo' : 'Inactivo' }}
                            </span>
                        </div>
                        <p class="mt-0.5 text-xs text-slate-500">
                            ${{ number_format((float) $service->price, 0, ',', '.') }} · {{ $service->durationMinutes }} min
                            @if ($service->bufferMinutes > 0) · buffer {{ $service->bufferMinutes }} min @endif
                        </p>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <button type="button" wire:click="edit({{ $service->id }})" class="rounded-lg border border-slate-300 px-2.5 py-1 text-xs font-medium text-slate-600 hover:bg-slate-50">Editar</button>
                        <button type="button"
                                wire:click="toggleActive({{ $service->id }})"
                                wire:confirm="{{ $service->isActive ? '¿Desactivar ' . $service->name . '? No se podrá reservar.' : '¿Reactivar ' . $service->name . '?' }}"
                                class="rounded-lg px-2.5 py-1 text-xs font-medium {{ $service->isActive ? 'border border-rose-200 text-rose-600 hover:bg-rose-50' : 'border border-emerald-200 text-emerald-700 hover:bg-emerald-50' }}">
                            {{ $service->isActive ? 'Desactivar' : 'Activar' }}
                        </button>
                    </div>
                </div>

                @if ($editingId === $service->id)
                    <div class="border-t border-slate-200 bg-slate-50 px-5 py-4">
                        <div class="grid gap-4 md:grid-cols-2">
                            <div class="md:col-span-2">
                                <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Nombre</label>
                                <input type="text" wire:model="editName" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm shadow-sm">
                                @error('editName') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                            </div>
                            <div>
                                <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Precio</label>
                                <input type="text" wire:model="editPrice" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm shadow-sm">
                                @error('editPrice') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                            </div>
                            <div class="grid grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Duración</label>
                                    <input type="number" min="1" wire:model="editDurationMinutes" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm shadow-sm">
                                    @error('editDurationMinutes') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Buffer</label>
                                    <input type="number" min="0" wire:model="editBufferMinutes" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm shadow-sm">
                                    @error('editBufferMinutes') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                                </div>
                            </div>
                        </div>
                        <div class="mt-4 flex justify-end gap-2">
                            <button type="button" wire:click="cancelEdit" class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-medium text-slate-600 hover:bg-white">Cancelar</button>
                            <button type="button" wire:click="update" class="rounded-xl bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-800">Guardar cambios</button>
                        </div>
                    </div>
                @endif
            </div>
        @empty
            <div class="rounded-2xl border border-dashed border-slate-300 bg-white px-6 py-12 text-center">
                <p class="text-sm font-medium text-slate-700">El catálogo está vacío.</p>
                <p class="mt-1 text-sm text-slate-500">Agrega al menos un servicio para que los clientes puedan reservar.</p>
            </div>
        @endforelse
    </div>
</div>
