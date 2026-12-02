<div class="space-y-6">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-xl font-bold text-slate-900 dark:text-white">
                {{ $deploymentMode === 'self_hosted' ? __('ui.nav_instance_license') : __('ui.platform_tenants_title') }}
            </h1>
            <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">
                {{ $deploymentMode === 'self_hosted' ? __('ui.instance_license_subtitle') : __('ui.platform_tenants_subtitle') }}
            </p>
        </div>

        <div class="flex items-center gap-3">
            <x-ui.status-badge variant="info" :dot="false">
                {{ $deploymentMode === 'self_hosted' ? __('ui.deployment_self_hosted') : __('ui.deployment_saas') }}
            </x-ui.status-badge>
            @if ($deploymentMode !== 'self_hosted')
                <button
                    type="button"
                    wire:click="openCreateTenant"
                    data-testid="create-tenant-btn"
                    class="rounded-xl bg-sky-700 px-4 py-2 text-sm font-semibold text-white hover:bg-sky-600 dark:hover:bg-sky-500"
                >
                    + {{ __('ui.create_tenant') }}
                </button>
            @endif
        </div>
    </div>

    @if ($deploymentMode === 'self_hosted')
        <div class="grid gap-4">
            @foreach ($tenants as $t)
                @php $sub = $subscriptionsByTenant->get($t->id); @endphp
                <div data-testid="platform-tenant-row-{{ $t->slug }}" class="flex flex-col gap-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-xs dark:border-slate-800 dark:bg-slate-900 sm:flex-row sm:items-center sm:justify-between">
                    <div class="space-y-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <h2 class="text-base font-bold text-slate-900 dark:text-white">{{ $t->name }}</h2>
                            <x-ui.status-badge :variant="$t->status">{{ __('ui.'.$t->status) }}</x-ui.status-badge>
                        </div>
                        <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-slate-500 dark:text-slate-400">
                            <span>{{ __('ui.tenant_slug') }}: <span class="font-mono text-slate-700 dark:text-slate-200">{{ $t->slug }}</span></span>
                            <span>{{ __('ui.currency') }}: <span class="font-mono text-slate-700 dark:text-slate-200">{{ $t->default_currency }}</span></span>
                            <span>{{ __('ui.branches_count') }}: <span class="font-mono text-slate-700 dark:text-slate-200">{{ $t->branches_count }}</span></span>
                            <span>{{ __('ui.members_count') }}: <span class="font-mono text-slate-700 dark:text-slate-200">{{ $t->memberships_count }}</span></span>
                            <span>{{ __('ui.current_plan') }}: <span class="font-mono text-slate-700 dark:text-slate-200">{{ $sub?->plan?->code ?? 'enterprise' }}</span></span>
                        </div>
                    </div>

                    <div class="shrink-0">
                        <button
                            type="button"
                            wire:click="openEditTenant({{ $t->id }})"
                            data-testid="edit-tenant-{{ $t->slug }}"
                            class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700 dark:hover:text-slate-100"
                        >
                            {{ __('ui.edit_tenant') }}
                        </button>
                    </div>
                </div>
            @endforeach
        </div>
    @else
        <x-ui.data-table :empty="$tenants->isEmpty()">
            <x-slot:head>
                <tr>
                    <th class="px-4 py-3 text-start">{{ __('ui.tenant_name') }}</th>
                    <th class="px-4 py-3 text-start">{{ __('ui.tenant_slug') }}</th>
                    <th class="px-4 py-3 text-start">{{ __('ui.currency') }}</th>
                    <th class="px-4 py-3 text-start">{{ __('ui.branches_count') }}</th>
                    <th class="px-4 py-3 text-start">{{ __('ui.members_count') }}</th>
                    <th class="px-4 py-3 text-start">{{ __('ui.current_plan') }}</th>
                    <th class="px-4 py-3 text-start">{{ __('ui.status') }}</th>
                    <th class="px-4 py-3 text-end">{{ __('ui.actions') }}</th>
                </tr>
            </x-slot:head>

            @foreach ($tenants as $t)
                @php $sub = $subscriptionsByTenant->get($t->id); @endphp
                <tr data-testid="platform-tenant-row-{{ $t->slug }}">
                    <td class="px-4 py-3 font-medium">{{ $t->name }}</td>
                    <td class="px-4 py-3 font-mono text-xs">{{ $t->slug }}</td>
                    <td class="px-4 py-3 font-mono text-xs">{{ $t->default_currency }}</td>
                    <td class="px-4 py-3 font-mono">{{ $t->branches_count }}</td>
                    <td class="px-4 py-3 font-mono">{{ $t->memberships_count }}</td>
                    <td class="px-4 py-3">
                        <div class="flex flex-wrap items-center gap-1.5">
                            <select wire:model="tenantPlans.{{ $t->id }}" data-testid="tenant-plan-select-{{ $t->slug }}" class="rounded-lg border border-slate-200 bg-white px-2 py-1 text-xs dark:border-slate-700 dark:bg-slate-950">
                                @foreach ($plans as $plan)
                                    <option value="{{ $plan->code }}">{{ $plan->code }}</option>
                                @endforeach
                            </select>
                            <button type="button" wire:click="changeTenantPlan({{ $t->id }})" data-testid="tenant-plan-save-{{ $t->slug }}" class="rounded-lg border border-slate-200 px-2 py-1 text-[11px] font-semibold hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800 dark:hover:text-slate-100">
                                {{ __('ui.update') }}
                            </button>
                            <x-ui.status-badge :variant="($sub?->status ?? 'active') === 'suspended' ? 'error' : 'live'" :dot="false">
                                {{ $sub?->status ?? 'active' }}
                            </x-ui.status-badge>
                        </div>
                    </td>
                    <td class="px-4 py-3">
                        <x-ui.status-badge :variant="$t->status">{{ __('ui.'.$t->status) }}</x-ui.status-badge>
                    </td>
                    <td class="px-4 py-3 text-end">
                        <div class="inline-flex flex-wrap items-center justify-end gap-1.5">
                            <button
                                type="button"
                                wire:click="openAssignOwner({{ $t->id }})"
                                data-testid="assign-owner-{{ $t->slug }}"
                                class="rounded-lg border border-sky-200 bg-sky-50 px-2.5 py-1 text-xs font-medium text-sky-800 hover:bg-sky-100 dark:border-sky-800 dark:bg-sky-950/30 dark:text-sky-300 dark:hover:bg-sky-900/40 dark:hover:text-sky-200"
                            >
                                {{ __('ui.assign_owner') }}
                            </button>
                            <button
                                type="button"
                                wire:click="openEditTenant({{ $t->id }})"
                                data-testid="edit-tenant-{{ $t->slug }}"
                                class="rounded-lg border border-slate-200 px-2.5 py-1 text-xs font-medium hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800 dark:hover:text-slate-100"
                            >
                                {{ __('ui.edit_tenant') }}
                            </button>
                            <button
                                type="button"
                                wire:click="toggleSubscriptionStatus({{ $t->id }})"
                                data-testid="toggle-sub-{{ $t->slug }}"
                                class="rounded-lg border border-amber-300 px-2.5 py-1 text-xs font-medium text-amber-700 hover:bg-amber-50 dark:border-amber-800 dark:text-amber-300 dark:hover:bg-amber-950/30 dark:hover:text-amber-200"
                            >
                                {{ ($sub?->status ?? 'active') === 'suspended' ? __('ui.reactivate_subscription') : __('ui.suspend_subscription') }}
                            </button>
                            <button
                                type="button"
                                wire:click="toggleTenantStatus({{ $t->id }})"
                                class="rounded-lg border border-slate-200 px-2.5 py-1 text-xs font-medium hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800 dark:hover:text-slate-100"
                            >
                                {{ $t->status === 'active' ? __('ui.deactivate') : __('ui.activate') }}
                            </button>
                            <button
                                type="button"
                                wire:click="openDeleteTenant({{ $t->id }})"
                                data-testid="delete-tenant-{{ $t->slug }}"
                                class="rounded-lg border border-rose-200 bg-rose-50 px-2.5 py-1 text-xs font-medium text-rose-700 hover:bg-rose-100 dark:border-rose-900 dark:bg-rose-950/40 dark:text-rose-300 dark:hover:bg-rose-900/50 dark:hover:text-rose-200"
                            >
                                {{ __('ui.delete_tenant') }}
                            </button>
                        </div>
                    </td>
                </tr>
            @endforeach
        </x-ui.data-table>
    @endif

    <section class="space-y-3">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <h2 class="text-sm font-bold uppercase tracking-wide text-slate-600 dark:text-slate-300">{{ __('ui.license_registry') }}</h2>
            <x-ui.status-badge :variant="$hasLicenseKeyConfigured ? 'live' : 'delayed'" :dot="false">
                {{ $hasLicenseKeyConfigured ? __('ui.license_pubkey_configured') : __('ui.license_pubkey_missing') }}
            </x-ui.status-badge>
        </div>

        @if ($deploymentMode !== 'self_hosted' && $canIssueLicense)
            <form wire:submit="issueLicense" class="grid gap-3 rounded-2xl border border-slate-200 bg-white p-4 text-xs shadow-xs sm:grid-cols-5 dark:border-slate-800 dark:bg-slate-900">
                <div>
                    <label class="block font-semibold text-slate-600 dark:text-slate-300">{{ __('ui.tenant_name') }}</label>
                    <select wire:model="licenseTenantId" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 dark:border-slate-700 dark:bg-slate-950">
                        <option value="">Instance-Wide</option>
                        @foreach ($tenants as $t)
                            <option value="{{ $t->id }}">{{ $t->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block font-semibold text-slate-600 dark:text-slate-300">{{ __('ui.licensee_name') }}</label>
                    <input type="text" wire:model="licenseeName" data-testid="licensee-name-input" placeholder="أنا وأنت للأحذية" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 dark:border-slate-700 dark:bg-slate-950">
                </div>
                <div>
                    <label class="block font-semibold text-slate-600 dark:text-slate-300">{{ __('ui.edition') }}</label>
                    <input type="text" wire:model="licenseEdition" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 font-mono dark:border-slate-700 dark:bg-slate-950">
                </div>
                <div>
                    <label class="block font-semibold text-slate-600 dark:text-slate-300">{{ __('ui.validity_days') }}</label>
                    <input type="number" wire:model="licenseDays" min="1" max="3650" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 font-mono dark:border-slate-700 dark:bg-slate-950">
                </div>
                <div class="flex items-end">
                    <button type="submit" data-testid="issue-license-btn" class="w-full rounded-xl bg-sky-700 px-4 py-2 font-semibold text-white hover:bg-sky-600 dark:hover:bg-sky-500">
                        {{ __('ui.issue_license') }}
                    </button>
                </div>
            </form>
        @endif

        @if ($deploymentMode === 'self_hosted')
            <form wire:submit="importLicense" data-testid="import-license-panel" class="space-y-3 rounded-2xl border border-slate-200 bg-white p-4 text-xs shadow-xs dark:border-slate-800 dark:bg-slate-900">
                <div>
                    <h3 class="text-sm font-bold text-slate-900 dark:text-white">{{ __('ui.import_license_title') }}</h3>
                    <p class="mt-0.5 text-slate-500 dark:text-slate-400">{{ __('ui.import_license_subtitle') }}</p>
                </div>

                <div>
                    <label class="block font-semibold text-slate-600 dark:text-slate-300">{{ __('ui.import_license_json_label') }}</label>
                    <textarea
                        wire:model="importLicenseJson"
                        rows="5"
                        data-testid="import-license-json-input"
                        placeholder='{"license_key_id":"LIC-...","edition":"enterprise_self_hosted","payload":{...},"signature":"..."}'
                        class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 font-mono text-[11px] text-slate-800 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-200"
                    ></textarea>
                    @error('importLicenseJson') <p class="mt-1 text-xs font-medium text-rose-600 dark:text-rose-400">{{ $message }}</p> @enderror
                </div>

                <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                    <div class="flex-1">
                        <label class="block font-semibold text-slate-600 dark:text-slate-300">{{ __('ui.import_license_file_label') }}</label>
                        <input
                            type="file"
                            wire:model="importLicenseFile"
                            accept=".json,application/json"
                            data-testid="import-license-file-input"
                            class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs text-slate-700 file:me-3 file:rounded-md file:border-0 file:bg-slate-100 file:px-2.5 file:py-1 file:text-xs file:font-semibold file:text-slate-700 hover:file:bg-slate-200 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-300 dark:file:bg-slate-800 dark:file:text-slate-200 dark:hover:file:bg-slate-700"
                        >
                        @error('importLicenseFile') <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror
                    </div>
                    <button
                        type="submit"
                        data-testid="import-license-submit-btn"
                        class="rounded-xl bg-emerald-600 px-4 py-2 text-xs font-semibold text-white transition hover:bg-emerald-500 dark:bg-emerald-700 dark:hover:bg-emerald-600"
                    >
                        {{ __('ui.import_license_btn') }}
                    </button>
                </div>
            </form>
        @endif

        <x-ui.data-table :empty="$licenses->isEmpty()" :empty-message="__('ui.no_licenses')">
            <x-slot:head>
                <tr>
                    <th class="px-4 py-3 text-start">{{ __('ui.license_key_id') }}</th>
                    <th class="px-4 py-3 text-start">{{ __('ui.edition') }}</th>
                    <th class="px-4 py-3 text-start">{{ __('ui.licensee_column') }}</th>
                    <th class="px-4 py-3 text-start">{{ __('ui.expires_at') }}</th>
                    <th class="px-4 py-3 text-start">{{ __('ui.status') }}</th>
                    <th class="px-4 py-3 text-end">{{ __('ui.actions') }}</th>
                </tr>
            </x-slot:head>
            @foreach ($licenses as $lic)
                @php
                    $licenseeDisplay = $lic->payload_json['licensee_name'] ?? $lic->tenant?->name ?? 'Instance-Wide';
                @endphp
                <tr data-testid="license-row-{{ $lic->license_key_id }}">
                    <td class="px-4 py-3 font-mono text-xs">{{ $lic->license_key_id }}</td>
                    <td class="px-4 py-3">{{ $lic->edition }}</td>
                    <td class="px-4 py-3 font-medium">{{ $licenseeDisplay }}</td>
                    <td class="px-4 py-3 font-mono text-xs">{{ $lic->expires_at?->format('Y-m-d') }}</td>
                    <td class="px-4 py-3">
                        <x-ui.status-badge :variant="$lic->status === 'active' ? 'active' : 'error'">{{ $lic->status }}</x-ui.status-badge>
                    </td>
                    <td class="px-4 py-3 text-end">
                        <div class="inline-flex flex-wrap items-center justify-end gap-1.5">
                            <button
                                type="button"
                                wire:click="verifyLicense({{ $lic->id }})"
                                data-testid="verify-license-{{ $lic->license_key_id }}"
                                class="rounded-lg border border-slate-200 px-2.5 py-1 text-xs font-medium hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800 dark:hover:text-slate-100"
                            >
                                {{ __('ui.verify_license') }}
                            </button>
                            <button
                                type="button"
                                wire:click="openPreviewLicense({{ $lic->id }})"
                                data-testid="preview-license-{{ $lic->license_key_id }}"
                                class="rounded-lg border border-slate-200 px-2.5 py-1 text-xs font-medium hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800 dark:hover:text-slate-100"
                            >
                                {{ __('ui.view_license_json') }}
                            </button>
                            @if ($deploymentMode !== 'self_hosted')
                                @if ($lic->status !== 'revoked')
                                    <button
                                        type="button"
                                        wire:click="exportLicense({{ $lic->id }})"
                                        data-testid="export-license-{{ $lic->license_key_id }}"
                                        class="rounded-lg border border-sky-200 bg-sky-50 px-2.5 py-1 text-xs font-medium text-sky-800 hover:bg-sky-100 dark:border-sky-800 dark:bg-sky-950/40 dark:text-sky-300 dark:hover:bg-sky-900/50 dark:hover:text-sky-200"
                                    >
                                        {{ __('ui.export_license_json') }}
                                    </button>
                                @endif
                                <button
                                    type="button"
                                    wire:click="toggleLicenseRevocation({{ $lic->id }})"
                                    data-testid="toggle-revoke-license-{{ $lic->license_key_id }}"
                                    class="rounded-lg border border-amber-300 px-2.5 py-1 text-xs font-medium text-amber-700 hover:bg-amber-50 dark:border-amber-800 dark:text-amber-300 dark:hover:bg-amber-950/40 dark:hover:text-amber-200"
                                >
                                    {{ $lic->status === 'revoked' ? __('ui.reactivate_license') : __('ui.revoke_license') }}
                                </button>
                                <button
                                    type="button"
                                    wire:click="openDeleteLicense({{ $lic->id }})"
                                    data-testid="delete-license-{{ $lic->license_key_id }}"
                                    class="rounded-lg border border-rose-200 bg-rose-50 px-2.5 py-1 text-xs font-medium text-rose-700 hover:bg-rose-100 dark:border-rose-900 dark:bg-rose-950/40 dark:text-rose-300 dark:hover:bg-rose-900/50 dark:hover:text-rose-200"
                                >
                                    {{ __('ui.delete_license') }}
                                </button>
                            @endif
                        </div>
                    </td>
                </tr>
            @endforeach
        </x-ui.data-table>
    </section>

    <x-ui.drawer :show="$showCreateModal" :title="__('ui.create_tenant')" close-action="$set('showCreateModal', false)">
        <form wire:submit="createTenant" class="space-y-4">
            <div>
                <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300">{{ __('ui.tenant_name') }}</label>
                <input type="text" wire:model="tenantName" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-950">
                @error('tenantName') <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300">{{ __('ui.tenant_slug') }}</label>
                <input type="text" wire:model="tenantSlug" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-950">
                @error('tenantSlug') <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror
            </div>
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300">{{ __('ui.currency') }}</label>
                    <input type="text" wire:model="defaultCurrency" maxlength="3" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-950">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300">{{ __('ui.locale') }}</label>
                    <select wire:model="defaultLocale" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-950">
                        <option value="ar">ar</option>
                        <option value="en">en</option>
                    </select>
                </div>
            </div>
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300">{{ __('ui.initial_branch_name') }}</label>
                    <input type="text" wire:model="initialBranchName" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-950">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300">{{ __('ui.initial_branch_city') }}</label>
                    <input type="text" wire:model="initialBranchCity" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-950">
                </div>
            </div>

            <div class="space-y-3 rounded-xl border border-slate-200 bg-slate-50 p-3 dark:border-slate-800 dark:bg-slate-950/60">
                <p class="text-xs font-bold text-slate-700 dark:text-slate-200">{{ __('ui.initial_owner_section') }}</p>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300">{{ __('ui.owner_name') }}</label>
                        <input type="text" wire:model="initialOwnerName" data-testid="create-owner-name" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs dark:border-slate-700 dark:bg-slate-900">
                        @error('initialOwnerName') <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300">{{ __('ui.owner_email') }}</label>
                        <input type="email" wire:model="initialOwnerEmail" data-testid="create-owner-email" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs dark:border-slate-700 dark:bg-slate-900">
                        @error('initialOwnerEmail') <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror
                    </div>
                    <div class="sm:col-span-2">
                        <label class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300">{{ __('ui.owner_password') }}</label>
                        <input type="password" wire:model="initialOwnerPassword" data-testid="create-owner-password" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs dark:border-slate-700 dark:bg-slate-900">
                        @error('initialOwnerPassword') <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror
                    </div>
                </div>
            </div>

            <div class="flex justify-end gap-3 pt-2">
                <button type="button" wire:click="$set('showCreateModal', false)" class="rounded-lg border border-slate-300 px-4 py-2 text-sm dark:border-slate-700">{{ __('ui.cancel') }}</button>
                <button type="submit" data-testid="create-tenant-submit" class="rounded-lg bg-sky-700 px-4 py-2 text-sm font-semibold text-white hover:bg-sky-600">{{ __('ui.save') }}</button>
            </div>
        </form>
    </x-ui.drawer>

    {{-- Assign Owner Modal --}}
    <x-ui.drawer :show="$showAssignOwnerModal" :title="__('ui.assign_owner_title', ['tenant' => $assignOwnerTenantName])" close-action="$set('showAssignOwnerModal', false)">
        <form wire:submit="saveAssignedOwner" class="space-y-4">
            <p class="text-xs text-slate-500 dark:text-slate-400">{{ __('ui.assign_owner_hint') }}</p>
            <div>
                <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300">{{ __('ui.owner_name') }}</label>
                <input type="text" wire:model="assignOwnerName" data-testid="assign-owner-name" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-950">
                @error('assignOwnerName') <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300">{{ __('ui.owner_email') }}</label>
                <input type="email" wire:model="assignOwnerEmail" data-testid="assign-owner-email" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-950">
                @error('assignOwnerEmail') <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300">{{ __('ui.owner_password') }}</label>
                <input type="password" wire:model="assignOwnerPassword" data-testid="assign-owner-password" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-950">
                @error('assignOwnerPassword') <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror
            </div>
            <div class="flex justify-end gap-3 pt-2">
                <button type="button" wire:click="$set('showAssignOwnerModal', false)" class="rounded-lg border border-slate-300 px-4 py-2 text-sm dark:border-slate-700">{{ __('ui.cancel') }}</button>
                <button type="submit" data-testid="assign-owner-submit" class="rounded-lg bg-sky-700 px-4 py-2 text-sm font-semibold text-white hover:bg-sky-600">{{ __('ui.save') }}</button>
            </div>
        </form>
    </x-ui.drawer>

    {{-- Edit Tenant & Primary Owner Modal --}}
    <x-ui.drawer :show="$showEditModal" :title="__('ui.edit_tenant_title')" close-action="$set('showEditModal', false)">
        <form wire:submit="saveEditedTenant" class="space-y-4">
            <div>
                <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300">{{ __('ui.tenant_name') }}</label>
                <input type="text" wire:model="editTenantName" data-testid="edit-tenant-name" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-950">
                @error('editTenantName') <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror
            </div>
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300">{{ __('ui.currency') }}</label>
                    <input type="text" wire:model="editDefaultCurrency" maxlength="3" data-testid="edit-tenant-currency" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-mono text-sm dark:border-slate-700 dark:bg-slate-950">
                    @error('editDefaultCurrency') <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300">{{ __('ui.locale') }}</label>
                    <select wire:model="editDefaultLocale" data-testid="edit-tenant-locale" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-950">
                        <option value="ar">ar</option>
                        <option value="en">en</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300">{{ __('ui.timezone') }}</label>
                    <input type="text" wire:model="editDefaultTimezone" data-testid="edit-tenant-timezone" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-mono text-sm dark:border-slate-700 dark:bg-slate-950">
                </div>
            </div>

            @if ($editOwnerUserId !== null)
                <div class="space-y-3 rounded-xl border border-slate-200 bg-slate-50 p-3 dark:border-slate-800 dark:bg-slate-950/60">
                    <p class="text-xs font-bold text-slate-700 dark:text-slate-200">{{ __('ui.primary_owner_section') }}</p>
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300">{{ __('ui.owner_name') }}</label>
                        <input type="text" wire:model="editOwnerName" data-testid="edit-owner-name" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs dark:border-slate-700 dark:bg-slate-900">
                        @error('editOwnerName') <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300">{{ __('ui.owner_email') }}</label>
                        <input type="email" wire:model="editOwnerEmail" data-testid="edit-owner-email" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs dark:border-slate-700 dark:bg-slate-900">
                        @error('editOwnerEmail') <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300">{{ __('ui.reset_password_optional') }}</label>
                        <input type="password" wire:model="editOwnerNewPassword" data-testid="edit-owner-password" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs dark:border-slate-700 dark:bg-slate-900">
                        @error('editOwnerNewPassword') <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror
                    </div>
                </div>
            @endif

            <div class="flex justify-end gap-3 pt-2">
                <button type="button" wire:click="$set('showEditModal', false)" class="rounded-lg border border-slate-300 px-4 py-2 text-sm hover:bg-slate-50 dark:border-slate-700 dark:hover:bg-slate-800 dark:hover:text-slate-100">{{ __('ui.cancel') }}</button>
                <button type="submit" data-testid="edit-tenant-submit" class="rounded-lg bg-sky-700 px-4 py-2 text-sm font-semibold text-white hover:bg-sky-600">{{ __('ui.save') }}</button>
            </div>
        </form>
    </x-ui.drawer>

    {{-- License JSON Preview Drawer --}}
    <x-ui.drawer :show="$showLicenseJsonModal" :title="__('ui.license_json_modal_title', ['key' => $previewLicenseKeyId])" close-action="$set('showLicenseJsonModal', false)">
        <div class="space-y-4">
            <textarea
                readonly
                rows="12"
                data-testid="license-json-preview-text"
                class="w-full rounded-xl border border-slate-300 bg-slate-50 px-3 py-2 font-mono text-[11px] text-slate-800 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-200"
            >{{ $previewLicenseJsonText }}</textarea>
            <div class="flex justify-end gap-2">
                <button
                    type="button"
                    x-on:click="navigator.clipboard?.writeText(@js($previewLicenseJsonText)); $dispatch('toast', { message: @js(__('ui.copied_successfully')), type: 'success' })"
                    class="rounded-lg border border-sky-200 bg-sky-50 px-3.5 py-2 text-xs font-semibold text-sky-800 hover:bg-sky-100 dark:border-sky-800 dark:bg-sky-950/40 dark:text-sky-300 dark:hover:bg-sky-900/50 dark:hover:text-sky-200"
                >
                    {{ __('ui.copy_json') }}
                </button>
                <button
                    type="button"
                    wire:click="$set('showLicenseJsonModal', false)"
                    class="rounded-lg border border-slate-300 px-3.5 py-2 text-xs font-semibold hover:bg-slate-50 dark:border-slate-700 dark:hover:bg-slate-800 dark:hover:text-slate-100"
                >
                    {{ __('ui.cancel') }}
                </button>
            </div>
        </div>
    </x-ui.drawer>

    {{-- Confirmed Delete Tenant Modal (SaaS Only) --}}
    <x-ui.drawer :show="$showDeleteTenantModal" :title="__('ui.delete_tenant_title')" close-action="$set('showDeleteTenantModal', false)">
        <form wire:submit="deleteTenant" class="space-y-4">
            <div class="rounded-xl border border-rose-200 bg-rose-50 p-3 text-xs text-rose-800 dark:border-rose-900 dark:bg-rose-950/40 dark:text-rose-200">
                <p class="font-bold">{{ $deleteTenantName }} (<span class="font-mono">{{ $deleteTenantSlug }}</span>)</p>
                <p class="mt-1">{{ __('ui.delete_tenant_warning') }}</p>
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300">{{ __('ui.delete_tenant_slug_prompt', ['slug' => $deleteTenantSlug]) }}</label>
                <input
                    type="text"
                    wire:model="deleteTenantConfirmSlug"
                    data-testid="delete-tenant-confirm-input"
                    placeholder="{{ $deleteTenantSlug }}"
                    class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-mono text-sm dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100"
                >
                @error('deleteTenantConfirmSlug') <p class="mt-1 text-xs font-medium text-rose-600 dark:text-rose-400">{{ $message }}</p> @enderror
            </div>
            <div class="flex justify-end gap-3 pt-2">
                <button type="button" wire:click="$set('showDeleteTenantModal', false)" class="rounded-lg border border-slate-300 px-4 py-2 text-sm hover:bg-slate-50 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800 dark:hover:text-slate-100">{{ __('ui.cancel') }}</button>
                <button type="submit" data-testid="delete-tenant-confirm-btn" class="rounded-lg bg-rose-600 px-4 py-2 text-sm font-semibold text-white hover:bg-rose-500 dark:hover:bg-rose-500">{{ __('ui.confirm_delete') }}</button>
            </div>
        </form>
    </x-ui.drawer>

    {{-- Confirmed Delete License Modal (SaaS Only) --}}
    <x-ui.drawer :show="$showDeleteLicenseModal" :title="__('ui.delete_license_title')" close-action="$set('showDeleteLicenseModal', false)">
        <div class="space-y-4">
            <div class="rounded-xl border border-rose-200 bg-rose-50 p-3 text-xs text-rose-800 dark:border-rose-900 dark:bg-rose-950/40 dark:text-rose-200">
                {{ __('ui.delete_license_warning', ['key' => $deleteLicenseKeyId]) }}
            </div>
            <div class="flex justify-end gap-3 pt-2">
                <button type="button" wire:click="$set('showDeleteLicenseModal', false)" class="rounded-lg border border-slate-300 px-4 py-2 text-sm hover:bg-slate-50 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800 dark:hover:text-slate-100">{{ __('ui.cancel') }}</button>
                <button type="button" wire:click="deleteLicense" data-testid="delete-license-confirm-btn" class="rounded-lg bg-rose-600 px-4 py-2 text-sm font-semibold text-white hover:bg-rose-500 dark:hover:bg-rose-500">{{ __('ui.confirm_delete') }}</button>
            </div>
        </div>
    </x-ui.drawer>
</div>
