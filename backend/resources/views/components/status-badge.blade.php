@props(['status'])

@php
    [$label, $classes] = match ($status) {
        \App\Domain\Scheduling\AppointmentStatus::Pending => ['Pendiente', 'bg-amber-100 text-amber-800 ring-amber-200'],
        \App\Domain\Scheduling\AppointmentStatus::Confirmed => ['Confirmada', 'bg-sky-100 text-sky-800 ring-sky-200'],
        \App\Domain\Scheduling\AppointmentStatus::InChair => ['En silla', 'bg-orange-100 text-orange-800 ring-orange-200'],
        \App\Domain\Scheduling\AppointmentStatus::Completed => ['Completada', 'bg-emerald-100 text-emerald-800 ring-emerald-200'],
        \App\Domain\Scheduling\AppointmentStatus::Cancelled => ['Cancelada', 'bg-slate-200 text-slate-600 ring-slate-300'],
        \App\Domain\Scheduling\AppointmentStatus::NoShow => ['No asistió', 'bg-rose-100 text-rose-800 ring-rose-200'],
    };
@endphp

<span {{ $attributes->merge(['class' => 'inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1 ring-inset ' . $classes]) }}>
    {{ $label }}
</span>
