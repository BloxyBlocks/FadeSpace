<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <p class="text-sm text-slate-500">Franjas semanales por silla</p>
            <h2 class="text-xl font-semibold text-slate-900">Horarios de trabajo</h2>
        </div>
        <div class="flex items-end gap-2">
            <div>
                <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Barbero</label>
                <select wire:model.live="barberId" class="mt-1 rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm shadow-sm">
                    <option value="">Selecciona…</option>
                    @foreach ($barberList as $barber)
                        <option value="{{ $barber->id }}">{{ $barber->name }}{{ $barber->isActive ? '' : ' (inactivo)' }}</option>
                    @endforeach
                </select>
            </div>
        </div>
    </div>

    @if ($statusMessage !== '')
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800">{{ $statusMessage }}</div>
    @endif

    @if ($errorMessage !== '')
        <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-medium text-rose-800">{{ $errorMessage }}</div>
    @endif

    @if ($barberList === [])
        <div class="rounded-2xl border border-dashed border-slate-300 bg-white px-6 py-12 text-center">
            <p class="text-sm font-medium text-slate-700">No hay barberos.</p>
            <p class="mt-1 text-sm text-slate-500">Crea un barbero en «Barberos» para definir su horario.</p>
        </div>
    @elseif ($barberId === null || $barberId === '')
        <div class="rounded-2xl border border-dashed border-slate-300 bg-white px-6 py-12 text-center">
            <p class="text-sm font-medium text-slate-700">Selecciona un barbero para editar su horario.</p>
        </div>
    @else
        <div class="rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4">
                <div>
                    <h3 class="text-sm font-semibold text-slate-900">Franjas de la semana</h3>
                    <p class="text-xs text-slate-500">Las franjas deben quedar dentro del horario de atención y no pueden traslaparse.</p>
                </div>
                <button type="button" wire:click="addWindow" class="rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">+ Añadir franja</button>
            </div>

            <div class="divide-y divide-slate-100">
                @forelse ($windows as $index => $window)
                    <div class="grid gap-3 px-5 py-4 sm:grid-cols-[1.4fr_1fr_1fr_auto] sm:items-end" wire:key="window-{{ $index }}">
                        <div>
                            <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Día</label>
                            <select wire:model="windows.{{ $index }}.weekday" class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm shadow-sm">
                                @foreach ($weekdayOptions as $value => $label)
                                    <option value="{{ $value }}">{{ $label }}</option>
                                @endforeach
                            </select>
                            @error("windows.{$index}.weekday") <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Inicio</label>
                            <input type="time" wire:model="windows.{{ $index }}.starts_at" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm shadow-sm">
                            @error("windows.{$index}.starts_at") <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Fin</label>
                            <input type="time" wire:model="windows.{{ $index }}.ends_at" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm shadow-sm">
                            @error("windows.{$index}.ends_at") <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                        </div>
                        <div class="flex gap-2">
                            <button type="button" wire:click="removeWindow({{ $index }})" class="rounded-xl border border-rose-200 px-3 py-2 text-xs font-semibold text-rose-600 hover:bg-rose-50">Quitar</button>
                        </div>
                    </div>
                @empty
                    <p class="px-5 py-10 text-center text-sm text-slate-500">Esta silla no tiene franjas: no aceptará reservas.</p>
                @endforelse
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 bg-slate-50 px-5 py-4">
                <button type="button"
                        wire:click="clear"
                        wire:confirm="¿Vaciar el horario del barbero? La silla dejará de aceptar reservas."
                        class="rounded-xl border border-rose-200 px-3 py-2 text-xs font-semibold text-rose-600 hover:bg-rose-50">Vaciar horario</button>
                <div class="flex gap-2">
                    <a href="{{ route('barbers') }}" class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-600 hover:bg-slate-50">Volver</a>
                    <button type="button" wire:click="save" wire:loading.attr="disabled" wire:target="save" class="rounded-xl bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-800 disabled:opacity-60">Guardar horario</button>
                </div>
            </div>
        </div>
    @endif
</div>
