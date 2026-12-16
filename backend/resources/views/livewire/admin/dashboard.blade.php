@php
    $metrics = $dashboard->metrics;
    $cards = [
        ['label' => 'Citas del día', 'value' => $metrics->appointmentsTotal, 'hint' => sprintf('%d activas', $metrics->activeAppointments()), 'tone' => 'bg-white'],
        ['label' => 'En silla', 'value' => $metrics->inChair, 'hint' => sprintf('%d completadas', $metrics->completed), 'tone' => 'bg-orange-50'],
        ['label' => 'Ocupación', 'value' => number_format($metrics->occupancyPercentage, 1) . '%', 'hint' => sprintf('%d de %d min', $metrics->bookedMinutes, $metrics->availableMinutes), 'tone' => 'bg-white'],
        ['label' => 'Canceladas', 'value' => $metrics->cancelled, 'hint' => sprintf('%d no-show', $metrics->noShows), 'tone' => 'bg-rose-50'],
    ];
@endphp

<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <p class="text-sm text-slate-500">Resumen operativo · {{ $dashboard->timezone }}</p>
            <h2 class="text-xl font-semibold text-slate-900">{{ \Illuminate\Support\Carbon::parse($dashboard->date)->locale('es')->isoFormat('dddd D [de] MMMM [de] YYYY') }}</h2>
        </div>
        <div class="flex items-center gap-2">
            <button type="button" wire:click="previousDay" class="rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-600 shadow-sm hover:bg-slate-50">← Anterior</button>
            <button type="button" wire:click="today" class="rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-600 shadow-sm hover:bg-slate-50">Hoy</button>
            <button type="button" wire:click="nextDay" class="rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-600 shadow-sm hover:bg-slate-50">Siguiente →</button>
            <input type="date" wire:model.live="date" class="rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm shadow-sm">
        </div>
    </div>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        @foreach ($cards as $card)
            <div class="rounded-2xl border border-slate-200 {{ $card['tone'] }} p-5 shadow-sm">
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">{{ $card['label'] }}</p>
                <p class="mt-2 text-3xl font-bold text-slate-900">{{ $card['value'] }}</p>
                <p class="mt-1 text-xs text-slate-500">{{ $card['hint'] }}</p>
            </div>
        @endforeach
    </div>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Pendientes</p>
            <p class="mt-2 text-2xl font-semibold text-amber-600">{{ $metrics->pending }}</p>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Confirmadas</p>
            <p class="mt-2 text-2xl font-semibold text-sky-600">{{ $metrics->confirmed }}</p>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Atendidas</p>
            <p class="mt-2 text-2xl font-semibold text-emerald-600">{{ $metrics->attended() }}</p>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">No-show</p>
            <p class="mt-2 text-2xl font-semibold text-rose-600">{{ $metrics->noShows }}</p>
        </div>
    </div>

    <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4">
            <h3 class="text-sm font-semibold text-slate-900">Ocupación por silla</h3>
            <span class="text-xs text-slate-500">{{ count($metrics->chairs) }} sillas con capacidad configurada</span>
        </div>

        @if ($metrics->chairs === [])
            <p class="px-5 py-8 text-center text-sm text-slate-500">No hay barberos activos con horario para este día.</p>
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                        <tr>
                            <th class="px-5 py-3">Silla</th>
                            <th class="px-5 py-3">Citas</th>
                            <th class="px-5 py-3">Minutos reservados</th>
                            <th class="px-5 py-3">Capacidad</th>
                            <th class="px-5 py-3 w-56">Ocupación</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($metrics->chairs as $chair)
                            <tr>
                                <td class="px-5 py-3 font-medium text-slate-900">{{ $dashboard->nameFor($chair->barberId) }}</td>
                                <td class="px-5 py-3 text-slate-600">{{ $chair->appointments }}</td>
                                <td class="px-5 py-3 text-slate-600">{{ $chair->bookedMinutes }} min</td>
                                <td class="px-5 py-3 text-slate-600">{{ $chair->availableMinutes }} min</td>
                                <td class="px-5 py-3">
                                    <div class="flex items-center gap-2">
                                        <div class="h-2 flex-1 overflow-hidden rounded-full bg-slate-200">
                                            <div class="h-full rounded-full bg-orange-500" style="width: {{ min(100, max(0, $chair->occupancyPercentage)) }}%"></div>
                                        </div>
                                        <span class="w-12 text-right text-xs font-semibold text-slate-600">{{ number_format($chair->occupancyPercentage, 1) }}%</span>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    <div class="flex flex-wrap gap-3">
        <a href="{{ route('agenda') }}" class="rounded-xl bg-slate-900 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-slate-800">Ir a la agenda</a>
        <a href="{{ route('audit') }}" class="rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm hover:bg-slate-50">Ver auditoría</a>
    </div>
</div>
