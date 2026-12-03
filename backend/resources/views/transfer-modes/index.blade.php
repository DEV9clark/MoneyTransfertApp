@extends('layouts.app')

@section('title', __('Transfer modes'))
@section('header', __('Transfer modes'))

@php
    $providerNames = ['nisis' => "NISI'S Direct", 'bictorys' => 'Bictorys', 'feexpay' => 'FeexPay'];
    $kindLabels = ['cash_pickup' => __('Agency cash'), 'mobile_money' => __('Mobile money'), 'card' => __('Bank card')];
    $kindColors = ['cash_pickup' => 'bg-navy-100 text-navy-700', 'mobile_money' => 'bg-orange-100 text-orange-700', 'card' => 'bg-gray-100 text-gray-700'];
    $jsTexts = [
        'add' => __('Add mode'), 'edit' => __('Edit mode'), 'confirmDelete' => __('Delete this mode?'),
        'confirmCash' => __('The recipient will withdraw in agency. Send a new withdrawal code by SMS?'),
        'confirmForce' => __('A payout is awaiting confirmation. Check the aggregator dashboard first: force a new attempt?'),
    ];
@endphp

@section('content')
{{-- Connecteurs --}}
<div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6">
    @foreach($providerNames as $key => $name)
        @php $p = $providers[$key] ?? ['configured' => false, 'sandbox' => false]; @endphp
        <div class="bg-white rounded-xl shadow-sm p-5">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <p class="text-lg font-semibold text-gray-900">{{ $name }}</p>
                    <p class="text-sm text-gray-500 mt-1">
                        @if($key === 'nisis') {{ __('Cash in agency with payment and withdrawal codes.') }}
                        @elseif($key === 'bictorys') {{ __('Wave, Orange Money, MTN, Moov, cards.') }}
                        @else {{ __('Free Money (Mixx), Moov, MTN, Togocom, Celtiis…') }}
                        @endif
                    </p>
                </div>
                @if($p['configured'])
                    <span class="px-2 py-0.5 rounded-full text-xs font-semibold bg-green-100 text-green-700 whitespace-nowrap">{{ $key === 'nisis' ? __('Active') : ($p['sandbox'] ? __('Sandbox') : __('Live')) }}</span>
                @else
                    <span class="px-2 py-0.5 rounded-full text-xs font-semibold bg-gray-200 text-gray-600 whitespace-nowrap">{{ __('Keys missing') }}</span>
                @endif
            </div>
            @if($key !== 'nisis')
                <p class="mt-3 text-xs text-gray-500 break-all">{{ __('Webhook') }} : <span class="font-mono text-gray-700">{{ url('/api/webhooks/payments/' . $key) }}</span></p>
                @unless($p['configured'])
                    <p class="mt-1 text-xs text-orange-700">{{ $key === 'bictorys' ? 'BICTORYS_API_KEY, BICTORYS_PRIVATE_KEY, BICTORYS_MERCHANT_SECRET_CODE' : 'FEEXPAY_API_KEY, FEEXPAY_SHOP_ID' }} → backend/.env</p>
                @endunless
            @endif
        </div>
    @endforeach
</div>

