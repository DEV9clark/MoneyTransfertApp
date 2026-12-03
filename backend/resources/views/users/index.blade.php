@extends('layouts.app')

@section('title', __('Users'))
@section('header', __('Users & country assignment'))

@section('content')
@php
    $me = auth()->user();
    $countryList = $countries->map(fn ($c) => $c->only(['id', 'name', 'code', 'currency', 'is_active']))->values();
    $jsTexts = [
        'add' => __('Add user'), 'edit' => __('Edit user'),
        'pwdNew' => __('Password'), 'pwdReset' => __('New password (optional)'),
        'pwdNewHelp' => __('At least 8 characters. Share it with the user securely.'),
        'pwdResetHelp' => __('Leave empty to keep the current password. If set, the user is signed out of the app.'),
    ];
@endphp

@if($unassigned > 0)
<div class="mb-4 rounded-lg border border-orange-200 bg-orange-50 px-4 py-3 text-sm text-orange-800 flex flex-wrap items-center justify-between gap-2">
    <span>{{ trans_choice(':count user has no country assigned.|:count users have no country assigned.', $unassigned, ['count' => $unassigned]) }}</span>
    <a href="{{ route('users.index', ['country' => 'none']) }}" class="font-medium underline">{{ __('Show them') }}</a>
</div>
@endif

