@extends('layouts.app')

@section('title', __('My profile'))
@section('header', __('My profile'))

@section('content')
<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    {{-- Carte identité --}}
    <div class="bg-white rounded-xl shadow-sm p-6 h-fit">
        <div class="flex items-center gap-4">
            <div class="bg-primary rounded-full w-14 h-14 flex items-center justify-center text-white text-xl font-bold">{{ strtoupper(mb_substr($user->name, 0, 1)) }}</div>
            <div class="min-w-0">
                <p class="text-lg font-semibold text-gray-900 truncate">{{ $user->name }}</p>
                <p class="text-sm text-gray-500 truncate">{{ $user->email }}</p>
            </div>
        </div>
        <dl class="mt-6 space-y-3 text-sm">
            <div class="flex justify-between gap-3">
                <dt class="text-gray-500">{{ __('Role') }}</dt>
                <dd>
                    @if($user->isAdmin())
                        <span class="px-2 py-0.5 rounded-full text-xs font-semibold bg-navy-100 text-navy-700">{{ __('Administrator') }}</span>
                    @else
                        <span class="px-2 py-0.5 rounded-full text-xs font-semibold bg-orange-100 text-orange-700">{{ __('Agent') }}</span>
                    @endif
                </dd>
            </div>
            <div class="flex justify-between gap-3">
                <dt class="text-gray-500">{{ __('Country') }}</dt>
                <dd class="font-medium text-gray-900">{{ optional($user->countryRef)->name ?? ($user->country ?: __('Not assigned')) }}</dd>
            </div>
            @if($user->wallet)
            <div class="flex justify-between gap-3">
                <dt class="text-gray-500">{{ __('Balance') }}</dt>
                <dd class="font-medium text-gray-900">{{ number_format($user->wallet->balance, 0, ',', ' ') }} {{ $user->wallet->currency }}</dd>
            </div>
            @endif
            <div class="flex justify-between gap-3">
                <dt class="text-gray-500">{{ __('Member since') }}</dt>
                <dd class="text-gray-900">{{ optional($user->created_at)->format('d/m/Y') }}</dd>
            </div>
        </dl>
        <p class="mt-6 text-xs text-gray-400">{{ __('Your role, country and e-mail are managed by an administrator.') }}</p>
    </div>

    <div class="lg:col-span-2 space-y-6">
        {{-- Informations --}}
        <form id="profileForm" class="bg-white rounded-xl shadow-sm p-6" onsubmit="event.preventDefault(); submitForm(this, 'PUT', '{{ route('profile.update') }}');">
            <h2 class="text-lg font-semibold text-gray-800">{{ __('Personal information') }}</h2>
            <div class="mt-4 grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700">{{ __('Full name') }}</label>
                    <input name="name" value="{{ $user->name }}" required class="mt-1 block w-full border border-gray-300 rounded-md shadow-sm p-2">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700">{{ __('Phone') }}</label>
                    <input name="phone_number" type="tel" value="{{ $user->phone_number }}" placeholder="+221 77 123 45 67" class="mt-1 block w-full border border-gray-300 rounded-md shadow-sm p-2">
                </div>
            </div>
            @if($user->isAdmin() && $user->country_id)
            <p class="mt-2 text-xs text-gray-500">{{ __('As the administrator of this country, your phone is shown in SMS to its clients (unless a contact is set in Settings > Countries).') }}</p>
            @endif
            <div class="mt-4 flex items-center justify-end gap-3">
                <p class="form-msg text-sm hidden"></p>
                <button class="rounded-md px-4 py-2 bg-primary text-sm font-medium text-white hover:bg-primary-600">{{ __('Save') }}</button>
            </div>
        </form>

        {{-- Mot de passe --}}
        <form id="passwordForm" class="bg-white rounded-xl shadow-sm p-6" onsubmit="event.preventDefault(); submitForm(this, 'PUT', '{{ route('profile.password') }}', true);">
            <h2 class="text-lg font-semibold text-gray-800">{{ __('Change password') }}</h2>
            <div class="mt-4 grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700">{{ __('Current password') }}</label>
                    <input name="current_password" type="password" autocomplete="current-password" required class="mt-1 block w-full border border-gray-300 rounded-md shadow-sm p-2">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700">{{ __('New password') }}</label>
                    <input name="password" type="password" autocomplete="new-password" minlength="8" required class="mt-1 block w-full border border-gray-300 rounded-md shadow-sm p-2">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700">{{ __('Confirm') }}</label>
                    <input name="password_confirmation" type="password" autocomplete="new-password" minlength="8" required class="mt-1 block w-full border border-gray-300 rounded-md shadow-sm p-2">
                </div>
            </div>
            <p class="mt-2 text-xs text-gray-500">{{ __('At least 8 characters. Your other devices will be signed out.') }}</p>
            <div class="mt-4 flex items-center justify-end gap-3">
                <p class="form-msg text-sm hidden"></p>
                <button class="rounded-md px-4 py-2 bg-navy-600 text-sm font-medium text-white hover:bg-navy-700">{{ __('Update password') }}</button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
    async function submitForm(form, method, url, resetAfter = false) {
        const msg = form.querySelector('.form-msg');
        const btn = form.querySelector('button');
        btn.disabled = true;
        try {
            const res = await fetch(url, {
                method,
                headers: {
                    'Content-Type': 'application/json', 'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                },
                body: JSON.stringify(Object.fromEntries(new FormData(form).entries())),
            });
            const data = await res.json().catch(() => ({}));
            const ok = res.ok;
            const text = ok ? data.message : (data.errors ? Object.values(data.errors)[0][0] : (data.message || 'Erreur'));
            msg.textContent = text;
            msg.className = 'form-msg text-sm ' + (ok ? 'text-green-600' : 'text-red-600');
            if (ok && resetAfter) form.reset();
            if (ok && !resetAfter) setTimeout(() => window.location.reload(), 600);
        } finally {
            btn.disabled = false;
        }
    }
</script>
@endpush
