@php($tz = new \DateTimeZone($agenda->timezone))

<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <p class="text-sm text-slate-500">Agenda por silla · {{ $agenda->timezone }}</p>
            <h2 class="text-xl font-semibold text-slate-900">{{ \Illuminate\Support\Carbon::parse($agenda->date)->locale('es')->isoFormat('dddd D [de] MMMM') }}</h2>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <button type="button" wire:click="previousDay" class="rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-600 shadow-sm hover:bg-slate-50">← Anterior</button>
            <button type="button" wire:click="today" class="rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-600 shadow-sm hover:bg-slate-50">Hoy</button>
            <button type="button" wire:click="nextDay" class="rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-600 shadow-sm hover:bg-slate-50">Siguiente →</button>
            <input type="date" wire:model.live="date" class="rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm shadow-sm">
            <button type="button" wire:click="openCreate" class="rounded-xl bg-slate-900 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-slate-800">+ Nueva cita</button>
        </div>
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
                <h3 class="text-sm font-semibold text-slate-900">Nueva cita manual</h3>
                <button type="button" wire:click="closeCreate" class="text-sm font-medium text-slate-500 hover:text-slate-700">Cerrar</button>
            </div>

            <div class="mt-4 grid gap-4 md:grid-cols-2">
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Nombre del cliente</label>
                    <input type="text" wire:model="customerName" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-orange-500 focus:ring-2 focus:ring-orange-500/30">
                    @error('customerName') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Teléfono</label>
                    <input type="tel" wire:model="customerPhone" placeholder="+57 300 123 4567" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-orange-500 focus:ring-2 focus:ring-orange-500/30">
                    @error('customerPhone') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Silla</label>
                    <select wire:model="barberId" class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm shadow-sm">
                        <option value="">Selecciona un barbero…</option>
                        @foreach ($barbers as $barber)
                            <option value="{{ $barber->id }}">{{ $barber->name }}</option>
                        @endforeach
                    </select>
                    @error('barberId') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Inicio</label>
                    <input type="datetime-local" wire:model="start" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm shadow-sm">
                    @error('start') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div class="md:col-span-2">
                    <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Servicios</label>
                    <div class="mt-2 grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                        @forelse ($services as $service)
                            <label class="flex items-center gap-2 rounded-xl border border-slate-200 px-3 py-2 text-sm">
                                <input type="checkbox" value="{{ $service->id }}" wire:model="serviceIds" class="h-4 w-4 rounded border-slate-300 text-orange-500 focus:ring-orange-500">
                                <span class="min-w-0 flex-1 truncate">{{ $service->name }}</span>
                                <span class="text-xs text-slate-400">{{ $service->durationMinutes }} min</span>
                            </label>
                        @empty
                            <p class="text-sm text-slate-500">No hay servicios activos. Crea uno en «Servicios».</p>
                        @endforelse
                    </div>
                    @error('serviceIds') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
            </div>

            <div class="mt-4 flex justify-end gap-2">
                <button type="button" wire:click="closeCreate" class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-medium text-slate-600 hover:bg-slate-50">Cancelar</button>
                <button type="button" wire:click="create" wire:loading.attr="disabled" wire:target="create" class="rounded-xl bg-orange-500 px-4 py-2 text-sm font-semibold text-slate-900 shadow-sm hover:bg-orange-400 disabled:opacity-60">
                    Crear cita
                </button>
            </div>
        </div>
    @endif

    @if ($agenda->chairs === [])
        <div class="rounded-2xl border border-dashed border-slate-300 bg-white px-6 py-12 text-center">
            <p class="text-sm font-medium text-slate-700">No hay sillas para mostrar.</p>
            <p class="mt-1 text-sm text-slate-500">Activa al menos un barbero en «Barberos» para empezar a agendar.</p>
        </div>
    @else
        <div class="grid gap-4 xl:grid-cols-2">
            @foreach ($agenda->chairs as $chair)
                <section class="flex flex-col rounded-2xl border border-slate-200 bg-white shadow-sm">
                    <header class="flex items-center justify-between border-b border-slate-200 px-5 py-4">
                        <div>
                            <h3 class="text-sm font-semibold text-slate-900">{{ $chair->name }}</h3>
                            <p class="text-xs text-slate-500">
                                {{ count($chair->appointments) }} citas · {{ $chair->bookedMinutes() }} min reservados
                                @unless ($chair->isActive) · <span class="text-rose-600">silla inactiva</span> @endunless
                            </p>
                        </div>
                        <span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-600">{{ $chair->barberId }}</span>
                    </header>

                    <div class="flex-1 divide-y divide-slate-100">
                        @forelse ($chair->appointments as $appointment)
                            <article class="px-5 py-4">
                                <div class="flex flex-wrap items-start justify-between gap-2">
                                    <div class="min-w-0">
                                        <div class="flex items-center gap-2">
                                            <p class="text-sm font-semibold text-slate-900">
                                                {{ $appointment->start->setTimezone($tz)->format('H:i') }}–{{ $appointment->end->setTimezone($tz)->format('H:i') }}
                                            </p>
                                            <x-status-badge :status="$appointment->status" />
                                            @if ($appointment->isWalkIn)
                                                <span class="rounded-full bg-violet-100 px-2 py-0.5 text-xs font-semibold text-violet-700">Walk-in</span>
                                            @endif
                                        </div>
                                        <p class="mt-1 truncate text-sm text-slate-700">
                                            {{ $appointment->customerName ?? 'Cliente' }}
                                            @if ($appointment->customerPhone)
                                                <span class="text-slate-400">· {{ $appointment->customerPhone }}</span>
                                            @endif
                                        </p>
                                        <p class="mt-0.5 truncate text-xs text-slate-500">{{ $appointment->servicesLabel() }}</p>
                                    </div>
                                    <div class="text-right">
                                        <p class="text-sm font-semibold text-slate-900">${{ number_format((float) $appointment->totalPrice, 0, ',', '.') }}</p>
                                        <p class="text-xs text-slate-400">{{ $appointment->bookingReference }}</p>
                                    </div>
                                </div>

                                @if ($movingId === $appointment->id)
                                    <div class="mt-3 rounded-xl border border-orange-200 bg-orange-50 p-3">
                                        <label class="block text-xs font-semibold uppercase tracking-wide text-orange-800">Nuevo inicio</label>
                                        <div class="mt-2 flex flex-wrap items-center gap-2">
                                            <input type="datetime-local" wire:model="moveStart" class="rounded-xl border border-orange-300 px-3 py-2 text-sm">
                                            <button type="button" wire:click="move" class="rounded-xl bg-slate-900 px-3 py-2 text-sm font-semibold text-white hover:bg-slate-800">Mover</button>
                                            <button type="button" wire:click="cancelMove" class="rounded-xl border border-slate-300 px-3 py-2 text-sm font-medium text-slate-600 hover:bg-white">Cancelar</button>
                                        </div>
                                        @error('moveStart') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                                    </div>
                                @else
                                    <div class="mt-3 flex flex-wrap gap-2">
                                        <button type="button" wire:click="startMove({{ $appointment->id }})" class="rounded-lg border border-slate-300 px-2.5 py-1 text-xs font-medium text-slate-600 hover:bg-slate-50">Mover</button>
                                        <button type="button"
                                                wire:click="cancel({{ $appointment->id }})"
                                                wire:confirm="¿Cancelar la cita {{ $appointment->bookingReference }}?"
                                                class="rounded-lg border border-rose-200 px-2.5 py-1 text-xs font-medium text-rose-600 hover:bg-rose-50">Cancelar</button>
                                    </div>
                                @endif
                            </article>
                        @empty
                            <p class="px-5 py-8 text-center text-sm text-slate-500">Sin citas para este día.</p>
                        @endforelse
                    </div>
                </section>
            @endforeach
        </div>
    @endif
</div>
