<div class="space-y-6">
    <div>
        <h1 class="text-xl font-bold text-slate-900 dark:text-white">{{ __('ui.onboarding_title') }}</h1>
        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">{{ __('ui.onboarding_subtitle') }}</p>
    </div>

    {{-- Stepper --}}
    <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
        @foreach ([
            1 => __('ui.onboarding_step_1'),
            2 => __('ui.onboarding_step_2'),
            3 => __('ui.onboarding_step_3'),
            4 => __('ui.onboarding_step_4'),
        ] as $idx => $label)
            <button
                type="button"
                wire:click="goToStep({{ $idx }})"
                data-testid="onboarding-step-btn-{{ $idx }}"
                class="rounded-xl border px-3 py-2.5 text-start text-xs font-semibold transition {{ $step === $idx ? 'border-sky-600 bg-sky-700 text-white' : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-50 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-slate-100' }}"
            >
                <span class="block font-mono text-[10px] opacity-80">0{{ $idx }}</span>
                <span class="block truncate">{{ $label }}</span>
            </button>
        @endforeach
    </div>

    <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-xs dark:border-slate-800 dark:bg-slate-900">
        @if ($step === 1)
            <form wire:submit="saveOrganizationStep" wire:key="onb-step-1" class="space-y-4 text-xs">
                <h2 class="text-sm font-bold">{{ __('ui.onboarding_step_1') }}</h2>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="block font-semibold text-slate-600 dark:text-slate-300">{{ __('ui.tenant_name') }}</label>
                        <input type="text" wire:model="orgName" data-testid="onb-org-name" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-950">
                        @error('orgName') <p class="mt-1 text-rose-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="block font-semibold text-slate-600 dark:text-slate-300">{{ __('ui.currency') }}</label>
                        <input type="text" wire:model="currency" maxlength="3" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-mono text-sm dark:border-slate-700 dark:bg-slate-950">
                    </div>
                    <div>
                        <label class="block font-semibold text-slate-600 dark:text-slate-300">{{ __('ui.timezone') }}</label>
                        <input type="text" wire:model="timezone" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-mono text-sm dark:border-slate-700 dark:bg-slate-950">
                    </div>
                    <div>
                        <label class="block font-semibold text-slate-600 dark:text-slate-300">{{ __('ui.locale') }}</label>
                        <select wire:model="locale" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-950">
                            <option value="ar">العربية (ar)</option>
                            <option value="en">English (en)</option>
                        </select>
                    </div>
                </div>
                <div class="flex justify-end">
                    <button type="submit" data-testid="onb-save-step1" class="rounded-xl bg-sky-700 px-5 py-2.5 font-semibold text-white hover:bg-sky-600">
                        {{ __('ui.save_and_continue') }}
                    </button>
                </div>
            </form>
        @elseif ($step === 2)
            <form wire:submit="saveBranchStep" wire:key="onb-step-2" class="space-y-4 text-xs">
                <div class="flex items-center justify-between">
                    <h2 class="text-sm font-bold">{{ __('ui.onboarding_step_2') }}</h2>
                    <span class="font-mono text-slate-500">{{ __('ui.branches_count') }}: {{ $branchesCount }}</span>
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="block font-semibold text-slate-600 dark:text-slate-300">{{ __('ui.code') }}</label>
                        <input type="text" wire:model="branchCode" placeholder="ONB-BR-01" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-mono text-sm dark:border-slate-700 dark:bg-slate-950">
                        @error('branchCode') <p class="mt-1 text-rose-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="block font-semibold text-slate-600 dark:text-slate-300">{{ __('ui.name') }}</label>
                        <input type="text" wire:model="branchName" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-950">
                        @error('branchName') <p class="mt-1 text-rose-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="block font-semibold text-slate-600 dark:text-slate-300">{{ __('ui.city') }}</label>
                        <input type="text" wire:model="branchCity" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-950">
                    </div>
                    <div>
                        <label class="block font-semibold text-slate-600 dark:text-slate-300">{{ __('ui.warehouse') }}</label>
                        <input type="text" wire:model="warehouseName" placeholder="Main Storefront" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-950">
                    </div>
                </div>
                <div class="flex flex-wrap justify-between gap-2">
                    <button type="button" wire:click="goToStep(3)" class="rounded-xl border border-slate-300 px-4 py-2 dark:border-slate-700">{{ __('ui.skip_if_configured') }}</button>
                    <button type="submit" data-testid="onb-save-step2" class="rounded-xl bg-sky-700 px-5 py-2.5 font-semibold text-white hover:bg-sky-600">
                        {{ __('ui.save_and_continue') }}
                    </button>
                </div>
            </form>
        @elseif ($step === 3)
            <form wire:submit="savePlanStep" wire:key="onb-step-3" class="space-y-4 text-xs">
                <h2 class="text-sm font-bold">{{ __('ui.onboarding_step_3') }}</h2>
                <div class="grid gap-4 md:grid-cols-3">
                    @foreach ($plans as $plan)
                        <label class="cursor-pointer rounded-2xl border p-4 transition {{ $selectedPlanCode === $plan->code ? 'border-sky-600 bg-sky-50/50 ring-2 ring-sky-500/30 dark:bg-sky-950/30' : 'border-slate-200 dark:border-slate-800' }}">
                            <input type="radio" wire:model="selectedPlanCode" value="{{ $plan->code }}" class="sr-only">
                            <p class="text-sm font-bold text-slate-900 dark:text-white">{{ app()->getLocale() === 'ar' ? $plan->name_ar : $plan->name_en }}</p>
                            <p class="mt-1 font-mono text-lg font-bold text-sky-700 dark:text-sky-300">{{ number_format((float) $plan->monthly_price_reference, 0) }} {{ $plan->currency_code }}/mo</p>
                            <ul class="mt-3 space-y-1 text-[11px] text-slate-600 dark:text-slate-300">
                                <li>{{ __('ui.quota_users') }}: {{ $plan->max_users }}</li>
                                <li>{{ __('ui.quota_branches') }}: {{ $plan->max_branches }}</li>
                                <li>{{ __('ui.quota_warehouses') }}: {{ $plan->max_warehouses }}</li>
                                <li>{{ __('ui.quota_data_sources') }}: {{ $plan->max_data_sources }}</li>
                            </ul>
                        </label>
                    @endforeach
                </div>
                <div class="flex justify-end">
                    <button type="submit" data-testid="onb-save-step3" class="rounded-xl bg-sky-700 px-5 py-2.5 font-semibold text-white hover:bg-sky-600">
                        {{ __('ui.save_and_continue') }}
                    </button>
                </div>
            </form>
        @else
            <div wire:key="onb-step-4" class="space-y-4 text-center py-6">
                <h2 class="text-lg font-bold text-emerald-700 dark:text-emerald-400">{{ __('ui.onboarding_complete_title') }}</h2>
                <p class="mx-auto max-w-lg text-sm text-slate-600 dark:text-slate-300">{{ __('ui.onboarding_complete_subtitle') }}</p>
                <div class="flex flex-wrap justify-center gap-3 pt-2">
                    <a href="{{ route('integrations.index') }}" data-testid="onb-goto-integrations" class="rounded-xl bg-sky-700 px-5 py-2.5 text-xs font-semibold text-white hover:bg-sky-600">
                        {{ __('ui.connect_pos_source') }}
                    </a>
                    <a href="{{ route('billing.index') }}" class="rounded-xl border border-slate-300 px-5 py-2.5 text-xs font-semibold dark:border-slate-700">
                        {{ __('ui.nav_billing') }}
                    </a>
                    <a href="{{ route('dashboard') }}" class="rounded-xl border border-slate-300 px-5 py-2.5 text-xs font-semibold dark:border-slate-700">
                        {{ __('ui.nav_dashboard') }}
                    </a>
                </div>
            </div>
        @endif
    </div>
</div>
