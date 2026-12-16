@php($tz = new \DateTimeZone($timezone))

<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <p class="text-sm text-slate-500">Quién hizo cada cambio crítico (RF-38)</p>
            <h2 class="text-xl font-semibold text-slate-900">Auditoría</h2>
        </div>
        <button type="button" wire:click="clearFilters" class="rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-600 shadow-sm hover:bg-slate-50">Limpiar filtros</button>
    </div>

    <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
        <div class="grid gap-4 md:grid-cols-4">
            <div>
                <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Acción</label>
                <select wire:model.live="action" class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm shadow-sm">
                    <option value="">Todas</option>
                    @foreach ($actions as $actionOption)
                        <option value="{{ $actionOption }}">{{ $actionOption }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Entidad</label>
                <select wire:model.live="entityType" class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm shadow-sm">
                    <option value="">Todas</option>
                    @foreach ($entityTypes as $entityTypeOption)
                        <option value="{{ $entityTypeOption }}">{{ $entityTypeOption }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Desde</label>
                <input type="date" wire:model.live="from" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm shadow-sm">
            </div>
            <div>
                <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Hasta</label>
                <input type="date" wire:model.live="to" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm shadow-sm">
            </div>
        </div>
    </div>

    <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4">
            <h3 class="text-sm font-semibold text-slate-900">{{ $logPage->total }} eventos</h3>
            <p class="text-xs text-slate-500">Página {{ $logPage->page }} de {{ $logPage->lastPage() }}</p>
        </div>

        @if ($logPage->entries === [])
            <p class="px-5 py-12 text-center text-sm text-slate-500">No hay eventos que coincidan con los filtros.</p>
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                        <tr>
                            <th class="px-5 py-3">Fecha</th>
                            <th class="px-5 py-3">Acción</th>
                            <th class="px-5 py-3">Actor</th>
                            <th class="px-5 py-3">Entidad</th>
                            <th class="px-5 py-3">IP</th>
                            <th class="px-5 py-3">Cambios</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($logPage->entries as $entry)
                            <tr wire:key="log-{{ $entry->id }}">
                                <td class="whitespace-nowrap px-5 py-3 text-slate-600">
                                    {{ $entry->createdAt->setTimezone($tz)->format('Y-m-d H:i:s') }}
                                </td>
                                <td class="px-5 py-3">
                                    <span class="rounded-full bg-slate-900 px-2.5 py-0.5 text-xs font-semibold text-white">{{ $entry->action }}</span>
                                </td>
                                <td class="px-5 py-3 text-slate-600">
                                    {{ $entry->actorName ?? ($entry->actorId !== null ? 'Usuario #'.$entry->actorId : 'Sistema') }}
                                </td>
                                <td class="px-5 py-3 text-slate-600">
                                    @if ($entry->entityType)
                                        {{ $entry->entityType }}@if ($entry->entityId) <span class="text-slate-400">#{{ $entry->entityId }}</span>@endif
                                    @else
                                        —
                                    @endif
                                </td>
                                <td class="px-5 py-3 text-slate-500">{{ $entry->ip ?? '—' }}</td>
                                <td class="px-5 py-3">
                                    <details class="group">
                                        <summary class="cursor-pointer text-xs font-semibold text-orange-600 hover:text-orange-700">Ver antes/después</summary>
                                        <div class="mt-2 grid gap-2 lg:grid-cols-2">
                                            <div>
                                                <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">Antes</p>
                                                <pre class="mt-1 max-h-56 overflow-auto rounded-xl bg-slate-950 p-3 text-xs text-slate-100">{{ json_encode($entry->before, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
                                            </div>
                                            <div>
                                                <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">Después</p>
                                                <pre class="mt-1 max-h-56 overflow-auto rounded-xl bg-slate-950 p-3 text-xs text-slate-100">{{ json_encode($entry->after, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
                                            </div>
                                        </div>
                                    </details>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="flex items-center justify-between border-t border-slate-200 px-5 py-4">
                <button type="button" wire:click="previousPage" @disabled(! $logPage->hasPrevious()) class="rounded-xl border border-slate-300 px-3 py-2 text-sm font-medium text-slate-600 hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40">← Anterior</button>
                <span class="text-xs text-slate-500">{{ count($logPage->entries) }} de {{ $logPage->total }} eventos</span>
                <button type="button" wire:click="nextPage" @disabled(! $logPage->hasNext()) class="rounded-xl border border-slate-300 px-3 py-2 text-sm font-medium text-slate-600 hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40">Siguiente →</button>
            </div>
        @endif
    </div>
</div>
