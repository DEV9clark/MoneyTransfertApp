@extends('layouts.app')

@section('title', __('Countries'))
@section('header', __('Country Settings'))

@section('content')
@php $isAdmin = auth()->user()->role === 'admin'; @endphp
<div class="bg-white rounded-xl shadow-sm overflow-hidden mb-6">
    <div class="px-4 sm:px-6 py-4 border-b border-gray-100 flex flex-wrap gap-3 justify-between items-center">
        <div>
            <h2 class="text-lg font-semibold text-gray-800">{{ __('Countries') }}</h2>
            <p class="text-sm text-gray-500">{{ __('Only active countries are offered as destinations and for client sign-up.') }}</p>
        </div>
        @if($isAdmin)
        <button onclick="openCountryModal()" class="bg-primary hover:bg-primary-600 text-white font-medium py-2 px-4 rounded-lg transition-colors flex items-center">
            <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"></path></svg>
            {{ __('Add country') }}
        </button>
        @endif
    </div>
    <div class="overflow-x-auto">
        <table class="rt w-full whitespace-nowrap">
            <thead>
                <tr class="bg-gray-50 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">
                    <th class="px-4 py-3">{{ __('Country') }}</th>
                    <th class="px-4 py-3">{{ __('Currency') }}</th>
                    <th class="px-4 py-3">{{ __('Dial code') }}</th>
                    <th class="px-4 py-3">{{ __('SMS contact') }}</th>
                    <th class="px-4 py-3">{{ __('Agents') }}</th>
                    <th class="px-4 py-3">{{ __('Clients') }}</th>
                    <th class="px-4 py-3">{{ __('Status') }}</th>
                    @if($isAdmin)
                    <th class="px-4 py-3 text-right">{{ __('Actions') }}</th>
                    @endif
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($countries as $country)
                @php $payload = $country->only(['id', 'name', 'code', 'currency', 'phone_code', 'contact_phone', 'is_active']); @endphp
                <tr class="{{ $country->is_active ? '' : 'bg-gray-50/60' }}">
                    <td class="px-4 py-4 text-sm">
                        <div class="flex items-center gap-3">
                            <span class="inline-flex items-center justify-center w-9 h-7 rounded bg-navy-50 text-navy-700 text-xs font-bold">{{ $country->code }}</span>
                            <span class="font-medium text-gray-900">{{ $country->name }}</span>
                        </div>
                    </td>
                    <td class="px-4 py-4 text-sm text-gray-700">{{ $country->currency }}</td>
                    <td class="px-4 py-4 text-sm text-gray-700">{{ $country->phone_code ? '+' . $country->phone_code : '—' }}</td>
                    <td class="px-4 py-4 text-sm">
                        <span class="text-gray-900">{{ $country->effective_contact ?: '—' }}</span>
                        @unless($country->contact_phone)
                            <span class="ml-1 text-xs text-gray-400">({{ __('auto') }})</span>
                        @endunless
                    </td>
                    <td class="px-4 py-4 text-sm text-gray-700">{{ $country->agents_count }}</td>
                    <td class="px-4 py-4 text-sm text-gray-700">{{ $country->clients_count }}</td>
                    <td class="px-4 py-4 text-sm">
                        @if($country->is_active)
                            <span class="px-2 py-0.5 rounded-full text-xs font-semibold bg-green-100 text-green-700">{{ __('Active') }}</span>
                        @else
                            <span class="px-2 py-0.5 rounded-full text-xs font-semibold bg-gray-200 text-gray-600">{{ __('Inactive') }}</span>
                        @endif
                    </td>
                    @if($isAdmin)
                    <td class="px-4 py-4 text-right text-sm font-medium">
                        <button onclick='editCountry(@json($payload))' class="text-indigo-600 hover:text-indigo-900 mr-2">{{ __('Edit') }}</button>
                        <button onclick='toggleCountry(@json($payload))' class="text-gray-600 hover:text-gray-900 mr-2">{{ $country->is_active ? __('Deactivate') : __('Activate') }}</button>
                        <button onclick="deleteCountry({{ $country->id }})" class="text-red-600 hover:text-red-900">{{ __('Delete') }}</button>
                    </td>
                    @endif
                </tr>
                @empty
                <tr><td colspan="8" class="px-6 py-8 text-center text-sm text-gray-500">{{ __('No country yet.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<p class="text-xs text-gray-500 px-1">
    {{ __('SMS contact: the number shown to clients of this country after a transaction. If empty (auto), the phone of the country admin, then of an active agent, then the company number is used.') }}
</p>

@if($isAdmin)
<div id="countryModal" class="fixed inset-0 z-50 hidden overflow-y-auto" role="dialog" aria-modal="true">
    <div class="flex items-center justify-center min-h-screen px-4">
        <div class="fixed inset-0 bg-gray-500 bg-opacity-75" onclick="closeCountryModal()"></div>
        <div class="relative bg-white rounded-lg shadow-xl w-full max-w-lg overflow-hidden">
            <div class="px-6 pt-5 pb-4">
                <h3 class="text-lg font-medium text-gray-900" id="countryModalTitle">{{ __('Country') }}</h3>
                <form id="countryForm" class="mt-4 space-y-4" onsubmit="event.preventDefault(); saveCountry();">
                    <input type="hidden" id="countryId">
                    <div>
                        <label class="block text-sm font-medium text-gray-700">{{ __('Name') }}</label>
                        <input type="text" id="c_name" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm border p-2" placeholder="Sénégal" required>
                    </div>
                    <div class="grid grid-cols-3 gap-3">
                        <div>
                            <label class="block text-sm font-medium text-gray-700">{{ __('ISO code') }}</label>
                            <input type="text" id="c_code" maxlength="2" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm border p-2 uppercase" placeholder="SN" required>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700">{{ __('Currency') }}</label>
                            <input type="text" id="c_currency" maxlength="3" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm border p-2 uppercase" placeholder="XOF" required>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700">{{ __('Dial code') }}</label>
                            <div class="mt-1 flex rounded-md border border-gray-300 shadow-sm">
                                <span class="px-2 flex items-center text-gray-500 bg-gray-50 border-r border-gray-300 rounded-l-md">+</span>
                                <input type="text" id="c_phone_code" inputmode="numeric" maxlength="4" class="block w-full p-2 rounded-r-md" placeholder="221">
                            </div>
                        </div>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700">{{ __('SMS contact') }} <span class="text-gray-400 font-normal">({{ __('optional') }})</span></label>
                        <input type="tel" id="c_contact_phone" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm border p-2" placeholder="+221 77 123 45 67">
                        <p class="mt-1 text-xs text-gray-500">{{ __('Leave empty to use the phone of the country admin or agent.') }}</p>
                    </div>
                    <label class="flex items-center gap-2">
                        <input type="checkbox" id="c_is_active" class="accent-orange-600 w-4 h-4" checked>
                        <span class="text-sm text-gray-700">{{ __('Active: offered as destination and for client sign-up') }}</span>
                    </label>
                    <p id="countryError" class="hidden text-sm text-red-600"></p>
                </form>
            </div>
            <div class="bg-gray-50 px-6 py-3 flex flex-col-reverse sm:flex-row sm:justify-end gap-2">
                <button type="button" onclick="closeCountryModal()" class="rounded-md border border-gray-300 px-4 py-2 bg-white text-sm font-medium text-gray-700 hover:bg-gray-50">{{ __('Cancel') }}</button>
                <button type="button" onclick="saveCountry()" class="rounded-md px-4 py-2 bg-primary text-sm font-medium text-white hover:bg-primary-600">{{ __('Save') }}</button>
            </div>
        </div>
    </div>
</div>
@endif
@endsection

@if($isAdmin)
@push('scripts')
<script>
    const COUNTRIES_URL = "{{ url('/settings/countries') }}";
    const CSRF = document.querySelector('meta[name="csrf-token"]').content;

    async function countryRequest(method, url, body) {
        const res = await fetch(url, {
            method,
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF },
            body: body ? JSON.stringify(body) : undefined,
        });
        const data = await res.json().catch(() => ({}));
        if (!res.ok) {
            const first = data.errors ? Object.values(data.errors)[0][0] : null;
            throw new Error(first || data.message || 'Erreur');
        }
        return data;
    }

    function openCountryModal() {
        document.getElementById('countryForm').reset();
        document.getElementById('countryId').value = '';
        document.getElementById('c_is_active').checked = true;
        document.getElementById('countryError').classList.add('hidden');
        document.getElementById('countryModalTitle').textContent = @json(__('Add country'));
        document.getElementById('countryModal').classList.remove('hidden');
    }

    function editCountry(c) {
        openCountryModal();
        document.getElementById('countryModalTitle').textContent = @json(__('Edit country'));
        document.getElementById('countryId').value = c.id;
        document.getElementById('c_name').value = c.name;
        document.getElementById('c_code').value = c.code;
        document.getElementById('c_currency').value = c.currency;
        document.getElementById('c_phone_code').value = c.phone_code || '';
        document.getElementById('c_contact_phone').value = c.contact_phone || '';
        document.getElementById('c_is_active').checked = !!c.is_active;
    }

    function closeCountryModal() {
        document.getElementById('countryModal').classList.add('hidden');
    }

    async function saveCountry() {
        const id = document.getElementById('countryId').value;
        const payload = {
            name: document.getElementById('c_name').value,
            code: document.getElementById('c_code').value,
            currency: document.getElementById('c_currency').value,
            phone_code: document.getElementById('c_phone_code').value,
            contact_phone: document.getElementById('c_contact_phone').value,
            is_active: document.getElementById('c_is_active').checked,
        };
        try {
            await countryRequest(id ? 'PUT' : 'POST', id ? `${COUNTRIES_URL}/${id}` : COUNTRIES_URL, payload);
            window.location.reload();
        } catch (e) {
            const el = document.getElementById('countryError');
            el.textContent = e.message;
            el.classList.remove('hidden');
        }
    }

    async function toggleCountry(c) {
        try {
            await countryRequest('PUT', `${COUNTRIES_URL}/${c.id}`, { ...c, is_active: !c.is_active });
            window.location.reload();
        } catch (e) { alert(e.message); }
    }

    async function deleteCountry(id) {
        if (!confirm(@json(__('Delete this country?')))) return;
        try {
            await countryRequest('DELETE', `${COUNTRIES_URL}/${id}`);
            window.location.reload();
        } catch (e) { alert(e.message); }
    }
</script>
@endpush
@endif
