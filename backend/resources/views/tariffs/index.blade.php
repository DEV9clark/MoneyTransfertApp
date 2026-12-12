@extends('layouts.app')

@section('title', __('Tariff Management'))
@section('header', __('Tariffs by corridor'))

@php
    $kindLabels = ['' => __('All modes'), 'cash_pickup' => __('Agency cash'), 'mobile_money' => __('Mobile money')];
    $typeLabels = ['send' => __('Sending'), 'withdraw' => __('Withdrawal')];
    $countryList = $countries->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'code' => $c->code])->values();
    $corridorList = $corridors->map(fn ($c) => ['origin_id' => optional($c['origin'])->id, 'destination_id' => optional($c['destination'])->id,
        'label' => optional($c['origin'])->name . ' → ' . optional($c['destination'])->name])->values();
    $jsTexts = [
        'addRange' => __('Add range'), 'editRange' => __('Edit range'), 'newCorridor' => __('New corridor'),
        'confirmDelete' => __('Delete this range?'), 'confirmClose' => __('Close this corridor? All its ranges are deleted and transfers on it are refused.'),
        'copyFrom' => __('Copy the grid of'), 'general' => __('General grid'),
    ];
@endphp

@section('content')
<div class="bg-white rounded-xl shadow-sm p-4 sm:p-6 mb-6">
    <div class="flex flex-wrap gap-3 justify-between items-start">
        <div class="max-w-3xl">
            <h2 class="text-lg font-semibold text-gray-800">{{ __('Corridors') }} ({{ $corridors->count() }})</h2>
            <p class="text-sm text-gray-500 mt-1">{{ __('Each corridor (sending country → destination country) has its own ranges: sending fee paid by the sender, and optional withdrawal fee deducted from the amount received. A range can target agency cash or mobile money; otherwise it applies to all modes. A corridor without sending ranges is closed: transfers on it are refused.') }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <form method="GET" class="flex items-center">
                <select name="origin" onchange="this.form.submit()" class="border border-gray-300 rounded-md p-2 text-sm">
                    <option value="">{{ __('All sending countries') }}</option>
                    @foreach($countries as $c)
                        <option value="{{ $c->id }}" {{ (string) request('origin') === (string) $c->id ? 'selected' : '' }}>{{ $c->name }}</option>
                    @endforeach
                </select>
            </form>
            <button onclick="openTariffModal(null, null, null, true)" class="bg-primary hover:bg-primary-600 text-white font-medium py-2 px-4 rounded-lg transition-colors flex items-center">
                <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"></path></svg>
                {{ __('New corridor') }}
            </button>
        </div>
    </div>
</div>

@forelse($corridors as $c)
@php $o = $c['origin']; $d = $c['destination']; @endphp
<div class="bg-white rounded-xl shadow-sm overflow-hidden mb-6">
    <div class="px-4 sm:px-6 py-3 border-b border-gray-100 flex flex-wrap gap-3 justify-between items-center">
        <div class="flex items-center gap-2">
            <span class="inline-flex items-center justify-center px-2 h-7 rounded bg-navy-50 text-navy-700 text-xs font-bold">{{ optional($o)->code }}</span>
            <svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3"></path></svg>
            <span class="inline-flex items-center justify-center px-2 h-7 rounded bg-orange-50 text-orange-700 text-xs font-bold">{{ optional($d)->code }}</span>
            <h3 class="text-base font-semibold text-gray-800 ml-1">{{ optional($o)->name }} → {{ optional($d)->name }}</h3>
            @if($c['open'])
                <span class="px-2 py-0.5 rounded-full text-xs font-semibold bg-green-100 text-green-700">{{ __('Open') }}</span>
            @else
                <span class="px-2 py-0.5 rounded-full text-xs font-semibold bg-red-100 text-red-700">{{ __('Closed: no sending range') }}</span>
            @endif
        </div>
        <div class="flex flex-wrap gap-3 text-sm font-medium">
            <button onclick="openTariffModal(null, {{ optional($o)->id }}, {{ optional($d)->id }})" class="text-primary hover:text-primary-700">+ {{ __('Add range') }}</button>
            <button onclick="openCopyModal({{ optional($o)->id }}, {{ optional($d)->id }}, @json(optional($o)->name . ' → ' . optional($d)->name))" class="text-indigo-600 hover:text-indigo-900">{{ __('Copy to…') }}</button>
            <button onclick="closeCorridor({{ optional($o)->id }}, {{ optional($d)->id }})" class="text-red-600 hover:text-red-800">{{ __('Close') }}</button>
        </div>
    </div>
    @include('tariffs._rows', ['rows' => $c['rows']])
</div>
@empty
<div class="bg-white rounded-xl shadow-sm p-8 text-center text-gray-500 mb-6">
    {{ __('No corridor yet: all transfers are refused.') }}
    @if($general->isNotEmpty())
        <p class="mt-2 text-sm">{{ __('Open the planned corridors from the general grid with:') }} <code class="font-mono bg-gray-100 px-2 py-0.5 rounded">php artisan tariffs:open-corridors</code></p>
    @endif
</div>
@endforelse

@if($general->isNotEmpty())
<div class="bg-white rounded-xl shadow-sm overflow-hidden mb-6 border border-dashed border-gray-300">
    <div class="px-4 sm:px-6 py-3 border-b border-gray-100 flex flex-wrap gap-3 justify-between items-center">
        <div>
            <h3 class="text-base font-semibold text-gray-700">{{ __('General grid (template)') }}</h3>
            <p class="text-xs text-gray-500">{{ __('Not applied to transfers: use it as a template to copy into corridors.') }}</p>
        </div>
        <div class="flex flex-wrap gap-3 text-sm font-medium">
            <button onclick="openTariffModal(null, null, null)" class="text-primary hover:text-primary-700">+ {{ __('Add range') }}</button>
            <button onclick="openCopyModal(null, null, @json(__('General grid')))" class="text-indigo-600 hover:text-indigo-900">{{ __('Copy to…') }}</button>
        </div>
    </div>
    @include('tariffs._rows', ['rows' => $general])
</div>
@endif

{{-- Tranche : ajout / modification --}}
<div id="tariffModal" class="fixed inset-0 z-50 hidden overflow-y-auto" role="dialog" aria-modal="true">
    <div class="flex items-center justify-center min-h-screen px-4">
        <div class="fixed inset-0 bg-gray-500 bg-opacity-75" onclick="closeModal('tariffModal')"></div>
        <div class="relative bg-white rounded-lg shadow-xl w-full max-w-lg overflow-hidden">
            <form onsubmit="event.preventDefault(); saveTariff();">
                <div class="px-6 pt-5 pb-4 space-y-4">
                    <h3 class="text-lg font-medium text-gray-900" id="tariffModalTitle"></h3>
                    <input type="hidden" id="tariffId">
                    <div id="corridor_fields" class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-sm font-medium text-gray-700">{{ __('Sending country') }}</label>
                            <select id="origin_country_id" class="mt-1 block w-full border border-gray-300 rounded-md shadow-sm p-2"></select>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700">{{ __('Destination country') }}</label>
                            <select id="destination_country_id" class="mt-1 block w-full border border-gray-300 rounded-md shadow-sm p-2"></select>
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-sm font-medium text-gray-700">{{ __('Type') }}</label>
                            <select id="type" class="mt-1 block w-full border border-gray-300 rounded-md shadow-sm p-2">
                                <option value="send">{{ __('Sending (paid by the sender)') }}</option>
                                <option value="withdraw">{{ __('Withdrawal (deducted from the amount received)') }}</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700">{{ __('Receiving mode') }}</label>
                            <select id="payout_kind" class="mt-1 block w-full border border-gray-300 rounded-md shadow-sm p-2">
                                @foreach($kindLabels as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700">{{ __('Min Amount') }}</label>
                            <input type="number" step="1" min="0" id="min_amount" required class="mt-1 block w-full border border-gray-300 rounded-md shadow-sm p-2">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700">{{ __('Max Amount') }}</label>
                            <input type="number" step="1" min="0" id="max_amount" placeholder="∞" class="mt-1 block w-full border border-gray-300 rounded-md shadow-sm p-2">
                        </div>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700">{{ __('Fee mode') }}</label>
                        <div class="mt-1 grid grid-cols-2 gap-2">
                            <label class="flex items-center gap-2 border rounded-md p-2 cursor-pointer">
                                <input type="radio" class="accent-orange-600" name="fee_type" value="percent" checked onchange="toggleFeeMode()">
                                <span class="text-sm">{{ __('Percentage') }} (%)</span>
                            </label>
                            <label class="flex items-center gap-2 border rounded-md p-2 cursor-pointer">
                                <input type="radio" class="accent-orange-600" name="fee_type" value="fixed" onchange="toggleFeeMode()">
                                <span class="text-sm">{{ __('Fixed value') }} (XOF)</span>
                            </label>
                        </div>
                    </div>
                    <div id="fee_percent_group">
                        <label class="block text-sm font-medium text-gray-700">{{ __('Fee percentage') }} (%)</label>
                        <input type="number" step="0.01" min="0.01" max="100" id="fee_percent" class="mt-1 block w-full border border-gray-300 rounded-md shadow-sm p-2" placeholder="2.5">
                    </div>
                    <div id="fee_amount_group" class="hidden">
                        <label class="block text-sm font-medium text-gray-700">{{ __('Fee Amount') }} (XOF)</label>
                        <input type="number" step="1" min="0" id="fee_amount" class="mt-1 block w-full border border-gray-300 rounded-md shadow-sm p-2">
                    </div>
                    <p id="tariffError" class="hidden text-sm text-red-600"></p>
                </div>
                <div class="bg-gray-50 px-6 py-3 flex flex-col-reverse sm:flex-row sm:justify-end gap-2">
                    <button type="button" onclick="closeModal('tariffModal')" class="rounded-md border border-gray-300 px-4 py-2 bg-white text-sm font-medium text-gray-700 hover:bg-gray-50">{{ __('Cancel') }}</button>
                    <button class="rounded-md px-4 py-2 bg-primary text-sm font-medium text-white hover:bg-primary-600">{{ __('Save') }}</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- Copie d'une grille vers d'autres corridors --}}
