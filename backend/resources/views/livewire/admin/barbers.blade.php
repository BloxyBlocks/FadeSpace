@php
    $commissionLabels = [
        'percentage' => 'Porcentaje',
        'fixed_service' => 'Fijo por servicio',
        'chair_rental' => 'Alquiler de silla',
    ];
@endphp

<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <p class="text-sm text-slate-500">Equipo de la barbería</p>
            <h2 class="text-xl font-semibold text-slate-900">{{ count($barberList) }} barberos registrados</h2>
        </div>
        <button type="button" wire:click="openCreate" class="rounded-xl bg-slate-900 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-slate-800">+ Nuevo barbero</button>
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
                <h3 class="text-sm font-semibold text-slate-900">Nuevo barbero</h3>
                <button type="button" wire:click="closeCreate" class="text-sm font-medium text-slate-500 hover:text-slate-700">Cerrar</button>
            </div>

            <div class="mt-4 grid gap-4 md:grid-cols-2">
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Nombre</label>
                    <input type="text" wire:model="name" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-orange-500 focus:ring-2 focus:ring-orange-500/30">
                    @error('name') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Teléfono</label>
                    <input type="tel" wire:model="phone" placeholder="+57 300 123 4567" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm shadow-sm">
                    @error('phone') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Correo (opcional)</label>
                    <input type="email" wire:model="email" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm shadow-sm">
                    @error('email') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Contraseña inicial</label>
                    <input type="password" wire:model="password" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm shadow-sm">
                    @error('password') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Tipo de comisión</label>
                    <select wire:model="commissionType" class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm shadow-sm">
                        @foreach ($commissionTypes as $type)
                            <option value="{{ $type->value }}">{{ $commissionLabels[$type->value] ?? $type->value }}</option>
                        @endforeach
                    </select>
                    @error('commissionType') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Valor</label>
                    <input type="text" wire:model="commissionRate" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm shadow-sm">
                    @error('commissionRate') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
            </div>

            <div class="mt-4 flex justify-end gap-2">
                <button type="button" wire:click="closeCreate" class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-medium text-slate-600 hover:bg-slate-50">Cancelar</button>
                <button type="button" wire:click="create" wire:loading.attr="disabled" wire:target="create" class="rounded-xl bg-orange-500 px-4 py-2 text-sm font-semibold text-slate-900 shadow-sm hover:bg-orange-400 disabled:opacity-60">Guardar barbero</button>
            </div>
        </div>
    @endif

    <div class="space-y-3">
        @forelse ($barberList as $barber)
            <div class="rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-4">
                    <div class="min-w-0">
                        <div class="flex items-center gap-2">
                            <p class="truncate text-sm font-semibold text-slate-900">{{ $barber->name }}</p>
                            <span class="rounded-full px-2 py-0.5 text-xs font-semibold {{ $barber->isActive ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-200 text-slate-600' }}">
                                {{ $barber->isActive ? 'Activo' : 'Inactivo' }}
                            </span>
                        </div>
                        <p class="mt-0.5 text-xs text-slate-500">{{ $barber->phone }} @if ($barber->email) · {{ $barber->email }} @endif</p>
                        <p class="mt-0.5 text-xs text-slate-500">
                            Comisión: {{ $commissionLabels[$barber->commissionType?->value ?? ''] ?? '—' }}
                            @if ($barber->commissionRate) · {{ $barber->commissionRate }} @endif
                        </p>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <button type="button" wire:click="edit({{ $barber->id }})" class="rounded-lg border border-slate-300 px-2.5 py-1 text-xs font-medium text-slate-600 hover:bg-slate-50">Editar</button>
                        <button type="button"
                                wire:click="toggleActive({{ $barber->id }})"
                                wire:confirm="{{ $barber->isActive ? '¿Desactivar a ' . $barber->name . '? Sus citas futuras quedarán sin silla.' : '¿Reactivar a ' . $barber->name . '?' }}"
                                class="rounded-lg px-2.5 py-1 text-xs font-medium {{ $barber->isActive ? 'border border-rose-200 text-rose-600 hover:bg-rose-50' : 'border border-emerald-200 text-emerald-700 hover:bg-emerald-50' }}">
                            {{ $barber->isActive ? 'Desactivar' : 'Activar' }}
                        </button>
                        <a href="{{ route('schedules') }}" class="rounded-lg border border-slate-300 px-2.5 py-1 text-xs font-medium text-slate-600 hover:bg-slate-50">Horario</a>
                    </div>
                </div>

                @if ($editingId === $barber->id)
                    <div class="border-t border-slate-200 bg-slate-50 px-5 py-4">
                        <div class="grid gap-4 md:grid-cols-2">
                            <div>
                                <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Nombre</label>
                                <input type="text" wire:model="editName" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm shadow-sm">
                                @error('editName') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                            </div>
                            <div>
                                <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Correo (opcional)</label>
                                <input type="email" wire:model="editEmail" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm shadow-sm">
                                @error('editEmail') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                            </div>
                            <div>
                                <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Tipo de comisión</label>
                                <select wire:model="editCommissionType" class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm shadow-sm">
                                    @foreach ($commissionTypes as $type)
                                        <option value="{{ $type->value }}">{{ $commissionLabels[$type->value] ?? $type->value }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Valor</label>
                                <input type="text" wire:model="editCommissionRate" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm shadow-sm">
                                @error('editCommissionRate') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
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
                <p class="text-sm font-medium text-slate-700">Todavía no hay barberos.</p>
                <p class="mt-1 text-sm text-slate-500">Crea el primer barbero para activar una silla.</p>
            </div>
        @endforelse
    </div>
</div>