{{-- Versements à traiter --}}
@if($failedPayouts->isNotEmpty())
<div class="bg-white rounded-xl shadow-sm overflow-hidden mb-6 border border-orange-200">
    <div class="px-4 sm:px-6 py-4 border-b border-orange-100 bg-orange-50">
        <h2 class="text-lg font-semibold text-orange-900">{{ __('Payouts to handle') }} ({{ $failedPayouts->count() }})</h2>
        <p class="text-sm text-orange-800">{{ __('Failed or unconfirmed mobile money payouts. Retry, or switch to agency pickup (a new withdrawal code is sent by SMS).') }}</p>
    </div>
    <div class="overflow-x-auto">
        <table class="rt w-full whitespace-nowrap">
            <thead>
                <tr class="bg-gray-50 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">
                    <th class="px-4 py-3">{{ __('Reference') }}</th>
                    <th class="px-4 py-3">{{ __('Recipient') }}</th>
                    <th class="px-4 py-3 text-right">{{ __('Amount') }}</th>
                    <th class="px-4 py-3">{{ __('Status') }}</th>
                    <th class="px-4 py-3 text-right">{{ __('Actions') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @foreach($failedPayouts as $t)
                <tr>
                    <td class="px-4 py-3 text-sm"><span class="font-mono font-medium">{{ $t->reference }}</span>
                        <span class="block text-xs text-gray-400">{{ optional($t->created_at)->format('d/m/Y H:i') }}</span></td>
                    <td class="px-4 py-3 text-sm">{{ $t->recipient_name }}
                        <span class="block text-xs text-gray-500">{{ optional($t->payoutMode)->label }} · {{ $t->payout_account }} · {{ optional($t->destinationCountry)->name }}</span></td>
                    <td class="px-4 py-3 text-sm text-right font-semibold">{{ number_format($t->amount, 0, ',', ' ') }} {{ $t->currency }}</td>
                    <td class="px-4 py-3 text-sm whitespace-normal max-w-xs">
                        @if($t->payout_status === 'failed')
                            <span class="px-2 py-0.5 rounded-full text-xs font-semibold bg-red-100 text-red-700">{{ __('Failed') }}</span>
                        @else
                            <span class="px-2 py-0.5 rounded-full text-xs font-semibold bg-yellow-100 text-yellow-800">{{ __('Awaiting confirmation') }}</span>
                        @endif
                        <span class="block text-xs text-gray-500 mt-1">{{ $t->payout_error }} ({{ $t->payout_attempts }} {{ __('attempt(s)') }})</span>
                    </td>
                    <td class="px-4 py-3 text-right text-sm font-medium">
                        <button onclick="payoutAction('{{ $t->uuid }}', 'retry', {{ $t->payout_status === 'processing' ? 'true' : 'false' }})" class="text-indigo-600 hover:text-indigo-900 mr-2">{{ __('Retry') }}</button>
                        @if($t->payout_status === 'failed')
                        <button onclick="payoutAction('{{ $t->uuid }}', 'to-cash')" class="text-orange-600 hover:text-orange-800">{{ __('Agency pickup') }}</button>
                        @endif
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endif

<p class="text-sm text-gray-600 mb-4 px-1">
    {{ __('Receiving: how the recipient gets the money in this country. In-app payment: how a client of this country pays a transfer from the app (otherwise in agency with the payment code).') }}
</p>

{{-- Modes par pays --}}
@foreach($countries as $country)
<div class="bg-white rounded-xl shadow-sm overflow-hidden mb-6 {{ $country->is_active ? '' : 'opacity-70' }}">
    <div class="px-4 sm:px-6 py-3 border-b border-gray-100 flex flex-wrap gap-3 justify-between items-center">
        <div class="flex items-center gap-3">
            <span class="inline-flex items-center justify-center w-9 h-7 rounded bg-navy-50 text-navy-700 text-xs font-bold">{{ $country->code }}</span>
            <h2 class="text-base font-semibold text-gray-800">{{ $country->name }}</h2>
            @unless($country->is_active)<span class="text-xs text-gray-400">({{ __('inactive') }})</span>@endunless
        </div>
        <button onclick="openModeModal(null, {{ $country->id }})" class="text-sm text-primary hover:text-primary-700 font-medium inline-flex items-center gap-1">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"></path></svg>
            {{ __('Add mode') }}
        </button>
    </div>
    <div class="overflow-x-auto">
        <table class="rt w-full whitespace-nowrap">
            <thead>
                <tr class="bg-gray-50 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">
                    <th class="px-3 py-2">{{ __('Mode') }}</th>
                    <th class="px-3 py-2">{{ __('Type') }}</th>
                    <th class="px-3 py-2">{{ __('Connector') }}</th>
                    <th class="px-3 py-2 text-center">{{ __('Receiving') }}</th>
                    <th class="px-3 py-2 text-center">{{ __('In-app payment') }}</th>
                    <th class="px-3 py-2">{{ __('Status') }}</th>
                    <th class="px-3 py-2 text-right">{{ __('Actions') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($country->transferModes as $m)
                @php $payload = $m->only(['id', 'country_id', 'code', 'label', 'kind', 'provider', 'channel', 'payout_enabled', 'payin_enabled', 'is_active', 'sort_order']); @endphp
                <tr class="{{ $m->is_active ? '' : 'bg-gray-50/60 text-gray-400' }}">
                    <td class="px-3 py-2 text-sm">
                        <div class="flex items-center gap-3">
                            @include('partials.mode-logo', ['mode' => $m])
                            <div><span class="font-medium text-gray-900">{{ $m->label }}</span>
                                <span class="block text-xs text-gray-400 font-mono">{{ $m->code }}</span></div>
                        </div>
                    </td>
                    <td class="px-3 py-2 text-sm"><span class="px-2 py-0.5 rounded-full text-xs font-semibold {{ $kindColors[$m->kind] ?? '' }}">{{ $kindLabels[$m->kind] ?? $m->kind }}</span></td>
                    <td class="px-3 py-2 text-sm text-gray-700">{{ $providerNames[$m->provider] ?? $m->provider }}
                        @if($m->channel)<span class="block text-xs text-gray-400 font-mono">{{ $m->channel }}</span>@endif
                        @if($m->provider !== 'nisis' && !($providers[$m->provider]['configured'] ?? false))
                            <span class="block text-xs text-orange-600">{{ __('Keys missing') }}</span>
                        @endif
                    </td>
                    <td class="px-3 py-2 text-sm text-center">
                        <button onclick='toggleMode(@json($payload), "payout_enabled")' title="{{ __('Receiving') }}"
                            class="w-10 h-6 rounded-full relative transition-colors {{ $m->payout_enabled ? 'bg-green-500' : 'bg-gray-300' }}" {{ $m->kind === 'card' ? 'disabled' : '' }}>
                            <span class="absolute top-0.5 w-5 h-5 bg-white rounded-full shadow transition-all {{ $m->payout_enabled ? 'left-[1.1rem]' : 'left-0.5' }}"></span>
                        </button>
                    </td>
                    <td class="px-3 py-2 text-sm text-center">
                        <button onclick='toggleMode(@json($payload), "payin_enabled")' title="{{ __('In-app payment') }}"
                            class="w-10 h-6 rounded-full relative transition-colors {{ $m->payin_enabled ? 'bg-green-500' : 'bg-gray-300' }}" {{ $m->provider === 'nisis' ? 'disabled' : '' }}>
                            <span class="absolute top-0.5 w-5 h-5 bg-white rounded-full shadow transition-all {{ $m->payin_enabled ? 'left-[1.1rem]' : 'left-0.5' }}"></span>
                        </button>
                    </td>
                    <td class="px-3 py-2 text-sm">
                        @if($m->is_active)
                            <span class="px-2 py-0.5 rounded-full text-xs font-semibold bg-green-100 text-green-700">{{ __('Active') }}</span>
                        @else
                            <span class="px-2 py-0.5 rounded-full text-xs font-semibold bg-gray-200 text-gray-600">{{ __('Inactive') }}</span>
                        @endif
                    </td>
                    <td class="px-3 py-2 text-right text-sm font-medium">
                        <button onclick='openModeModal(@json($payload))' class="text-indigo-600 hover:text-indigo-900 mr-2">{{ __('Edit') }}</button>
                        <button onclick='toggleMode(@json($payload), "is_active")' class="text-gray-600 hover:text-gray-900 mr-2">{{ $m->is_active ? __('Deactivate') : __('Activate') }}</button>
                        <button onclick="deleteMode({{ $m->id }})" class="text-red-600 hover:text-red-900">{{ __('Delete') }}</button>
                    </td>
                </tr>
                @empty
                <tr><td colspan="7" class="px-6 py-6 text-center text-sm text-gray-500">{{ __('No mode: transfers to this country are not possible.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endforeach

{{-- Ajout / modification --}}
<div id="modeModal" class="fixed inset-0 z-50 hidden overflow-y-auto" role="dialog" aria-modal="true">
    <div class="flex items-center justify-center min-h-screen px-4">
        <div class="fixed inset-0 bg-gray-500 bg-opacity-75" onclick="closeModeModal()"></div>
        <div class="relative bg-white rounded-lg shadow-xl w-full max-w-lg overflow-hidden">
            <form onsubmit="event.preventDefault(); saveMode();">
                <div class="px-6 pt-5 pb-4 space-y-4">
                    <h3 class="text-lg font-medium text-gray-900" id="modeModalTitle"></h3>
                    <input type="hidden" id="m_id">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700">{{ __('Country') }}</label>
                            <select id="m_country" class="mt-1 block w-full border border-gray-300 rounded-md shadow-sm p-2">
                                @foreach($countries as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700">{{ __('Name shown in the app') }}</label>
                            <input id="m_label" required maxlength="60" class="mt-1 block w-full border border-gray-300 rounded-md shadow-sm p-2" placeholder="Wave">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700">{{ __('Type') }}</label>
                            <select id="m_kind" onchange="syncModeForm()" class="mt-1 block w-full border border-gray-300 rounded-md shadow-sm p-2">
                                <option value="cash_pickup">{{ __('Agency cash') }}</option>
                                <option value="mobile_money">{{ __('Mobile money') }}</option>
                                <option value="card">{{ __('Bank card') }}</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700">{{ __('Connector') }}</label>
                            <select id="m_provider" onchange="syncModeForm()" class="mt-1 block w-full border border-gray-300 rounded-md shadow-sm p-2">
                                @foreach($providerNames as $key => $name)<option value="{{ $key }}">{{ $name }}</option>@endforeach
                            </select>
                        </div>
                        <div id="m_channel_group">
                            <label class="block text-sm font-medium text-gray-700">{{ __('Network code') }}</label>
                            <input id="m_channel" list="m_channels" class="mt-1 block w-full border border-gray-300 rounded-md shadow-sm p-2 font-mono" placeholder="wave_money">
                            <datalist id="m_channels"></datalist>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700">{{ __('Internal code') }}</label>
                            <input id="m_code" required maxlength="40" class="mt-1 block w-full border border-gray-300 rounded-md shadow-sm p-2 font-mono" placeholder="wave">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700">{{ __('Display order') }}</label>
                            <input id="m_sort" type="number" min="0" max="999" value="0" class="mt-1 block w-full border border-gray-300 rounded-md shadow-sm p-2">
                        </div>
                    </div>
                    <div class="space-y-2">
                        <label class="flex items-center gap-2"><input type="checkbox" id="m_payout" class="accent-orange-600 w-4 h-4" checked>
                            <span class="text-sm text-gray-700">{{ __('Receiving: the recipient can get the money this way') }}</span></label>
                        <label class="flex items-center gap-2"><input type="checkbox" id="m_payin" class="accent-orange-600 w-4 h-4">
                            <span class="text-sm text-gray-700">{{ __('In-app payment: a client of this country can pay this way') }}</span></label>
                        <label class="flex items-center gap-2"><input type="checkbox" id="m_active" class="accent-orange-600 w-4 h-4" checked>
                            <span class="text-sm text-gray-700">{{ __('Active') }}</span></label>
                    </div>
                    <p id="modeError" class="hidden text-sm text-red-600"></p>
                </div>
                <div class="bg-gray-50 px-6 py-3 flex flex-col-reverse sm:flex-row sm:justify-end gap-2">
                    <button type="button" onclick="closeModeModal()" class="rounded-md border border-gray-300 px-4 py-2 bg-white text-sm font-medium text-gray-700 hover:bg-gray-50">{{ __('Cancel') }}</button>
                    <button class="rounded-md px-4 py-2 bg-primary text-sm font-medium text-white hover:bg-primary-600">{{ __('Save') }}</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    const MODES_URL = "{{ url('/settings/transfer-modes') }}";
    const PAYOUT_URL = "{{ url('/bo-api/admin/transactions') }}";
    const CHANNELS = @json($channels);
    const T_MODES = @json($jsTexts);

    async function modeRequest(method, url, body) {
        const res = await fetch(url, {
            method,
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
            body: body ? JSON.stringify(body) : undefined,
        });
        const data = await res.json().catch(() => ({}));
        if (!res.ok) throw new Error(data.errors ? Object.values(data.errors)[0][0] : (data.message || 'Erreur'));
        return data;
    }

    function syncModeForm() {
        const provider = document.getElementById('m_provider').value;
        const nisis = provider === 'nisis';
        document.getElementById('m_channel_group').classList.toggle('hidden', nisis);
        if (nisis) {
            document.getElementById('m_kind').value = 'cash_pickup';
            document.getElementById('m_payin').checked = false;
        }
        document.getElementById('m_payin').disabled = nisis;
        document.getElementById('m_channels').innerHTML = (CHANNELS[provider] || []).map(c => `<option value="${c}">`).join('');
    }

    function openModeModal(m = null, countryId = null) {
        document.getElementById('modeError').classList.add('hidden');
        document.getElementById('modeModalTitle').textContent = m ? T_MODES.edit : T_MODES.add;
        document.getElementById('m_id').value = m ? m.id : '';
        document.getElementById('m_country').value = m ? m.country_id : countryId;
        document.getElementById('m_label').value = m ? m.label : '';
        document.getElementById('m_code').value = m ? m.code : '';
        document.getElementById('m_kind').value = m ? m.kind : 'mobile_money';
        document.getElementById('m_provider').value = m ? m.provider : 'bictorys';
        document.getElementById('m_channel').value = m ? (m.channel || '') : '';
        document.getElementById('m_sort').value = m ? m.sort_order : 0;
        document.getElementById('m_payout').checked = m ? !!m.payout_enabled : true;
        document.getElementById('m_payin').checked = m ? !!m.payin_enabled : false;
        document.getElementById('m_active').checked = m ? !!m.is_active : true;
        syncModeForm();
        document.getElementById('modeModal').classList.remove('hidden');
    }

    function closeModeModal() { document.getElementById('modeModal').classList.add('hidden'); }

    async function saveMode() {
        const id = document.getElementById('m_id').value;
        const label = document.getElementById('m_label').value;
        const payload = {
            country_id: document.getElementById('m_country').value,
            label,
            code: document.getElementById('m_code').value || label,
            kind: document.getElementById('m_kind').value,
            provider: document.getElementById('m_provider').value,
            channel: document.getElementById('m_channel').value,
            sort_order: document.getElementById('m_sort').value,
            payout_enabled: document.getElementById('m_payout').checked,
            payin_enabled: document.getElementById('m_payin').checked,
            is_active: document.getElementById('m_active').checked,
        };
        try {
            await modeRequest(id ? 'PUT' : 'POST', id ? `${MODES_URL}/${id}` : MODES_URL, payload);
            window.location.reload();
        } catch (e) {
            const el = document.getElementById('modeError');
            el.textContent = e.message;
            el.classList.remove('hidden');
        }
    }

    async function toggleMode(m, field) {
        try {
            await modeRequest('PUT', `${MODES_URL}/${m.id}`, { ...m, [field]: !m[field] });
            window.location.reload();
        } catch (e) { alert(e.message); }
    }

    async function deleteMode(id) {
        if (!confirm(T_MODES.confirmDelete)) return;
        try {
            await modeRequest('DELETE', `${MODES_URL}/${id}`);
            window.location.reload();
        } catch (e) { alert(e.message); }
    }

    async function payoutAction(uuid, action, processing = false) {
        let body = {};
        if (action === 'to-cash' && !confirm(T_MODES.confirmCash)) return;
        if (action === 'retry' && processing) {
            if (!confirm(T_MODES.confirmForce)) return;
            body = { force: true };
        }
        try {
            const data = await modeRequest('POST', `${PAYOUT_URL}/${uuid}/payout/${action}`, body);
            alert(data.message);
            window.location.reload();
        } catch (e) { alert(e.message); }
    }
</script>
@endpush