<div class="bg-white rounded-xl shadow-sm overflow-hidden mb-6">
    <div class="px-4 sm:px-6 py-4 border-b border-gray-100 flex flex-wrap gap-3 justify-between items-center">
        <form method="GET" class="flex flex-wrap items-center gap-2">
            <select name="country" onchange="this.form.submit()" class="border border-gray-300 rounded-md p-2 text-sm">
                <option value="">{{ __('All countries') }}</option>
                <option value="none" {{ (request('country') === 'none') ? 'selected' : '' }}>{{ __('No country') }}</option>
                @foreach($countries as $c)
                    <option value="{{ $c->id }}" {{ ((string) request('country') === (string) $c->id) ? 'selected' : '' }}>{{ $c->name }}{{ $c->is_active ? '' : ' (' . __('inactive') . ')' }}</option>
                @endforeach
            </select>
            <select name="role" onchange="this.form.submit()" class="border border-gray-300 rounded-md p-2 text-sm">
                <option value="">{{ __('All roles') }}</option>
                <option value="admin" {{ (request('role') === 'admin') ? 'selected' : '' }}>{{ __('Administrators') }}</option>
                <option value="agent" {{ (request('role') === 'agent') ? 'selected' : '' }}>{{ __('Agents') }}</option>
            </select>
            @if(request('country') || request('role'))
                <a href="{{ route('users.index') }}" class="text-sm text-gray-500 hover:text-gray-800">{{ __('Reset') }}</a>
            @endif
        </form>
        <button onclick="openUserModal()" class="bg-primary hover:bg-primary-600 text-white font-medium py-2 px-4 rounded-lg transition-colors flex items-center">
            <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"></path></svg>
            {{ __('Add user') }}
        </button>
    </div>
    <div class="overflow-x-auto">
        <table class="rt w-full whitespace-nowrap">
            <thead>
                <tr class="bg-gray-50 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">
                    <th class="px-4 py-3">{{ __('User') }}</th>
                    <th class="px-4 py-3">{{ __('Role') }}</th>
                    <th class="px-4 py-3">{{ __('Country') }}</th>
                    <th class="px-4 py-3">{{ __('Balance') }}</th>
                    <th class="px-4 py-3">{{ __('Status') }}</th>
                    <th class="px-4 py-3 text-right">{{ __('Actions') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($users as $u)
                @php $payload = $u->only(['id', 'name', 'email', 'phone_number', 'role', 'country_id', 'is_active']); @endphp
                <tr class="{{ $u->is_active ? '' : 'bg-gray-50/60 text-gray-400' }}">
                    <td class="px-4 py-3 text-sm">
                        <div class="flex items-center gap-3">
                            <div class="rounded-full w-9 h-9 flex-shrink-0 flex items-center justify-center text-white text-sm font-bold {{ $u->isAdmin() ? 'bg-navy-600' : 'bg-primary' }}">{{ strtoupper(mb_substr($u->name, 0, 1)) }}</div>
                            <div class="min-w-0">
                                <p class="font-medium text-gray-900">{{ $u->name }} @if($u->id === $me->id)<span class="text-xs text-gray-400">({{ __('you') }})</span>@endif</p>
                                <p class="text-xs text-gray-500">{{ $u->email }}</p>
                                <p class="text-xs text-gray-500">{{ $u->phone_number ?: __('No phone') }}</p>
                            </div>
                        </div>
                    </td>
                    <td class="px-4 py-3 text-sm">
                        @if($u->isAdmin())
                            <span class="px-2 py-0.5 rounded-full text-xs font-semibold bg-navy-100 text-navy-700">{{ __('Administrator') }}</span>
                        @else
                            <span class="px-2 py-0.5 rounded-full text-xs font-semibold bg-orange-100 text-orange-700">{{ __('Agent') }}</span>
                        @endif
                    </td>
                    <td class="px-4 py-3 text-sm">
                        <select onchange="assignCountry({{ $u->id }}, this)" data-previous="{{ $u->country_id }}" aria-label="{{ __('Country') }}"
                                class="border rounded-md py-1 px-2 text-sm max-w-[11rem] {{ $u->country_id ? 'border-gray-300' : 'border-orange-300 bg-orange-50 text-orange-800' }}">
                            <option value="">— {{ __('Not assigned') }} —</option>
                            @foreach($countries as $c)
                                <option value="{{ $c->id }}" {{ ($u->country_id === $c->id) ? 'selected' : '' }}>{{ $c->name }}{{ $c->is_active ? '' : ' (' . __('inactive') . ')' }}</option>
                            @endforeach
                        </select>
                    </td>
                    <td class="px-4 py-3 text-sm text-gray-900">{{ $u->wallet ? number_format($u->wallet->balance, 0, ',', ' ') . ' ' . $u->wallet->currency : '—' }}</td>
                    <td class="px-4 py-3 text-sm">
                        @if($u->is_active)
                            <span class="px-2 py-0.5 rounded-full text-xs font-semibold bg-green-100 text-green-700">{{ __('Active') }}</span>
                        @else
                            <span class="px-2 py-0.5 rounded-full text-xs font-semibold bg-gray-200 text-gray-600">{{ __('Inactive') }}</span>
                        @endif
                    </td>
                    <td class="px-4 py-3 text-right text-sm font-medium">
                        <button onclick='editUser(@json($payload))' class="text-indigo-600 hover:text-indigo-900 mr-2">{{ __('Edit') }}</button>
                        @if($u->wallet)
                        <button onclick='openTopup(@json($payload))' class="text-primary-600 hover:text-primary-800 mr-2">{{ __('Top up') }}</button>
                        @endif
                        @if($u->id !== $me->id)
                        <button onclick="setStatus({{ $u->id }}, {{ $u->is_active ? 'false' : 'true' }})" class="text-gray-600 hover:text-gray-900">{{ $u->is_active ? __('Deactivate') : __('Activate') }}</button>
                        @endif
                    </td>
                </tr>
                @empty
                <tr><td colspan="6" class="px-6 py-8 text-center text-sm text-gray-500">{{ __('No user matches these filters.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<p class="text-xs text-gray-500 px-1">{{ __('The phone of the administrator assigned to a country is shown in SMS to the clients of that country (unless a contact is set in Settings > Countries).') }}</p>

{{-- Création / modification --}}
<div id="userModal" class="fixed inset-0 z-50 hidden overflow-y-auto" role="dialog" aria-modal="true">
    <div class="flex items-center justify-center min-h-screen px-4">
        <div class="fixed inset-0 bg-gray-500 bg-opacity-75" onclick="closeModal('userModal')"></div>
        <div class="relative bg-white rounded-lg shadow-xl w-full max-w-lg overflow-hidden">
            <form id="userForm" onsubmit="event.preventDefault(); saveUser();">
                <div class="px-6 pt-5 pb-4 space-y-4">
                    <h3 class="text-lg font-medium text-gray-900" id="userModalTitle"></h3>
                    <input type="hidden" id="u_id">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700">{{ __('Full name') }}</label>
                            <input id="u_name" required class="mt-1 block w-full border border-gray-300 rounded-md shadow-sm p-2">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700">{{ __('E-mail') }}</label>
                            <input id="u_email" type="email" required class="mt-1 block w-full border border-gray-300 rounded-md shadow-sm p-2">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700">{{ __('Phone') }}</label>
                            <input id="u_phone" type="tel" placeholder="+221 77 123 45 67" class="mt-1 block w-full border border-gray-300 rounded-md shadow-sm p-2">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700">{{ __('Role') }}</label>
                            <select id="u_role" class="mt-1 block w-full border border-gray-300 rounded-md shadow-sm p-2">
                                <option value="agent">{{ __('Agent') }}</option>
                                <option value="admin">{{ __('Administrator') }}</option>
                            </select>
                        </div>
                        <div class="sm:col-span-2">
                            <label class="block text-sm font-medium text-gray-700">{{ __('Assigned country') }}</label>
                            <select id="u_country" class="mt-1 block w-full border border-gray-300 rounded-md shadow-sm p-2">
                                <option value="">— {{ __('Not assigned') }} —</option>
                                @foreach($countries as $c)
                                    <option value="{{ $c->id }}">{{ $c->name }}{{ $c->is_active ? '' : ' (' . __('inactive') . ')' }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="sm:col-span-2">
                            <label class="block text-sm font-medium text-gray-700" id="u_password_label"></label>
                            <input id="u_password" type="password" minlength="8" autocomplete="new-password" class="mt-1 block w-full border border-gray-300 rounded-md shadow-sm p-2">
                            <p class="mt-1 text-xs text-gray-500" id="u_password_help"></p>
                        </div>
                    </div>
                    <p id="userError" class="hidden text-sm text-red-600"></p>
                </div>
                <div class="bg-gray-50 px-6 py-3 flex flex-col-reverse sm:flex-row sm:justify-end gap-2">
                    <button type="button" onclick="closeModal('userModal')" class="rounded-md border border-gray-300 px-4 py-2 bg-white text-sm font-medium text-gray-700 hover:bg-gray-50">{{ __('Cancel') }}</button>
                    <button class="rounded-md px-4 py-2 bg-primary text-sm font-medium text-white hover:bg-primary-600">{{ __('Save') }}</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- Rechargement du float --}}
<div id="topupModal" class="fixed inset-0 z-50 hidden overflow-y-auto" role="dialog" aria-modal="true">
    <div class="flex items-center justify-center min-h-screen px-4">
        <div class="fixed inset-0 bg-gray-500 bg-opacity-75" onclick="closeModal('topupModal')"></div>
        <div class="relative bg-white rounded-lg shadow-xl w-full max-w-sm overflow-hidden">
            <form onsubmit="event.preventDefault(); saveTopup();">
                <div class="px-6 pt-5 pb-4 space-y-4">
                    <h3 class="text-lg font-medium text-gray-900">{{ __('Top up wallet') }} — <span id="t_name"></span></h3>
                    <input type="hidden" id="t_id">
                    <div>
                        <label class="block text-sm font-medium text-gray-700">{{ __('Amount') }} (XOF)</label>
                        <input id="t_amount" type="number" min="1" step="1" required class="mt-1 block w-full border border-gray-300 rounded-md shadow-sm p-2">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700">{{ __('Note') }} <span class="text-gray-400 font-normal">({{ __('optional') }})</span></label>
                        <input id="t_note" maxlength="255" class="mt-1 block w-full border border-gray-300 rounded-md shadow-sm p-2">
                    </div>
                    <p id="topupError" class="hidden text-sm text-red-600"></p>
                </div>
                <div class="bg-gray-50 px-6 py-3 flex flex-col-reverse sm:flex-row sm:justify-end gap-2">
                    <button type="button" onclick="closeModal('topupModal')" class="rounded-md border border-gray-300 px-4 py-2 bg-white text-sm font-medium text-gray-700 hover:bg-gray-50">{{ __('Cancel') }}</button>
                    <button class="rounded-md px-4 py-2 bg-primary text-sm font-medium text-white hover:bg-primary-600">{{ __('Top up') }}</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    const USERS_API = "{{ url('/bo-api/admin/agents') }}";
    const COUNTRIES = @json($countryList);
    const T = @json($jsTexts);

    async function api(method, url, body) {
        const res = await fetch(url, {
            method,
            headers: {
                'Content-Type': 'application/json', 'Accept': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
            },
            body: body ? JSON.stringify(body) : undefined,
        });
        const data = await res.json().catch(() => ({}));
        if (!res.ok) throw new Error(data.errors ? Object.values(data.errors)[0][0] : (data.message || 'Erreur'));
        return data;
    }

    function closeModal(id) { document.getElementById(id).classList.add('hidden'); }
    function showError(id, e) { const el = document.getElementById(id); el.textContent = e.message; el.classList.remove('hidden'); }

    function openUserModal(u = null) {
        document.getElementById('userForm').reset();
        document.getElementById('userError').classList.add('hidden');
        document.getElementById('u_id').value = u ? u.id : '';
        document.getElementById('userModalTitle').textContent = u ? T.edit : T.add;
        document.getElementById('u_password').required = !u;
        document.getElementById('u_password_label').textContent = u ? T.pwdReset : T.pwdNew;
        document.getElementById('u_password_help').textContent = u ? T.pwdResetHelp : T.pwdNewHelp;
        if (u) {
            document.getElementById('u_name').value = u.name;
            document.getElementById('u_email').value = u.email;
            document.getElementById('u_phone').value = u.phone_number || '';
            document.getElementById('u_role').value = u.role;
            document.getElementById('u_country').value = u.country_id || '';
        }
        document.getElementById('userModal').classList.remove('hidden');
    }
    const editUser = (u) => openUserModal(u);

    async function saveUser() {
        const id = document.getElementById('u_id').value;
        const countryId = document.getElementById('u_country').value || null;
        const payload = {
            name: document.getElementById('u_name').value,
            email: document.getElementById('u_email').value,
            phone_number: document.getElementById('u_phone').value || null,
            role: document.getElementById('u_role').value,
            country_id: countryId,
        };
        const pwd = document.getElementById('u_password').value;
        if (pwd) payload.password = pwd;
        if (!id) {
            // Le portefeuille du nouvel agent prend la devise de son pays.
            const c = COUNTRIES.find(c => String(c.id) === String(countryId));
            if (c && c.currency) payload.currency = c.currency;
        }
        try {
            await api(id ? 'PATCH' : 'POST', id ? `${USERS_API}/${id}` : USERS_API, payload);
            window.location.reload();
        } catch (e) { showError('userError', e); }
    }

    async function assignCountry(id, select) {
        select.disabled = true;
        try {
            await api('PATCH', `${USERS_API}/${id}`, { country_id: select.value || null });
            select.dataset.previous = select.value;
            select.className = select.className.replace(/border-orange-300 bg-orange-50 text-orange-800|border-gray-300/g, '').trim()
                + (select.value ? ' border-green-400' : ' border-orange-300 bg-orange-50 text-orange-800');
        } catch (e) {
            alert(e.message);
            select.value = select.dataset.previous || '';
        } finally {
            select.disabled = false;
        }
    }

    async function setStatus(id, active) {
        try {
            await api('PATCH', `${USERS_API}/${id}/status`, { is_active: active });
            window.location.reload();
        } catch (e) { alert(e.message); }
    }

    function openTopup(u) {
        document.getElementById('t_id').value = u.id;
        document.getElementById('t_name').textContent = u.name;
        document.getElementById('t_amount').value = '';
        document.getElementById('t_note').value = '';
        document.getElementById('topupError').classList.add('hidden');
        document.getElementById('topupModal').classList.remove('hidden');
    }

    async function saveTopup() {
        const id = document.getElementById('t_id').value;
        try {
            await api('POST', `${USERS_API}/${id}/topup`, {
                amount: document.getElementById('t_amount').value,
                note: document.getElementById('t_note').value || null,
            });
            window.location.reload();
        } catch (e) { showError('topupError', e); }
    }
</script>
@endpush
