<div class="space-y-6">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-xl font-bold text-slate-900 dark:text-white">{{ __('ui.billing_title') }}</h1>
            <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">{{ __('ui.billing_subtitle') }}</p>
        </div>
        <a href="{{ route('onboarding.index') }}" class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800 dark:hover:text-slate-100">
            {{ __('ui.nav_onboarding') }}
        </a>
    </div>

    @if ($usage['is_suspended'])
        <div data-testid="subscription-suspended-banner" class="rounded-2xl border border-rose-300 bg-rose-50 p-4 text-sm font-semibold text-rose-800 dark:border-rose-900 dark:bg-rose-950/40 dark:text-rose-200">
            {{ __('ui.subscription_suspended_notice') }}
        </div>
    @endif

    @php
        $sub = $usage['subscription'];
        $plan = $sub?->plan;
    @endphp

    <div class="grid gap-6 lg:grid-cols-3">
        {{-- Active Plan Summary --}}
        <div data-testid="active-plan-card" class="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs dark:border-slate-800 dark:bg-slate-900">
            <div class="flex items-center justify-between gap-2">
                <span class="text-xs font-semibold text-slate-500">{{ __('ui.current_plan') }}</span>
                <x-ui.status-badge :variant="$usage['is_suspended'] ? 'error' : 'live'">
                    {{ $sub?->status ?? 'active' }}
                </x-ui.status-badge>
            </div>
            <p class="mt-2 text-lg font-bold text-slate-900 dark:text-white">
                {{ $plan ? (app()->getLocale() === 'ar' ? $plan->name_ar : $plan->name_en) : 'Self-Hosted / Default' }}
            </p>
            @if ($plan)
                <p class="mt-1 font-mono text-sm text-sky-700 dark:text-sky-300">
                    {{ number_format((float) $plan->monthly_price_reference, 2) }} {{ $plan->currency_code }} / {{ __('ui.month') }}
                </p>
                <div class="mt-4 space-y-1.5 text-xs">
                    <p class="font-semibold text-slate-600 dark:text-slate-300">{{ __('ui.plan_features') }}:</p>
                    <div class="flex flex-wrap gap-1.5">
                        @foreach (($plan->features_json ?? []) as $feat)
                            <span class="rounded-md bg-slate-100 px-2 py-0.5 font-mono text-[11px] dark:bg-slate-800">{{ $feat }}</span>
                        @endforeach
                    </div>
                </div>
            @endif

            @if ($deploymentMode === 'saas' && ! $usage['is_suspended'])
                <form wire:submit="changePlan" class="mt-5 flex gap-2 border-t border-slate-100 pt-4 text-xs dark:border-slate-800">
                    <select wire:model="selectedPlanCode" data-testid="billing-plan-select" class="flex-1 rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 dark:border-slate-700 dark:bg-slate-950">
                        @foreach ($plans as $p)
                            <option value="{{ $p->code }}">{{ app()->getLocale() === 'ar' ? $p->name_ar : $p->name_en }}</option>
                        @endforeach
                    </select>
                    <button type="submit" data-testid="billing-change-plan-btn" class="rounded-lg bg-sky-700 px-3 py-1.5 font-semibold text-white hover:bg-sky-600 dark:hover:bg-sky-500">
                        {{ __('ui.update') }}
                    </button>
                </form>
            @elseif ($deploymentMode === 'self_hosted')
                <div data-testid="selfhosted-license-plan-note" class="mt-5 rounded-xl border border-slate-200 bg-slate-50 p-3 text-xs text-slate-600 dark:border-slate-800 dark:bg-slate-950/60 dark:text-slate-300">
                    {{ __('ui.selfhosted_plan_license_governed') }}
                </div>
            @endif
        </div>

        {{-- Live Usage Meters vs Quotas --}}
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs dark:border-slate-800 dark:bg-slate-900 lg:col-span-2">
            <h2 class="text-sm font-bold text-slate-900 dark:text-white">{{ __('ui.quota_usage_title') }}</h2>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                @foreach (['users', 'branches', 'warehouses', 'data_sources'] as $key)
                    @php
                        $used = $usage['counts'][$key] ?? 0;
                        $limit = $usage['limits'][$key] ?? null;
                        $pct = ($limit && $limit > 0) ? min(100, (int) round(($used / $limit) * 100)) : 0;
                    @endphp
                    <div data-testid="quota-meter-{{ $key }}" class="rounded-xl border border-slate-100 p-3.5 dark:border-slate-800">
                        <div class="flex items-center justify-between text-xs">
                            <span class="font-semibold">{{ __('ui.quota_'.$key) }}</span>
                            <span class="font-mono font-bold">{{ $used }} / {{ $limit ?? '∞' }}</span>
                        </div>
                        <div class="mt-2 h-2 w-full overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800">
                            <div class="h-full rounded-full {{ $pct >= 90 ? 'bg-rose-500' : 'bg-sky-600' }}" style="width: {{ $pct }}%"></div>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    {{-- Billing History Table --}}
    <section class="space-y-3">
        <h2 class="text-sm font-bold uppercase tracking-wide text-slate-600 dark:text-slate-300">{{ __('ui.billing_records_history') }}</h2>
        <x-ui.data-table :empty="$records->isEmpty()" :empty-message="__('ui.no_billing_records')">
            <x-slot:head>
                <tr>
                    <th class="px-4 py-3 text-start">{{ __('ui.invoice_number') }}</th>
                    <th class="px-4 py-3 text-start">{{ __('ui.period_label') }}</th>
                    <th class="px-4 py-3 text-end">{{ __('ui.amount') }}</th>
                    <th class="px-4 py-3 text-start">{{ __('ui.status') }}</th>
                    <th class="px-4 py-3 text-start">{{ __('ui.issued_at') }}</th>
                </tr>
            </x-slot:head>
            @foreach ($records as $rec)
                <tr>
                    <td class="px-4 py-3 font-mono text-xs font-semibold">{{ $rec->invoice_number }}</td>
                    <td class="px-4 py-3 font-mono text-xs">{{ $rec->period_start?->format('Y-m-d') }} .. {{ $rec->period_end?->format('Y-m-d') }}</td>
                    <td class="px-4 py-3 text-end font-mono text-xs font-semibold">{{ number_format((float) $rec->amount, 2) }} {{ $rec->currency_code }}</td>
                    <td class="px-4 py-3">
                        <x-ui.status-badge :variant="$rec->status === 'paid' ? 'live' : ($rec->status === 'void' ? 'error' : 'delayed')" :dot="false">
                            {{ $rec->status }}
                        </x-ui.status-badge>
                    </td>
                    <td class="px-4 py-3 font-mono text-xs">{{ $rec->issued_at?->format('Y-m-d') }}</td>
                </tr>
            @endforeach
        </x-ui.data-table>
    </section>
</div>
