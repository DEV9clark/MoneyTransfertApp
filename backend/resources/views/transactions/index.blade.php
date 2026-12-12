@extends('layouts.app')

@section('title', __('Transaction history'))
@section('header', __('Transaction history'))

@php
    $statusColors = [
        'awaiting_payment' => 'bg-blue-100 text-blue-700',
        'pending' => 'bg-yellow-100 text-yellow-800',
        'completed' => 'bg-green-100 text-green-700',
        'cancelled' => 'bg-red-100 text-red-700',
        'expired' => 'bg-gray-200 text-gray-600',
    ];
    $activeFilters = collect($filters)->except('per_page')->filter()->count();
    $advOpen = collect($filters)->except(['per_page', 'q'])->filter()->isNotEmpty();
    $input = 'mt-1 block w-full border border-gray-300 rounded-md shadow-sm p-2 text-sm';
@endphp

@section('content')
{{-- Filtres --}}
<form method="GET" action="{{ route('transactions.index') }}" id="filtersForm" class="bg-white rounded-xl shadow-sm p-4 sm:p-6 mb-6">
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="sm:col-span-2">
            <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wider">{{ __('Search') }}</label>
            <input type="search" name="q" value="{{ $filters['q'] }}" placeholder="{{ __('Reference, payment code, name or phone') }}" class="{{ $input }}">
        </div>
        <div class="filter-adv {{ $advOpen ? '' : 'hidden' }} sm:block">
            <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wider">{{ __('From') }}</label>
            <input type="date" name="from" value="{{ $filters['from'] }}" class="{{ $input }}">
        </div>
        <div class="filter-adv {{ $advOpen ? '' : 'hidden' }} sm:block">
            <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wider">{{ __('To') }}</label>
            <input type="date" name="to" value="{{ $filters['to'] }}" class="{{ $input }}">
        </div>
        <div class="filter-adv {{ $advOpen ? '' : 'hidden' }} sm:block">
            <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wider">{{ __('Status') }}</label>
            <select name="status" class="{{ $input }}">
                <option value="">{{ __('All') }}</option>
                @foreach($statuses as $key => $label)
                    <option value="{{ $key }}" {{ $filters['status'] === $key ? 'selected' : '' }}>{{ __($label) }}</option>
                @endforeach
            </select>
        </div>
        <div class="filter-adv {{ $advOpen ? '' : 'hidden' }} sm:block">
            <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wider">{{ __('Type') }}</label>
            <select name="type" class="{{ $input }}">
                <option value="">{{ __('All') }}</option>
                @foreach($types as $key => $label)
                    <option value="{{ $key }}" {{ $filters['type'] === $key ? 'selected' : '' }}>{{ __($label) }}</option>
                @endforeach
            </select>
        </div>
        <div class="filter-adv {{ $advOpen ? '' : 'hidden' }} sm:block">
            <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wider">{{ __('Sending country') }}</label>
            <select name="origin" class="{{ $input }}">
                <option value="">{{ __('All countries') }}</option>
                @foreach($countries as $c)
                    <option value="{{ $c->id }}" {{ (string) $filters['origin'] === (string) $c->id ? 'selected' : '' }}>{{ $c->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="filter-adv {{ $advOpen ? '' : 'hidden' }} sm:block">
            <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wider">{{ __('Destination') }}</label>
            <select name="country" class="{{ $input }}">
                <option value="">{{ __('All countries') }}</option>
                @foreach($countries as $c)
                    <option value="{{ $c->id }}" {{ (string) $filters['country'] === (string) $c->id ? 'selected' : '' }}>{{ $c->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="filter-adv {{ $advOpen ? '' : 'hidden' }} sm:block">
            <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wider">{{ __('Channel') }}</label>
            <select name="channel" class="{{ $input }}">
                <option value="">{{ __('All') }}</option>
                <option value="agent" {{ $filters['channel'] === 'agent' ? 'selected' : '' }}>{{ __('Agency') }}</option>
                <option value="client_app" {{ $filters['channel'] === 'client_app' ? 'selected' : '' }}>{{ __('Client app') }}</option>
            </select>
        </div>
        @if($isAdmin)
        <div class="filter-adv {{ $advOpen ? '' : 'hidden' }} sm:block">
            <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wider">{{ __('Agent') }}</label>
            <select name="agent" class="{{ $input }}">
                <option value="">{{ __('All agents') }}</option>
                @foreach($agents as $a)
                    <option value="{{ $a->id }}" {{ (string) $filters['agent'] === (string) $a->id ? 'selected' : '' }}>{{ $a->name }}</option>
                @endforeach
            </select>
        </div>
        @endif
    </div>
    <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-2 text-sm text-gray-500">
            <button type="button" onclick="toggleAdvFilters()" class="sm:hidden inline-flex items-center gap-1 rounded-md border border-gray-300 px-3 py-1.5 text-sm font-medium text-gray-700">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z"></path></svg>
                {{ __('Filters') }}@if($activeFilters) ({{ $activeFilters }})@endif
            </button>
            <label for="per_page">{{ __('Per page') }}</label>
            <select id="per_page" name="per_page" onchange="this.form.submit()" class="border border-gray-300 rounded-md p-1.5 text-sm">
                @foreach([25, 50, 100] as $n)
                    <option value="{{ $n }}" {{ $filters['per_page'] === $n ? 'selected' : '' }}>{{ $n }}</option>
                @endforeach
            </select>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @if($activeFilters)
                <a href="{{ route('transactions.index') }}" class="px-3 py-2 text-sm text-gray-600 hover:text-gray-900">{{ __('Reset') }} ({{ $activeFilters }})</a>
            @endif
            <a href="{{ route('transactions.export', request()->query()) }}" class="inline-flex items-center gap-2 rounded-md border border-gray-300 px-4 py-2 bg-white text-sm font-medium text-gray-700 hover:bg-gray-50">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"></path></svg>
                {{ __('Export CSV') }}
            </a>
            <button class="inline-flex items-center gap-2 rounded-md px-4 py-2 bg-primary text-sm font-medium text-white hover:bg-primary-600">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z"></path></svg>
                {{ __('Filter') }}
            </button>
        </div>
    </div>
</form>

{{-- Totaux de la sélection --}}
<div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-6">
    <div class="bg-white rounded-xl shadow-sm p-4">
        <p class="text-xs font-semibold text-gray-500 uppercase tracking-wider">{{ __('Transactions') }}</p>
        <p class="text-2xl font-bold text-navy-900 mt-1">{{ number_format($transactions->total(), 0, ',', ' ') }}</p>
    </div>
    <div class="bg-white rounded-xl shadow-sm p-4">
        <p class="text-xs font-semibold text-gray-500 uppercase tracking-wider">{{ __('Amount') }}</p>
        @forelse($totals as $t)
            <p class="text-2xl font-bold text-navy-900 mt-1">{{ number_format($t->amount, 0, ',', ' ') }} <span class="text-sm font-medium text-gray-500">{{ $t->currency }}</span></p>
        @empty
            <p class="text-2xl font-bold text-navy-900 mt-1">0</p>
        @endforelse
    </div>
    <div class="bg-white rounded-xl shadow-sm p-4">
        <p class="text-xs font-semibold text-gray-500 uppercase tracking-wider">{{ __('Fees') }}</p>
        @forelse($totals as $t)
            <p class="text-2xl font-bold text-primary-600 mt-1">{{ number_format($t->fees, 0, ',', ' ') }} <span class="text-sm font-medium text-gray-500">{{ $t->currency }}</span></p>
        @empty
            <p class="text-2xl font-bold text-primary-600 mt-1">0</p>
        @endforelse
    </div>
</div>

{{-- Liste --}}
<div class="bg-white rounded-xl shadow-sm overflow-hidden mb-6">
    <div class="overflow-x-auto">
        <table class="rt w-full whitespace-nowrap">
            <thead>
                <tr class="bg-gray-50 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">
                    <th class="px-4 py-3">{{ __('Date') }}</th>
                    <th class="px-4 py-3">{{ __('Reference') }}</th>
                    <th class="px-4 py-3">{{ __('Sender') }}</th>
                    <th class="px-4 py-3">{{ __('Recipient') }}</th>
                    <th class="px-4 py-3 text-right">{{ __('Amount') }}</th>
                    <th class="px-4 py-3">{{ __('Status') }}</th>
                    <th class="px-4 py-3">{{ __('Receipts') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($transactions as $t)
                <tr class="hover:bg-gray-50">
                    <td class="px-4 py-3 text-sm text-gray-700">
                        {{ optional($t->created_at)->format('d/m/Y') }}
                        <span class="block text-xs text-gray-400">{{ optional($t->created_at)->format('H:i') }}</span>
                    </td>
                    <td class="px-4 py-3 text-sm">
                        <span class="font-mono font-medium text-gray-900">{{ $t->reference ?: '—' }}</span>
                        <span class="block text-xs text-gray-400">
                            {{ __($types[$t->type] ?? $t->type) }}@if($t->channel === 'client_app') · {{ __('Client app') }}@endif
                        </span>
                    </td>
                    <td class="px-4 py-3 text-sm">
                        <span class="text-gray-900">{{ optional($t->client)->name ?? '—' }}</span>
                        <span class="block text-xs text-gray-400">{{ optional($t->originCountry)->name }}{{ optional($t->client)->phone ? ' · ' . $t->client->phone : '' }}</span>
                    </td>
                    <td class="px-4 py-3 text-sm">
                        <span class="text-gray-900">{{ $t->recipient_name ?: '—' }}</span>
                        <span class="block text-xs text-gray-400">{{ optional($t->destinationCountry)->name ?? $t->destination }}{{ $t->recipient_phone ? ' · ' . $t->recipient_phone : '' }}</span>
                        @if($t->payoutMode)
                            <span class="block text-xs {{ $t->payout_status === 'failed' ? 'text-red-600 font-medium' : 'text-gray-500' }}">
                                {{ $t->payoutMode->label }}{{ $t->payout_account ? ' · ' . $t->payout_account : '' }}@if($t->payout_status === 'failed') · {{ __('payout failed') }}@elseif($t->payout_status === 'processing') · {{ __('payout in progress') }}@endif
                            </span>
                        @endif
                    </td>
                    <td class="px-4 py-3 text-sm text-right">
                        <span class="font-semibold text-gray-900">{{ number_format($t->amount, 0, ',', ' ') }} {{ $t->currency }}</span>
                        @if($t->fee_amount > 0)
                            <span class="block text-xs text-gray-400">+ {{ number_format($t->fee_amount, 0, ',', ' ') }} {{ __('fees') }}</span>
                        @endif
                        @if($t->withdraw_fee > 0)
                            <span class="block text-xs text-gray-400">− {{ number_format($t->withdraw_fee, 0, ',', ' ') }} {{ __('withdrawal fee') }}</span>
                        @endif
                    </td>
                    <td class="px-4 py-3 text-sm">
                        <span class="px-2 py-0.5 rounded-full text-xs font-semibold {{ $statusColors[$t->status] ?? 'bg-gray-100 text-gray-700' }}">{{ __($statuses[$t->status] ?? $t->status) }}</span>
                        @if($isAdmin && $t->creator)
                            <span class="block mt-1 text-xs text-gray-400 whitespace-normal max-w-[12rem]">{{ __('by') }} {{ $t->creator->name }}@if($t->payer && $t->payer->id !== $t->creator->id) · {{ __('paid by') }} {{ $t->payer->name }}@endif</span>
                        @endif
                    </td>
                    <td class="px-4 py-3 text-sm">
                        @if($t->type === 'send' && !in_array($t->status, ['awaiting_payment'], true))
                            <a href="{{ route('transactions.receipt', [$t->uuid, 'deposit']) }}" target="_blank" rel="noopener" class="text-indigo-600 hover:underline mr-2">{{ __('Sending') }}</a>
                            @if($t->status === 'completed')
                                <a href="{{ route('transactions.receipt', [$t->uuid, 'withdrawal']) }}" target="_blank" rel="noopener" class="text-green-600 hover:underline">{{ __('Withdrawal') }}</a>
                            @endif
                        @else
                            <span class="text-gray-300">—</span>
                        @endif
                    </td>
                </tr>
                @empty
                <tr><td colspan="7" class="px-6 py-10 text-center text-sm text-gray-500">{{ __('No transaction matches these filters.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($transactions->hasPages())
    <div class="px-4 py-3 border-t border-gray-100 flex flex-wrap items-center justify-between gap-3 text-sm">
        <p class="text-gray-500">
            {{ __('Showing :from–:to of :total', ['from' => $transactions->firstItem(), 'to' => $transactions->lastItem(), 'total' => $transactions->total()]) }}
        </p>
        <div class="flex items-center gap-1">
            @php $btn = 'px-3 py-1.5 rounded-md border border-gray-300'; @endphp
            @if($transactions->onFirstPage())
                <span class="{{ $btn }} text-gray-300">‹</span>
            @else
                <a href="{{ $transactions->previousPageUrl() }}" class="{{ $btn }} hover:bg-gray-50">‹</a>
            @endif
            @foreach(range(max(1, $transactions->currentPage() - 2), min($transactions->lastPage(), $transactions->currentPage() + 2)) as $page)
                @if($page === $transactions->currentPage())
                    <span class="{{ $btn }} bg-navy-600 border-navy-600 text-white">{{ $page }}</span>
                @else
                    <a href="{{ $transactions->url($page) }}" class="{{ $btn }} hover:bg-gray-50">{{ $page }}</a>
                @endif
            @endforeach
            @if($transactions->hasMorePages())
                <a href="{{ $transactions->nextPageUrl() }}" class="{{ $btn }} hover:bg-gray-50">›</a>
            @else
                <span class="{{ $btn }} text-gray-300">›</span>
            @endif
        </div>
    </div>
    @endif
</div>
@endsection

@push('scripts')
<script>
    function toggleAdvFilters() {
        document.querySelectorAll('#filtersForm .filter-adv').forEach(el => el.classList.toggle('hidden'));
    }
    // URL propre : on n'envoie pas les filtres vides
    document.getElementById('filtersForm').addEventListener('submit', function () {
        this.querySelectorAll('input, select').forEach(el => { if (!el.value) el.disabled = true; });
    });
</script>
@endpush