<div id="copyModal" class="fixed inset-0 z-50 hidden overflow-y-auto" role="dialog" aria-modal="true">
    <div class="flex items-center justify-center min-h-screen px-4">
        <div class="fixed inset-0 bg-gray-500 bg-opacity-75" onclick="closeModal('copyModal')"></div>
        <div class="relative bg-white rounded-lg shadow-xl w-full max-w-lg overflow-hidden">
            <form onsubmit="event.preventDefault(); saveCopy();">
                <div class="px-6 pt-5 pb-4 space-y-4">
                    <h3 class="text-lg font-medium text-gray-900">{{ __('Copy the grid of') }} <span id="copySourceLabel" class="text-primary"></span></h3>
                    <p class="text-sm text-gray-500">{{ __('Choose the target corridors. Their ranges are created identically; adjust the percentages afterwards.') }}</p>
                    <div id="copyTargets" class="space-y-2 max-h-60 overflow-y-auto"></div>
                    <button type="button" onclick="addCopyTarget()" class="text-sm text-primary font-medium">+ {{ __('Add a corridor') }}</button>
                    <label class="flex items-center gap-2"><input type="checkbox" id="copyReplace" class="accent-orange-600 w-4 h-4">
                        <span class="text-sm text-gray-700">{{ __('Replace the grid of corridors already configured') }}</span></label>
                    <p id="copyError" class="hidden text-sm text-red-600"></p>
                </div>
                <div class="bg-gray-50 px-6 py-3 flex flex-col-reverse sm:flex-row sm:justify-end gap-2">
                    <button type="button" onclick="closeModal('copyModal')" class="rounded-md border border-gray-300 px-4 py-2 bg-white text-sm font-medium text-gray-700 hover:bg-gray-50">{{ __('Cancel') }}</button>
                    <button class="rounded-md px-4 py-2 bg-primary text-sm font-medium text-white hover:bg-primary-600">{{ __('Copy') }}</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    const TARIFFS_URL = "{{ url('/tariffs') }}";
    const COUNTRIES = @json($countryList);
    const T = @json($jsTexts);
    let copySource = { origin: null, destination: null };

    function countryOptions(select, selected) {
        select.innerHTML = COUNTRIES.map(c => `<option value="${c.id}">${c.name}</option>`).join('');
        if (selected) select.value = selected;
    }

    async function tariffRequest(method, url, body) {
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

    function closeModal(id) { document.getElementById(id).classList.add('hidden'); }

    function toggleFeeMode() {
        const percent = document.querySelector('input[name="fee_type"]:checked').value === 'percent';
        document.getElementById('fee_percent_group').classList.toggle('hidden', !percent);
        document.getElementById('fee_amount_group').classList.toggle('hidden', percent);
    }

    // t = tranche existante ; originId/destinationId = corridor ; newCorridor = choix libre des pays
    function openTariffModal(t = null, originId = null, destinationId = null, newCorridor = false) {
        document.getElementById('tariffError').classList.add('hidden');
        document.getElementById('tariffId').value = t ? t.id : '';
        document.getElementById('tariffModalTitle').textContent = t ? T.editRange : (newCorridor ? T.newCorridor : T.addRange);

        const o = t ? t.origin_country_id : originId;
        const d = t ? t.destination_country_id : destinationId;
        const isGeneral = !newCorridor && !o;
        document.getElementById('corridor_fields').classList.toggle('hidden', isGeneral);
        const os = document.getElementById('origin_country_id'), ds = document.getElementById('destination_country_id');
        countryOptions(os, o); countryOptions(ds, d);
        os.disabled = ds.disabled = !newCorridor; // les pays d'un corridor existant ne changent pas
        os.dataset.general = ds.dataset.general = isGeneral ? '1' : '';

        document.getElementById('type').value = t ? t.type : 'send';
        document.getElementById('payout_kind').value = t ? (t.payout_kind || '') : '';
        document.getElementById('min_amount').value = t ? t.min_amount : (newCorridor || !o ? 1 : '');
        document.getElementById('max_amount').value = t && t.max_amount !== null ? t.max_amount : '';
        document.querySelector(`input[name="fee_type"][value="${t ? t.fee_type : 'percent'}"]`).checked = true;
        document.getElementById('fee_percent').value = t && t.fee_percent !== null ? t.fee_percent : '';
        document.getElementById('fee_amount').value = t ? t.fee_amount : '';
        toggleFeeMode();
        document.getElementById('tariffModal').classList.remove('hidden');
    }
    const editTariff = (t) => openTariffModal(t);

    async function saveTariff() {
        const id = document.getElementById('tariffId').value;
        const os = document.getElementById('origin_country_id');
        const general = os.dataset.general === '1';
        const payload = {
            origin_country_id: general ? null : os.value,
            destination_country_id: general ? null : document.getElementById('destination_country_id').value,
            type: document.getElementById('type').value,
            payout_kind: document.getElementById('payout_kind').value || null,
            min_amount: document.getElementById('min_amount').value,
            max_amount: document.getElementById('max_amount').value || null,
            fee_type: document.querySelector('input[name="fee_type"]:checked').value,
            fee_percent: document.getElementById('fee_percent').value || null,
            fee_amount: document.getElementById('fee_amount').value || null,
        };
        try {
            await tariffRequest(id ? 'PUT' : 'POST', id ? `${TARIFFS_URL}/${id}` : TARIFFS_URL, payload);
            window.location.reload();
        } catch (e) {
            const el = document.getElementById('tariffError'); el.textContent = e.message; el.classList.remove('hidden');
        }
    }

    async function deleteTariff(id) {
        if (!confirm(T.confirmDelete)) return;
        try { await tariffRequest('DELETE', `${TARIFFS_URL}/${id}`); window.location.reload(); } catch (e) { alert(e.message); }
    }

    async function closeCorridor(originId, destinationId) {
        if (!confirm(T.confirmClose)) return;
        try {
            await tariffRequest('POST', `${TARIFFS_URL}/close-corridor`, { origin_id: originId, destination_id: destinationId });
            window.location.reload();
        } catch (e) { alert(e.message); }
    }

    function addCopyTarget(originId = null, destinationId = null) {
        const row = document.createElement('div');
        row.className = 'flex items-center gap-2';
        row.innerHTML = `<select class="copy-o flex-1 border border-gray-300 rounded-md p-2 text-sm"></select>
            <span class="text-gray-400">→</span>
            <select class="copy-d flex-1 border border-gray-300 rounded-md p-2 text-sm"></select>
            <button type="button" class="text-red-500 px-2" title="✕">✕</button>`;
        countryOptions(row.querySelector('.copy-o'), originId);
        countryOptions(row.querySelector('.copy-d'), destinationId);
        row.querySelector('button').onclick = () => row.remove();
        document.getElementById('copyTargets').appendChild(row);
    }

    function openCopyModal(originId, destinationId, label) {
        copySource = { origin: originId, destination: destinationId };
        document.getElementById('copySourceLabel').textContent = label;
        document.getElementById('copyTargets').innerHTML = '';
        document.getElementById('copyError').classList.add('hidden');
        document.getElementById('copyReplace').checked = false;
        // Suggestion : le sens inverse du corridor
        if (originId && destinationId) addCopyTarget(destinationId, originId); else addCopyTarget();
        document.getElementById('copyModal').classList.remove('hidden');
    }

    async function saveCopy() {
        const targets = [...document.querySelectorAll('#copyTargets > div')].map(r => ({
            origin_id: r.querySelector('.copy-o').value, destination_id: r.querySelector('.copy-d').value,
        }));
        try {
            const data = await tariffRequest('POST', `${TARIFFS_URL}/copy`, {
                from_origin_id: copySource.origin, from_destination_id: copySource.destination,
                targets, replace: document.getElementById('copyReplace').checked,
            });
            alert(data.message);
            window.location.reload();
        } catch (e) {
            const el = document.getElementById('copyError'); el.textContent = e.message; el.classList.remove('hidden');
        }
    }
</script>
@endpush
