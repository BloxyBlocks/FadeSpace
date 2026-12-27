<div class="overflow-hidden rounded-2xl bg-white shadow-2xl shadow-black/40">
    <div class="bg-slate-900 px-8 py-7 text-slate-100">
        <div class="flex items-center gap-3">
            <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-orange-500 text-sm font-black text-slate-900">FS</span>
            <div>
                <p class="text-sm font-semibold">{{ $businessName }}</p>
                <p class="text-xs text-slate-400">Dashboard administrativo</p>
            </div>
        </div>
    </div>

    <form wire:submit="login" class="space-y-5 px-8 py-8">
        <div>
            <label for="phone" class="block text-sm font-medium text-slate-700">Teléfono</label>
            <input id="phone" type="tel" inputmode="tel" autocomplete="username" wire:model="phone"
                   class="mt-1.5 w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm shadow-sm outline-none transition focus:border-orange-500 focus:ring-2 focus:ring-orange-500/30"
                   placeholder="+57 300 123 4567">
            @error('phone') <p class="mt-1.5 text-xs font-medium text-rose-600">{{ $message }}</p> @enderror
        </div>

        <div>
            <label for="password" class="block text-sm font-medium text-slate-700">Contraseña</label>
            <input id="password" type="password" autocomplete="current-password" wire:model="password"
                   class="mt-1.5 w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm shadow-sm outline-none transition focus:border-orange-500 focus:ring-2 focus:ring-orange-500/30"
                   placeholder="••••••••••••">
            @error('password') <p class="mt-1.5 text-xs font-medium text-rose-600">{{ $message }}</p> @enderror
        </div>

        <label class="flex items-center gap-2 text-sm text-slate-600">
            <input type="checkbox" wire:model="remember" class="h-4 w-4 rounded border-slate-300 text-orange-500 focus:ring-orange-500">
            Mantener la sesión abierta
        </label>

        <button type="submit"
                class="flex w-full items-center justify-center gap-2 rounded-xl bg-slate-900 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-slate-800 disabled:opacity-50"
                wire:loading.attr="disabled" wire:target="login">
            <svg wire:loading wire:target="login" class="h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none">
                <circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3" class="opacity-25"/>
                <path d="M4 12a8 8 0 018-8" stroke="currentColor" stroke-width="3" stroke-linecap="round"/>
            </svg>
            Entrar al panel
        </button>

        <p class="text-center text-xs text-slate-400">Solo cuentas administrativas activas de esta barbería.</p>
    </form>
</div>
