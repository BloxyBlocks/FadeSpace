<div class="space-y-6">
    <div>
        <p class="text-sm text-slate-500">Configuración del tenant</p>
        <h2 class="text-xl font-semibold text-slate-900">Ajustes de la barbería</h2>
    </div>

    @if ($statusMessage !== '')
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800">{{ $statusMessage }}</div>
    @endif

    @if ($errorMessage !== '')
        <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-medium text-rose-800">{{ $errorMessage }}</div>
    @endif

    <div class="space-y-6">
        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <h3 class="text-sm font-semibold text-slate-900">Identidad y localización</h3>
            <div class="mt-4 grid gap-4 md:grid-cols-3">
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Zona horaria</label>
                    <input type="text" wire:model="timezone" list="timezones" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm shadow-sm">
                    <datalist id="timezones">
                        @foreach ($commonTimezones as $timezone)
                            <option value="{{ $timezone }}"></option>
                        @endforeach
                    </datalist>
                    @error('timezone') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Moneda</label>
                    <input type="text" wire:model="currency" maxlength="3" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm uppercase shadow-sm">
                    @error('currency') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Idioma</label>
                    <input type="text" wire:model="locale" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm shadow-sm">
                    @error('locale') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
            </div>
        </section>

        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <h3 class="text-sm font-semibold text-slate-900">Reglas de reserva</h3>
            <div class="mt-4 grid gap-4 md:grid-cols-3">
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Cuadrícula (min)</label>
                    <select wire:model="slotGridMinutes" class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm shadow-sm">
                        @foreach ($slotGridOptions as $option)
                            <option value="{{ $option }}">{{ $option }} minutos</option>
                        @endforeach
                    </select>
                    @error('slotGridMinutes') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Antelación mínima (min)</label>
                    <input type="number" min="0" wire:model="minAdvanceMinutes" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm shadow-sm">
                    @error('minAdvanceMinutes') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Antelación máxima (días)</label>
                    <input type="number" min="1" wire:model="maxAdvanceDays" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm shadow-sm">
                    @error('maxAdvanceDays') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Ventana de cancelación (min)</label>
                    <input type="number" min="0" wire:model="cancelWindowMinutes" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm shadow-sm">
                    @error('cancelWindowMinutes') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Tiempo de gracia (min)</label>
                    <input type="number" min="0" wire:model="graceMinutes" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm shadow-sm">
                    @error('graceMinutes') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
            </div>

            <div class="mt-5">
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Métodos de pago habilitados</p>
                <div class="mt-2 grid gap-2 sm:grid-cols-3">
                    @foreach ($paymentMethodOptions as $value => $label)
                        <label class="flex items-center gap-2 rounded-xl border border-slate-200 px-3 py-2 text-sm">
                            <input type="checkbox" value="{{ $value }}" wire:model="paymentMethods" class="h-4 w-4 rounded border-slate-300 text-orange-500 focus:ring-orange-500">
                            {{ $label }}
                        </label>
                    @endforeach
                </div>
                @error('paymentMethods') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                @error('paymentMethods.*') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
            </div>
        </section>

        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <h3 class="text-sm font-semibold text-slate-900">Horario de atención</h3>
            <div class="mt-4 space-y-2">
                @foreach ($days as $index => $day)
                    <div class="grid items-end gap-3 rounded-xl border border-slate-200 px-3 py-3 sm:grid-cols-[1.3fr_auto_1fr_1fr]" wire:key="day-{{ $day['weekday'] }}">
                        <p class="text-sm font-medium text-slate-800">{{ $weekdayOptions[$day['weekday']] ?? ('Día '.$day['weekday']) }}</p>
                        <label class="flex items-center gap-2 text-xs font-medium text-slate-600">
                            <input type="checkbox" wire:model="days.{{ $index }}.is_open" class="h-4 w-4 rounded border-slate-300 text-orange-500 focus:ring-orange-500">
                            Abierto
                        </label>
                        <div>
                            <label class="block text-xs text-slate-500">Apertura</label>
                            <input type="time" wire:model="days.{{ $index }}.opens_at" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm shadow-sm">
                            @error("days.{$index}.opens_at") <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="block text-xs text-slate-500">Cierre</label>
                            <input type="time" wire:model="days.{{ $index }}.closes_at" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm shadow-sm">
                            @error("days.{$index}.closes_at") <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                        </div>
                    </div>
                @endforeach
            </div>
        </section>

        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <h3 class="text-sm font-semibold text-slate-900">Marca</h3>
            <div class="mt-4 grid gap-4 md:grid-cols-3">
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Color primario</label>
                    <div class="mt-1 flex items-center gap-2">
                        <input type="color" wire:model="primaryColor" class="h-10 w-12 rounded-lg border border-slate-300 bg-white p-1">
                        <input type="text" wire:model="primaryColor" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm uppercase shadow-sm">
                    </div>
                    @error('primaryColor') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Color secundario</label>
                    <div class="mt-1 flex items-center gap-2">
                        <input type="color" wire:model="secondaryColor" class="h-10 w-12 rounded-lg border border-slate-300 bg-white p-1">
                        <input type="text" wire:model="secondaryColor" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm uppercase shadow-sm">
                    </div>
                    @error('secondaryColor') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Color de acento</label>
                    <div class="mt-1 flex items-center gap-2">
                        <input type="color" wire:model="accentColor" class="h-10 w-12 rounded-lg border border-slate-300 bg-white p-1">
                        <input type="text" wire:model="accentColor" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm uppercase shadow-sm">
                    </div>
                    @error('accentColor') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
            </div>
        </section>
    </div>

    <div class="flex justify-end">
        <button type="button" wire:click="save" wire:loading.attr="disabled" wire:target="save" class="rounded-xl bg-slate-900 px-5 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-slate-800 disabled:opacity-60">
            Guardar configuración
        </button>
    </div>
</div>
